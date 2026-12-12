<?php

namespace App\Services;

use App\Enums\CarStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Car;
use App\Models\CarModel;
use App\Models\FinancialAccount;
use App\Models\JournalEntry;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class CarService
{
    /** مصدر تمويل شراء السيارة (يحدد الطرف الدائن في قيد المخزون). */
    public const PAYMENT_SOURCES = [
        'cash' => 'نقداً من الصندوق',
        'bank' => 'من الحساب البنكي',
        'wallet' => 'من المحفظة الإلكترونية',
        'payable' => 'آجل (ذمم الموردين)',
        'capital' => 'مساهمة من رأس المال (مخزون قائم)',
    ];

    private const FIELDS = [
        'brand_id', 'car_model_id', 'year', 'color', 'vin', 'plate_number', 'body_type', 'trim',
        'origin_country', 'engine_type', 'engine_capacity', 'fuel_type', 'transmission', 'cylinders',
        'seats', 'doors', 'mileage', 'condition', 'purchase_price', 'extra_costs', 'sale_price',
        'rent_daily', 'rent_weekly', 'rent_monthly', 'rent_deposit', 'is_for_sale', 'is_for_rent', 'description',
        'internal_notes', 'purchase_date', 'supplier_name',
    ];

    private const MONEY = ['purchase_price', 'extra_costs', 'sale_price', 'rent_daily', 'rent_weekly', 'rent_monthly', 'rent_deposit'];

    public function create(User $actor, array $data, ?string $source = null, ?int $supplierId = null): Car
    {
        $payload = $this->normalize($data);
        $this->assertBusinessRules($payload);

        $cost = Money::toMinor($payload['purchase_price']) + Money::toMinor($payload['extra_costs']);
        if ($cost > 0) {
            $this->assertSource($source);
            $this->assertSupplier($source, $supplierId);
        }

        return DB::transaction(function () use ($actor, $payload, $cost, $source, $supplierId) {
            $car = Car::create($payload + [
                'internal_number' => app(SequenceService::class)->next('car', 'CAR-'),
                'status' => CarStatus::Available,
                'created_by' => $actor->id,
            ]);

            if ($cost > 0) {
                $this->postPurchase($actor, $car, $cost, (string) $source, $supplierId);
            }

            ActivityLogger::log(
                'create',
                'cars',
                $car,
                "إضافة السيارة {$car->internal_number}",
                null,
                $this->summary($car),
                $actor->id,
            );

            return $car->fresh();
        });
    }

    public function update(User $actor, Car $car, array $data, ?string $source = null, ?int $supplierId = null): Car
    {
        if ($car->trashed()) {
            throw new BusinessRuleException('لا يمكن تعديل سيارة مؤرشفة.');
        }
        if ($car->status === CarStatus::Sold) {
            throw new BusinessRuleException('لا يمكن تعديل سيارة مباعة.');
        }

        $payload = $this->normalize($data);
        $this->assertBusinessRules($payload);

        $editable = $this->costEditable($car);
        $newCost = Money::toMinor($payload['purchase_price']) + Money::toMinor($payload['extra_costs']);

        if (! $editable) {
            $changed = Money::toMinor($payload['purchase_price']) !== Money::toMinor($car->purchase_price)
                || Money::toMinor($payload['extra_costs']) !== Money::toMinor($car->extra_costs);
            if ($changed) {
                throw new BusinessRuleException('لا يمكن تعديل تكلفة الشراء بعد تسجيلها محاسبياً. اعكس قيد الشراء من القيود اليومية أولاً.');
            }
        } elseif ($newCost > 0) {
            $this->assertSource($source);
            $this->assertSupplier($source, $supplierId);
        }

        return DB::transaction(function () use ($actor, $car, $payload, $editable, $newCost, $source, $supplierId) {
            $locked = Car::lockForUpdate()->findOrFail($car->id);
            $locked->fill($payload);

            $dirty = $locked->getDirty();
            $old = array_intersect_key($locked->getOriginal(), $dirty);
            $locked->save();

            if ($editable && $newCost > 0) {
                $this->postPurchase($actor, $locked, $newCost, (string) $source, $supplierId);
            }

            if ($dirty !== []) {
                ActivityLogger::log(
                    'update',
                    'cars',
                    $locked,
                    "تعديل السيارة {$locked->internal_number}",
                    $old,
                    array_intersect_key($locked->getAttributes(), $dirty),
                    $actor->id,
                );
            }

            return $locked->fresh();
        });
    }

    public function archive(User $actor, Car $car): void
    {
        if ($car->status !== CarStatus::Available) {
            throw new BusinessRuleException('لا يمكن أرشفة سيارة حالتها «'.$car->status->label().'». الأرشفة للسيارات المتاحة فقط.');
        }

        if (\App\Models\RentalContract::where('car_id', $car->id)->whereIn('status', ['reserved', 'active'])->exists()) {
            throw new BusinessRuleException('لا يمكن أرشفة سيارة عليها عقود تأجير قائمة.');
        }

        DB::transaction(function () use ($actor, $car) {
            $car->delete();
            ActivityLogger::log('archive', 'cars', $car, "أرشفة السيارة {$car->internal_number}", null, null, $actor->id);
        });
    }

    public function restore(User $actor, Car $car): void
    {
        DB::transaction(function () use ($actor, $car) {
            $car->restore();
            ActivityLogger::log('restore', 'cars', $car, "استعادة السيارة {$car->internal_number}", null, null, $actor->id);
        });
    }

    /** تكلفة الشراء قابلة للتعديل إذا لم يُسجل قيد شراء، أو كان القيد معكوساً. */
    public function costEditable(Car $car): bool
    {
        if ($car->purchase_journal_entry_id === null) {
            return true;
        }

        return JournalEntry::whereKey($car->purchase_journal_entry_id)
            ->where('status', JournalEntry::STATUS_REVERSED)->exists();
    }

    private function postPurchase(User $actor, Car $car, int $costMinor, string $source, ?int $supplierId = null): void
    {
        $car->loadMissing(['brand', 'carModel']);
        $inventory = FinancialAccount::where('system_key', 'inventory')->firstOrFail();
        $amount = Money::fromMinor($costMinor);
        $date = $car->purchase_date?->toDateString() ?? now()->toDateString();
        $description = "شراء السيارة {$car->internal_number} - {$car->displayName()}";

        if ($source === 'cash') {
            $entry = app(CashboxService::class)->payFromCash($actor, $inventory, $amount, $date, $description, 'car', $car->id);
        } else {
            $key = ['bank' => 'bank', 'wallet' => 'wallet', 'payable' => 'suppliers_payable', 'capital' => 'capital'][$source];
            $credit = FinancialAccount::where('system_key', $key)->firstOrFail();

            if (in_array($source, ['bank', 'wallet'], true)
                && app(LedgerService::class)->signedBalanceMinor($credit) < $costMinor) {
                throw new BusinessRuleException('رصيد الحساب المحدد غير كافٍ لإتمام الشراء.');
            }

            $entry = app(JournalService::class)->post([
                'date' => $date,
                'description' => $description,
                'lines' => [
                    ['account_id' => $inventory->id, 'debit' => $amount, 'credit' => 0],
                    ['account_id' => $credit->id, 'debit' => 0, 'credit' => $amount],
                ],
                'source_type' => 'car',
                'source_id' => $car->id,
            ], $actor);
        }

        $car->forceFill(['purchase_journal_entry_id' => $entry->id])->save();

        // شراء آجل: يُسجَّل التزام على المورد ليُسدَّد من وحدة المشتريات.
        \App\Models\Purchase::where('car_id', $car->id)->where('type', 'car')->where('status', 'open')
            ->update(['status' => 'cancelled', 'cancel_reason' => 'أُعيد تسجيل شراء السيارة']);

        if ($source === 'payable') {
            $amount = Money::fromMinor($costMinor);
            \App\Models\Purchase::create([
                'purchase_number' => app(SequenceService::class)->next('purchase', 'PUR-'),
                'type' => 'car', 'supplier_id' => $supplierId, 'purchase_date' => $date, 'car_id' => $car->id,
                'subtotal' => $amount, 'discount' => '0.00', 'total_amount' => $amount, 'paid_amount' => '0.00',
                'status' => 'open', 'notes' => $description, 'journal_entry_id' => $entry->id, 'created_by' => $actor->id,
            ]);
        }
    }

    private function assertSupplier(?string $source, ?int $supplierId): void
    {
        if ($source === 'payable' && (! $supplierId || ! \App\Models\Supplier::whereKey($supplierId)->where('is_active', true)->exists())) {
            throw new BusinessRuleException('اختر المورد للشراء الآجل.');
        }
    }

    private function assertSource(?string $source): void
    {
        if ($source === null || ! array_key_exists($source, self::PAYMENT_SOURCES)) {
            throw new BusinessRuleException('حدد مصدر دفع تكلفة الشراء.');
        }
    }

    private function assertBusinessRules(array $p): void
    {
        $ok = CarModel::where('id', $p['car_model_id'])->where('brand_id', $p['brand_id'])->exists();
        if (! $ok) {
            throw new BusinessRuleException('الموديل المحدد لا يتبع الماركة المختارة.');
        }
        if ($p['is_for_sale'] && Money::toMinor($p['sale_price']) <= 0) {
            throw new BusinessRuleException('حدد سعر البيع للسيارة المعروضة للبيع.');
        }
        if ($p['is_for_rent'] && Money::toMinor($p['rent_daily']) <= 0) {
            throw new BusinessRuleException('حدد سعر التأجير اليومي للسيارة المتاحة للتأجير.');
        }
    }

    private function normalize(array $data): array
    {
        $out = [];
        foreach (self::FIELDS as $field) {
            $value = $data[$field] ?? null;
            if (is_string($value)) {
                $value = trim($value);
            }

            if (in_array($field, self::MONEY, true)) {
                $out[$field] = Money::fromMinor(Money::toMinor($value));
            } elseif ($field === 'is_for_sale' || $field === 'is_for_rent') {
                $out[$field] = (bool) $value;
            } elseif ($value === '' || $value === null) {
                $out[$field] = null;
            } else {
                $out[$field] = $value;
            }
        }

        if (! empty($out['vin'])) {
            $out['vin'] = strtoupper($out['vin']);
        }
        if (! empty($out['plate_number'])) {
            $out['plate_number'] = strtoupper($out['plate_number']);
        }
        $out['condition'] = $out['condition'] ?? 'used';

        return $out;
    }

    private function summary(Car $car): array
    {
        return [
            'internal_number' => $car->internal_number,
            'name' => $car->displayName(),
            'purchase_price' => $car->purchase_price,
            'extra_costs' => $car->extra_costs,
            'sale_price' => $car->sale_price,
        ];
    }
}

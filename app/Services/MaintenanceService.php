<?php

namespace App\Services;

use App\Enums\CarStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Car;
use App\Models\MaintenanceRecord;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * الصيانة: فتح سجل ← تُقفل السيارة (حالة صيانة) ← إنجاز بالتكلفة الفعلية (استحقاق للورشة) ← دفعات.
 * التكلفة تُرسمل في مخزون السيارة (تدخل تكلفتها عند البيع) أو تُحمَّل مصروف صيانة.
 */
class MaintenanceService
{
    public function create(User $actor, array $data): MaintenanceRecord
    {
        $type = $data['type'] ?? '';
        $description = trim((string) ($data['description'] ?? ''));

        if (! isset(MaintenanceRecord::TYPES[$type])) {
            throw new BusinessRuleException('نوع الصيانة غير صالح.');
        }
        if ($description === '') {
            throw new BusinessRuleException('وصف المشكلة مطلوب.');
        }
        $supplierId = ! empty($data['supplier_id']) ? (int) $data['supplier_id'] : null;
        if ($supplierId && ! Supplier::whereKey($supplierId)->where('is_active', true)->exists()) {
            throw new BusinessRuleException('الورشة/المورد غير صالح.');
        }

        return DB::transaction(function () use ($actor, $data, $type, $description, $supplierId) {
            $car = Car::lockForUpdate()->find($data['car_id'] ?? null);

            if (! $car) {
                throw new BusinessRuleException('السيارة غير موجودة أو مؤرشفة.');
            }
            if ($car->status === CarStatus::Sold) {
                throw new BusinessRuleException('لا تُسجَّل صيانة على سيارة مباعة.');
            }
            if ($car->status === CarStatus::Rented) {
                throw new BusinessRuleException('السيارة مؤجرة حالياً. استلمها من العقد أولاً.');
            }

            $record = MaintenanceRecord::create([
                'record_number' => app(SequenceService::class)->next('maintenance', 'MNT-'),
                'car_id' => $car->id,
                'type' => $type,
                'description' => $description,
                'supplier_id' => $supplierId,
                'workshop_name' => $this->clean($data['workshop_name'] ?? null),
                'maintenance_date' => $data['maintenance_date'] ?? now()->toDateString(),
                'cost' => '0.00',
                'paid_amount' => '0.00',
                'capitalize' => (bool) ($data['capitalize'] ?? false),
                'status' => MaintenanceRecord::OPEN,
                'notes' => $this->clean($data['notes'] ?? null),
                'created_by' => $actor->id,
            ]);

            if ($car->status === CarStatus::Available) {
                $car->update(['status' => CarStatus::Maintenance]);
            }

            ActivityLogger::log('create', 'maintenance', $record, "فتح سجل الصيانة {$record->record_number} للسيارة {$car->internal_number}", null, ['type' => $type], $actor->id);

            return $record;
        });
    }

    public function update(User $actor, MaintenanceRecord $record, array $data): MaintenanceRecord
    {
        if ($record->status !== MaintenanceRecord::OPEN) {
            throw new BusinessRuleException('لا يُعدَّل سجل منجز أو ملغى.');
        }
        $description = trim((string) ($data['description'] ?? ''));
        if ($description === '') {
            throw new BusinessRuleException('وصف المشكلة مطلوب.');
        }
        $supplierId = ! empty($data['supplier_id']) ? (int) $data['supplier_id'] : null;

        $record->update([
            'description' => $description,
            'supplier_id' => $supplierId,
            'workshop_name' => $this->clean($data['workshop_name'] ?? null),
            'maintenance_date' => $data['maintenance_date'] ?? $record->maintenance_date,
            'capitalize' => (bool) ($data['capitalize'] ?? false),
            'notes' => $this->clean($data['notes'] ?? null),
        ]);
        ActivityLogger::log('update', 'maintenance', $record, "تعديل سجل الصيانة {$record->record_number}", null, null, $actor->id);

        return $record;
    }

    public function complete(User $actor, MaintenanceRecord $record, array $data): MaintenanceRecord
    {
        $cost = Money::toMinor($data['cost'] ?? 0);
        if ($cost < 0) {
            throw new BusinessRuleException('التكلفة غير صالحة.');
        }

        return DB::transaction(function () use ($actor, $record, $data, $cost) {
            $locked = MaintenanceRecord::lockForUpdate()->findOrFail($record->id);
            $car = Car::withTrashed()->lockForUpdate()->find($locked->car_id);

            if ($locked->status !== MaintenanceRecord::OPEN) {
                throw new BusinessRuleException('السجل ليس مفتوحاً.');
            }

            $capitalize = $locked->capitalize && $car && $car->status !== CarStatus::Sold;
            $entryId = null;

            if ($cost > 0) {
                $money = app(MoneyMovement::class);
                $amount = Money::fromMinor($cost);
                $debit = $capitalize ? $money->account('inventory') : $money->account('maintenance_expense');

                $entry = app(JournalService::class)->post([
                    'date' => now()->toDateString(),
                    'description' => "تكلفة صيانة {$locked->record_number} - {$car->displayName()}",
                    'lines' => [
                        ['account_id' => $debit->id, 'debit' => $amount, 'credit' => 0],
                        ['account_id' => $money->account('suppliers_payable')->id, 'debit' => 0, 'credit' => $amount],
                    ],
                    'source_type' => 'maintenance',
                    'source_id' => $locked->id,
                ], $actor);
                $entryId = $entry->id;

                if ($capitalize) {
                    $car->forceFill(['prep_costs' => Money::fromMinor(Money::toMinor($car->prep_costs) + $cost)])->save();
                }
            }

            $locked->forceFill([
                'status' => MaintenanceRecord::COMPLETED,
                'cost' => Money::fromMinor($cost),
                'capitalize' => $capitalize,
                'completed_at' => now(),
                'journal_entry_id' => $entryId,
                'notes' => $this->clean($data['notes'] ?? null) ?? $locked->notes,
            ])->save();

            $this->releaseCar($locked->car_id, $locked->id);

            ActivityLogger::log('complete', 'maintenance', $locked, "إنجاز الصيانة {$locked->record_number} بتكلفة ".Money::fromMinor($cost), null, ['capitalized' => $capitalize], $actor->id);

            return $locked;
        });
    }

    public function cancel(User $actor, MaintenanceRecord $record, string $reason): MaintenanceRecord
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new BusinessRuleException('سبب الإلغاء مطلوب.');
        }

        return DB::transaction(function () use ($actor, $record, $reason) {
            $locked = MaintenanceRecord::lockForUpdate()->findOrFail($record->id);

            if ($locked->status !== MaintenanceRecord::OPEN) {
                throw new BusinessRuleException('يُلغى السجل المفتوح فقط.');
            }

            $locked->forceFill(['status' => MaintenanceRecord::CANCELLED, 'cancel_reason' => $reason])->save();
            $this->releaseCar($locked->car_id, $locked->id);
            ActivityLogger::log('cancel', 'maintenance', $locked, "إلغاء سجل الصيانة {$locked->record_number}: {$reason}", null, null, $actor->id);

            return $locked;
        });
    }

    /** تعود السيارة متاحة إذا لم يبقَ سجل صيانة مفتوح آخر. */
    private function releaseCar(int $carId, int $exceptRecordId): void
    {
        $car = Car::withTrashed()->find($carId);
        if (! $car || $car->status !== CarStatus::Maintenance) {
            return;
        }

        $stillOpen = MaintenanceRecord::where('car_id', $carId)->where('status', MaintenanceRecord::OPEN)->where('id', '!=', $exceptRecordId)->exists();
        if (! $stillOpen) {
            $car->update(['status' => CarStatus::Available]);
        }
    }

    private function clean(?string $v): ?string
    {
        $v = $v === null ? '' : trim($v);

        return $v === '' ? null : $v;
    }
}

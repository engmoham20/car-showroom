<?php

namespace App\Services;

use App\Enums\CarStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Car;
use App\Models\FinancialAccount;
use App\Models\JournalEntry;
use App\Models\RentalCharge;
use App\Models\RentalContract;
use App\Models\RentalInspection;
use App\Models\RentalPayment;
use App\Models\User;
use App\Support\Money;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * دورة التأجير (بدون سائق): حجز ← تسليم ← استلام وإغلاق.
 * الإيراد يُثبت عند التسليم، والتأمين التزام مستقل (حساب 2200) ليس إيراداً.
 */
class RentalService
{
    public const FUEL = [
        'empty' => 'فارغ', 'quarter' => 'ربع', 'half' => 'نصف',
        'three_quarters' => 'ثلاثة أرباع', 'full' => 'ممتلئ',
    ];

    public const CHARGE_TYPES = [
        'late_fee' => 'غرامة تأخير', 'damage' => 'أضرار', 'fuel' => 'وقود', 'other' => 'رسوم أخرى',
    ];

    public const METHODS = SaleService::METHODS;

    /** تسعير الفترة: شهري ثم أسبوعي ثم يومي، من أسعار السيارة (محسوب بالخادم دائماً). */
    public function quote(Car $car, CarbonInterface $start, CarbonInterface $end): array
    {
        $seconds = $end->getTimestamp() - $start->getTimestamp();
        if ($seconds <= 0) {
            throw new BusinessRuleException('تاريخ النهاية يجب أن يكون بعد تاريخ البداية.');
        }

        $days = max(1, (int) ceil($seconds / 86400));
        $daily = Money::toMinor($car->rent_daily);
        $weekly = Money::toMinor($car->rent_weekly);
        $monthly = Money::toMinor($car->rent_monthly);

        if ($daily <= 0) {
            throw new BusinessRuleException('لم يُحدد سعر التأجير اليومي لهذه السيارة.');
        }

        $remaining = $days;
        $total = 0;

        if ($monthly > 0 && $remaining >= 30) {
            $months = intdiv($remaining, 30);
            $total += $months * $monthly;
            $remaining -= $months * 30;
        }
        if ($weekly > 0 && $remaining >= 7) {
            $weeks = intdiv($remaining, 7);
            $total += $weeks * $weekly;
            $remaining -= $weeks * 7;
        }
        $total += $remaining * $daily;

        return ['days' => $days, 'daily_rate' => $daily, 'subtotal' => $total];
    }

    /** عقود قائمة تتداخل مع الفترة. العقد النشط المتأخر يشغل السيارة حتى الآن على الأقل. */
    public function conflicts(int $carId, CarbonInterface $start, CarbonInterface $end, ?int $ignoreId = null): Collection
    {
        return RentalContract::where('car_id', $carId)
            ->whereIn('status', [RentalContract::RESERVED, RentalContract::ACTIVE])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->get()
            ->filter(function (RentalContract $c) use ($start, $end) {
                $effectiveEnd = ($c->status === RentalContract::ACTIVE && $c->end_at->lt(now())) ? now() : $c->end_at;

                return $c->start_at->lt($end) && $effectiveEnd->gt($start);
            })
            ->values();
    }

    public function create(User $actor, array $data): RentalContract
    {
        $start = $this->parseDate($data['start_at'] ?? null, 'تاريخ البداية');
        $end = $this->parseDate($data['end_at'] ?? null, 'تاريخ النهاية');

        if ($end->lte($start)) {
            throw new BusinessRuleException('تاريخ النهاية يجب أن يكون بعد تاريخ البداية.');
        }
        if ($start->lt(now()->startOfDay())) {
            throw new BusinessRuleException('لا يمكن إنشاء عقد تبدأ فترته في الماضي.');
        }

        $discount = Money::toMinor($data['discount'] ?? 0);
        $depositPaid = Money::toMinor($data['deposit_paid'] ?? 0);
        $method = $data['deposit_method'] ?? null;
        $employeeId = (int) ($data['employee_id'] ?? $actor->id);

        if (trim((string) ($data['renter_name'] ?? '')) === '' || trim((string) ($data['renter_phone'] ?? '')) === '') {
            throw new BusinessRuleException('اسم المستأجر ورقم هاتفه مطلوبان.');
        }
        if ($employeeId !== $actor->id && ! $actor->can('rentals.view_all')) {
            throw new BusinessRuleException('لا تملك صلاحية تسجيل العقد باسم موظف آخر.');
        }
        if (! User::whereKey($employeeId)->where('is_active', true)->exists()) {
            throw new BusinessRuleException('الموظف المسؤول غير صالح.');
        }

        return DB::transaction(function () use ($actor, $data, $start, $end, $discount, $depositPaid, $method, $employeeId) {
            $car = Car::lockForUpdate()->find($data['car_id']);

            if (! $car) {
                throw new BusinessRuleException('السيارة غير موجودة أو مؤرشفة.');
            }
            if (! $car->is_for_rent) {
                throw new BusinessRuleException('السيارة غير متاحة للتأجير.');
            }
            if (in_array($car->status, [CarStatus::Sold, CarStatus::Maintenance], true)) {
                throw new BusinessRuleException('السيارة «'.$car->status->label().'» ولا يمكن تأجيرها حالياً.');
            }

            $conflicts = $this->conflicts($car->id, $start, $end);
            if ($conflicts->isNotEmpty()) {
                $c = $conflicts->first();
                throw new BusinessRuleException("السيارة محجوزة في هذه الفترة بالعقد {$c->contract_number} ({$c->start_at->format('Y-m-d H:i')} إلى {$c->end_at->format('Y-m-d H:i')}).");
            }

            $quote = $this->quote($car, $start, $end);
            if ($discount < 0 || $discount >= $quote['subtotal']) {
                throw new BusinessRuleException('الخصم يجب أن يكون أقل من قيمة الإيجار.');
            }
            $total = $quote['subtotal'] - $discount;

            $defaultDeposit = Money::toMinor($car->rent_deposit);
            $deposit = isset($data['deposit_amount']) && $data['deposit_amount'] !== '' && $data['deposit_amount'] !== null
                ? Money::toMinor($data['deposit_amount']) : $defaultDeposit;

            if ($deposit < 0) {
                throw new BusinessRuleException('مبلغ التأمين غير صالح.');
            }
            if ($deposit !== $defaultDeposit && ! $actor->can('rentals.approve')) {
                throw new BusinessRuleException('تعديل مبلغ التأمين عن القيمة المحددة للسيارة يحتاج صلاحية الاعتماد.');
            }
            if ($depositPaid < 0 || $depositPaid > $deposit) {
                throw new BusinessRuleException('التأمين المدفوع لا يمكن أن يتجاوز مبلغ التأمين.');
            }
            if ($depositPaid > 0 && ! isset(self::METHODS[$method])) {
                throw new BusinessRuleException('اختر طريقة دفع التأمين.');
            }

            $contract = RentalContract::create([
                'contract_number' => app(SequenceService::class)->next('rental', 'RNT-'),
                'car_id' => $car->id,
                'renter_name' => trim($data['renter_name']),
                'renter_phone' => trim($data['renter_phone']),
                'renter_id_number' => $this->clean($data['renter_id_number'] ?? null),
                'renter_address' => $this->clean($data['renter_address'] ?? null),
                'license_number' => $this->clean($data['license_number'] ?? null),
                'start_at' => $start,
                'end_at' => $end,
                'days' => $quote['days'],
                'daily_rate' => Money::fromMinor($quote['daily_rate']),
                'subtotal' => Money::fromMinor($quote['subtotal']),
                'discount' => Money::fromMinor($discount),
                'total_amount' => Money::fromMinor($total),
                'deposit_amount' => Money::fromMinor($deposit),
                'status' => RentalContract::RESERVED,
                'terms' => $this->clean($data['terms'] ?? null),
                'notes' => $this->clean($data['notes'] ?? null),
                'employee_id' => $employeeId,
                'created_by' => $actor->id,
            ]);

            ActivityLogger::log(
                'create',
                'rentals',
                $contract,
                "إنشاء عقد التأجير {$contract->contract_number} للسيارة {$car->internal_number}",
                null,
                ['total' => $contract->total_amount, 'deposit' => $contract->deposit_amount, 'days' => $quote['days']],
                $actor->id,
            );

            if ($depositPaid > 0) {
                $this->postDepositIn($actor, $contract, $depositPaid, (string) $method, now()->toDateString(), null);
            }

            return $contract->fresh();
        });
    }

    /** تسليم السيارة للمستأجر: فحص الاستلام وإثبات الإيراد. */
    public function handover(User $actor, RentalContract $contract, array $data): RentalContract
    {
        $odometer = $this->integer($data['odometer'] ?? null, 'قراءة العداد');
        $fuel = $data['fuel'] ?? null;
        if (! isset(self::FUEL[$fuel])) {
            throw new BusinessRuleException('حدد مستوى الوقود.');
        }

        return DB::transaction(function () use ($actor, $contract, $data, $odometer, $fuel) {
            $locked = RentalContract::lockForUpdate()->findOrFail($contract->id);
            $car = Car::lockForUpdate()->find($locked->car_id);

            if ($locked->status !== RentalContract::RESERVED) {
                throw new BusinessRuleException('العقد ليس في حالة حجز.');
            }
            if (! $car) {
                throw new BusinessRuleException('السيارة غير موجودة أو مؤرشفة.');
            }
            if ($car->status !== CarStatus::Available) {
                throw new BusinessRuleException('السيارة غير متاحة للتسليم حالياً (الحالة: '.$car->status->label().').');
            }
            if ($locked->depositRemainingMinor() > 0 && ! $actor->can('rentals.approve')) {
                throw new BusinessRuleException('يجب استلام التأمين كاملاً قبل تسليم السيارة.');
            }

            RentalInspection::create([
                'rental_contract_id' => $locked->id,
                'type' => 'pickup',
                'odometer' => $odometer,
                'fuel_level' => $fuel,
                'condition_notes' => $this->clean($data['condition_notes'] ?? null),
                'damages' => $this->clean($data['damages'] ?? null),
                'inspected_by' => $actor->id,
                'inspected_at' => now(),
            ]);

            $total = Money::toMinor($locked->total_amount);
            $entry = app(JournalService::class)->post([
                'date' => now()->toDateString(),
                'description' => "إيراد تأجير - العقد {$locked->contract_number}",
                'lines' => [
                    ['account_id' => $this->account('receivables')->id, 'debit' => Money::fromMinor($total), 'credit' => 0],
                    ['account_id' => $this->account('rental_revenue')->id, 'debit' => 0, 'credit' => Money::fromMinor($total)],
                ],
                'source_type' => 'rental',
                'source_id' => $locked->id,
            ], $actor);

            $car->update(['status' => CarStatus::Rented]);
            $locked->forceFill([
                'status' => RentalContract::ACTIVE,
                'pickup_at' => now(),
                'odometer_out' => $odometer,
                'rental_journal_entry_id' => $entry->id,
            ])->save();

            ActivityLogger::log('handover', 'rentals', $locked, "تسليم السيارة {$car->internal_number} بالعقد {$locked->contract_number}", null, ['odometer' => $odometer], $actor->id);

            return $locked;
        });
    }

    public function addPayment(User $actor, RentalContract $contract, array $data): RentalPayment
    {
        $minor = Money::toMinor($data['amount'] ?? 0);
        $method = $data['method'] ?? null;

        if ($minor <= 0) {
            throw new BusinessRuleException('المبلغ يجب أن يكون أكبر من صفر.');
        }
        if (! isset(self::METHODS[$method])) {
            throw new BusinessRuleException('اختر طريقة الدفع.');
        }

        return DB::transaction(function () use ($actor, $contract, $data, $minor, $method) {
            $locked = RentalContract::lockForUpdate()->findOrFail($contract->id);

            if (! in_array($locked->status, [RentalContract::ACTIVE, RentalContract::COMPLETED], true)) {
                throw new BusinessRuleException('الدفعات تُسجل بعد تسليم السيارة فقط.');
            }
            if ($minor > $locked->balanceDueMinor()) {
                throw new BusinessRuleException('المبلغ يتجاوز المستحق على العقد.');
            }

            $date = $data['date'] ?? now()->toDateString();
            $entry = $this->moneyIn($actor, $method, $this->account('receivables'), $minor, $date, "دفعة على العقد {$locked->contract_number}", 'rental_payment', $locked->id);

            $payment = RentalPayment::create([
                'rental_contract_id' => $locked->id, 'kind' => 'rent', 'amount' => Money::fromMinor($minor),
                'method' => $method, 'payment_date' => $date, 'journal_entry_id' => $entry->id,
                'notes' => $this->clean($data['notes'] ?? null), 'user_id' => $actor->id,
            ]);

            $locked->forceFill(['paid_amount' => Money::fromMinor(Money::toMinor($locked->paid_amount) + $minor)])->save();

            ActivityLogger::log('payment', 'rentals', $locked, 'دفعة '.Money::fromMinor($minor)." على العقد {$locked->contract_number}", null, ['method' => $method], $actor->id);

            return $payment;
        });
    }

    public function receiveDeposit(User $actor, RentalContract $contract, array $data): RentalPayment
    {
        $minor = Money::toMinor($data['amount'] ?? 0);
        $method = $data['method'] ?? null;

        if ($minor <= 0) {
            throw new BusinessRuleException('المبلغ يجب أن يكون أكبر من صفر.');
        }
        if (! isset(self::METHODS[$method])) {
            throw new BusinessRuleException('اختر طريقة الدفع.');
        }

        return DB::transaction(function () use ($actor, $contract, $data, $minor, $method) {
            $locked = RentalContract::lockForUpdate()->findOrFail($contract->id);

            if (! in_array($locked->status, [RentalContract::RESERVED, RentalContract::ACTIVE], true)) {
                throw new BusinessRuleException('لا يمكن استلام تأمين على هذا العقد.');
            }
            if ($minor > $locked->depositRemainingMinor()) {
                throw new BusinessRuleException('المبلغ يتجاوز المتبقي من التأمين المطلوب.');
            }

            return $this->postDepositIn($actor, $locked, $minor, $method, $data['date'] ?? now()->toDateString(), $data['notes'] ?? null);
        });
    }

    /** استرداد التأمين المحتجز بعد إغلاق العقد أو إلغائه. */
    public function refundDeposit(User $actor, RentalContract $contract, array $data): RentalPayment
    {
        $minor = Money::toMinor($data['amount'] ?? 0);
        $method = $data['method'] ?? null;

        if ($minor <= 0) {
            throw new BusinessRuleException('المبلغ يجب أن يكون أكبر من صفر.');
        }
        if (! isset(self::METHODS[$method])) {
            throw new BusinessRuleException('اختر طريقة الاسترداد.');
        }

        return DB::transaction(function () use ($actor, $contract, $data, $minor, $method) {
            $locked = RentalContract::lockForUpdate()->findOrFail($contract->id);

            if (! in_array($locked->status, [RentalContract::COMPLETED, RentalContract::CANCELLED], true)) {
                throw new BusinessRuleException('يُسترد التأمين بعد إغلاق العقد أو إلغائه.');
            }

            return $this->postDepositRefund($actor, $locked, $minor, $method, $data['date'] ?? now()->toDateString());
        });
    }

    public function addCharge(User $actor, RentalContract $contract, array $data): RentalCharge
    {
        return DB::transaction(function () use ($actor, $contract, $data) {
            $locked = RentalContract::lockForUpdate()->findOrFail($contract->id);

            if ($locked->status !== RentalContract::ACTIVE) {
                throw new BusinessRuleException('الرسوم الإضافية تُسجل على العقود النشطة فقط.');
            }

            return $this->postCharge($actor, $locked, (string) ($data['type'] ?? ''), Money::toMinor($data['amount'] ?? 0), $data['description'] ?? null);
        });
    }

    /**
     * استلام السيارة وإغلاق العقد.
     *
     * @param  array{odometer:mixed, fuel:string, condition_notes?:?string, damages?:?string, charges?:array, apply_deposit?:bool, refund_deposit?:bool, refund_method?:?string}  $data
     */
    public function complete(User $actor, RentalContract $contract, array $data): RentalContract
    {
        $odometer = $this->integer($data['odometer'] ?? null, 'قراءة العداد');
        $fuel = $data['fuel'] ?? null;
        if (! isset(self::FUEL[$fuel])) {
            throw new BusinessRuleException('حدد مستوى الوقود.');
        }

        $applyDeposit = (bool) ($data['apply_deposit'] ?? true);
        $refundDeposit = (bool) ($data['refund_deposit'] ?? true);
        $refundMethod = $data['refund_method'] ?? null;

        return DB::transaction(function () use ($actor, $contract, $data, $odometer, $fuel, $applyDeposit, $refundDeposit, $refundMethod) {
            $locked = RentalContract::lockForUpdate()->findOrFail($contract->id);
            $car = Car::withTrashed()->lockForUpdate()->find($locked->car_id);

            if ($locked->status !== RentalContract::ACTIVE) {
                throw new BusinessRuleException('العقد ليس نشطاً.');
            }
            if ($locked->odometer_out !== null && $odometer < $locked->odometer_out) {
                throw new BusinessRuleException('قراءة العداد عند الاستلام أقل من قراءة التسليم.');
            }

            RentalInspection::create([
                'rental_contract_id' => $locked->id,
                'type' => 'return',
                'odometer' => $odometer,
                'fuel_level' => $fuel,
                'condition_notes' => $this->clean($data['condition_notes'] ?? null),
                'damages' => $this->clean($data['damages'] ?? null),
                'inspected_by' => $actor->id,
                'inspected_at' => now(),
            ]);

            foreach ($data['charges'] ?? [] as $charge) {
                $amount = Money::toMinor($charge['amount'] ?? 0);
                if ($amount > 0) {
                    $this->postCharge($actor, $locked, (string) ($charge['type'] ?? ''), $amount, $charge['description'] ?? null);
                }
            }

            if ($applyDeposit) {
                $apply = min($locked->depositHeldMinor(), max($locked->balanceDueMinor(), 0));
                if ($apply > 0) {
                    $this->postDepositApplied($actor, $locked, $apply);
                }
            }

            if ($refundDeposit && $locked->depositHeldMinor() > 0) {
                if (! isset(self::METHODS[$refundMethod])) {
                    throw new BusinessRuleException('اختر طريقة استرداد التأمين.');
                }
                $this->postDepositRefund($actor, $locked, $locked->depositHeldMinor(), (string) $refundMethod, now()->toDateString());
            }

            if ($car) {
                $car->forceFill(['mileage' => max((int) $car->mileage, $odometer)]);
                if ($car->status === CarStatus::Rented) {
                    $car->status = CarStatus::Available;
                }
                $car->save();
            }

            $locked->forceFill([
                'status' => RentalContract::COMPLETED,
                'returned_at' => now(),
                'odometer_in' => $odometer,
            ])->save();

            ActivityLogger::log('return', 'rentals', $locked, "استلام السيارة وإغلاق العقد {$locked->contract_number}", null, ['odometer' => $odometer, 'balance_due' => Money::fromMinor(max($locked->balanceDueMinor(), 0))], $actor->id);

            return $locked;
        });
    }

    /** إلغاء حجز لم تُسلَّم سيارته؛ يُردّ التأمين المستلم إن وجد. */
    public function cancel(User $actor, RentalContract $contract, string $reason, ?string $refundMethod = null): RentalContract
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new BusinessRuleException('سبب الإلغاء مطلوب.');
        }

        return DB::transaction(function () use ($actor, $contract, $reason, $refundMethod) {
            $locked = RentalContract::lockForUpdate()->findOrFail($contract->id);

            if ($locked->status !== RentalContract::RESERVED) {
                throw new BusinessRuleException('يُلغى الحجز قبل التسليم فقط. العقد النشط يُغلق باستلام السيارة.');
            }

            if ($locked->depositHeldMinor() > 0) {
                if (! isset(self::METHODS[$refundMethod])) {
                    throw new BusinessRuleException('اختر طريقة استرداد التأمين المستلم.');
                }
                $this->postDepositRefund($actor, $locked, $locked->depositHeldMinor(), $refundMethod, now()->toDateString());
            }

            $locked->forceFill([
                'status' => RentalContract::CANCELLED,
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ])->save();

            ActivityLogger::log('cancel', 'rentals', $locked, "إلغاء العقد {$locked->contract_number}: {$reason}", null, null, $actor->id);

            return $locked;
        });
    }

    public function updateInfo(User $actor, RentalContract $contract, array $data): RentalContract
    {
        if (! in_array($contract->status, [RentalContract::RESERVED, RentalContract::ACTIVE], true)) {
            throw new BusinessRuleException('لا يمكن تعديل عقد مغلق أو ملغى.');
        }
        if (trim((string) ($data['renter_name'] ?? '')) === '' || trim((string) ($data['renter_phone'] ?? '')) === '') {
            throw new BusinessRuleException('اسم المستأجر ورقم هاتفه مطلوبان.');
        }

        return DB::transaction(function () use ($actor, $contract, $data) {
            $fields = ['renter_name', 'renter_phone', 'renter_id_number', 'renter_address', 'license_number', 'terms', 'notes'];
            $old = $contract->only($fields);

            $contract->update([
                'renter_name' => trim($data['renter_name']),
                'renter_phone' => trim($data['renter_phone']),
                'renter_id_number' => $this->clean($data['renter_id_number'] ?? null),
                'renter_address' => $this->clean($data['renter_address'] ?? null),
                'license_number' => $this->clean($data['license_number'] ?? null),
                'terms' => $this->clean($data['terms'] ?? null),
                'notes' => $this->clean($data['notes'] ?? null),
            ]);

            ActivityLogger::log('update', 'rentals', $contract, "تعديل بيانات العقد {$contract->contract_number}", $old, $contract->only($fields), $actor->id);

            return $contract;
        });
    }

    // ---------------------------------------------------------------- الحركات المالية

    private function postDepositIn(User $actor, RentalContract $contract, int $minor, string $method, string $date, ?string $notes): RentalPayment
    {
        $entry = $this->moneyIn($actor, $method, $this->account('rental_deposits'), $minor, $date, "تأمين العقد {$contract->contract_number}", 'rental_deposit', $contract->id);

        $payment = RentalPayment::create([
            'rental_contract_id' => $contract->id, 'kind' => 'deposit', 'amount' => Money::fromMinor($minor),
            'method' => $method, 'payment_date' => $date, 'journal_entry_id' => $entry->id,
            'notes' => $this->clean($notes), 'user_id' => $actor->id,
        ]);

        $contract->forceFill(['deposit_received' => Money::fromMinor(Money::toMinor($contract->deposit_received) + $minor)])->save();

        ActivityLogger::log('deposit_in', 'rentals', $contract, 'استلام تأمين '.Money::fromMinor($minor)." للعقد {$contract->contract_number}", null, ['method' => $method], $actor->id);

        return $payment;
    }

    private function postDepositRefund(User $actor, RentalContract $contract, int $minor, string $method, string $date): RentalPayment
    {
        if ($minor <= 0 || $minor > $contract->depositHeldMinor()) {
            throw new BusinessRuleException('مبلغ الاسترداد يتجاوز التأمين المحتجز.');
        }

        $entry = $this->moneyOut($actor, $method, $this->account('rental_deposits'), $minor, $date, "استرداد تأمين العقد {$contract->contract_number}", 'rental_deposit', $contract->id);

        $payment = RentalPayment::create([
            'rental_contract_id' => $contract->id, 'kind' => 'deposit_refund', 'amount' => Money::fromMinor($minor),
            'method' => $method, 'payment_date' => $date, 'journal_entry_id' => $entry->id, 'user_id' => $actor->id,
        ]);

        $contract->forceFill(['deposit_refunded' => Money::fromMinor(Money::toMinor($contract->deposit_refunded) + $minor)])->save();

        ActivityLogger::log('deposit_refund', 'rentals', $contract, 'استرداد تأمين '.Money::fromMinor($minor)." للعقد {$contract->contract_number}", null, ['method' => $method], $actor->id);

        return $payment;
    }

    /** خصم جزء من التأمين لتسوية مستحقات: مدين التأمين / دائن ذمم العملاء. */
    private function postDepositApplied(User $actor, RentalContract $contract, int $minor): void
    {
        $amount = Money::fromMinor($minor);

        $entry = app(JournalService::class)->post([
            'date' => now()->toDateString(),
            'description' => "تسوية مستحقات العقد {$contract->contract_number} من التأمين",
            'lines' => [
                ['account_id' => $this->account('rental_deposits')->id, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $this->account('receivables')->id, 'debit' => 0, 'credit' => $amount],
            ],
            'source_type' => 'rental_deposit',
            'source_id' => $contract->id,
        ], $actor);

        RentalPayment::create([
            'rental_contract_id' => $contract->id, 'kind' => 'deposit_applied', 'amount' => $amount,
            'method' => null, 'payment_date' => now()->toDateString(), 'journal_entry_id' => $entry->id, 'user_id' => $actor->id,
        ]);

        $contract->forceFill(['deposit_applied' => Money::fromMinor(Money::toMinor($contract->deposit_applied) + $minor)])->save();

        ActivityLogger::log('deposit_applied', 'rentals', $contract, "خصم {$amount} من التأمين لتسوية مستحقات العقد {$contract->contract_number}", null, null, $actor->id);
    }

    private function postCharge(User $actor, RentalContract $contract, string $type, int $minor, ?string $description): RentalCharge
    {
        if (! isset(self::CHARGE_TYPES[$type])) {
            throw new BusinessRuleException('نوع الرسوم غير صالح.');
        }
        if ($minor <= 0) {
            throw new BusinessRuleException('مبلغ الرسوم يجب أن يكون أكبر من صفر.');
        }

        $amount = Money::fromMinor($minor);

        $entry = app(JournalService::class)->post([
            'date' => now()->toDateString(),
            'description' => self::CHARGE_TYPES[$type]." - العقد {$contract->contract_number}",
            'lines' => [
                ['account_id' => $this->account('receivables')->id, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $this->account('rental_revenue')->id, 'debit' => 0, 'credit' => $amount],
            ],
            'source_type' => 'rental_charge',
            'source_id' => $contract->id,
        ], $actor);

        $charge = RentalCharge::create([
            'rental_contract_id' => $contract->id, 'type' => $type, 'amount' => $amount,
            'description' => $this->clean($description), 'journal_entry_id' => $entry->id, 'user_id' => $actor->id,
        ]);

        $contract->forceFill(['charges_total' => Money::fromMinor(Money::toMinor($contract->charges_total) + $minor)])->save();

        ActivityLogger::log('charge', 'rentals', $contract, self::CHARGE_TYPES[$type]." {$amount} على العقد {$contract->contract_number}", null, null, $actor->id);

        return $charge;
    }

    /** قبض: نقداً عبر الصندوق (جلسة مفتوحة)، وإلا إلى حساب البنك/المحفظة. */
    private function moneyIn(User $actor, string $method, FinancialAccount $credit, int $minor, string $date, string $description, string $sourceType, int $sourceId): JournalEntry
    {
        $amount = Money::fromMinor($minor);

        if ($method === 'cash') {
            return app(CashboxService::class)->receiveToCash($actor, $credit, $amount, $date, $description, $sourceType, $sourceId);
        }

        return app(JournalService::class)->post([
            'date' => $date,
            'description' => $description,
            'lines' => [
                ['account_id' => $this->account($method)->id, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $credit->id, 'debit' => 0, 'credit' => $amount],
            ],
            'source_type' => $sourceType,
            'source_id' => $sourceId,
        ], $actor);
    }

    /** دفع: نقداً من الصندوق (جلسة ورصيد)، وإلا من البنك/المحفظة (رصيد كافٍ). */
    private function moneyOut(User $actor, string $method, FinancialAccount $debit, int $minor, string $date, string $description, string $sourceType, int $sourceId): JournalEntry
    {
        $amount = Money::fromMinor($minor);

        if ($method === 'cash') {
            return app(CashboxService::class)->payFromCash($actor, $debit, $amount, $date, $description, $sourceType, $sourceId);
        }

        $source = $this->account($method);
        if (app(LedgerService::class)->signedBalanceMinor($source) < $minor) {
            throw new BusinessRuleException('رصيد الحساب المالي غير كافٍ لإتمام الدفع.');
        }

        return app(JournalService::class)->post([
            'date' => $date,
            'description' => $description,
            'lines' => [
                ['account_id' => $debit->id, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $source->id, 'debit' => 0, 'credit' => $amount],
            ],
            'source_type' => $sourceType,
            'source_id' => $sourceId,
        ], $actor);
    }

    private function account(string $key): FinancialAccount
    {
        return FinancialAccount::where('system_key', $key)->firstOrFail();
    }

    private function parseDate(?string $value, string $label): Carbon
    {
        try {
            if ($value === null || trim($value) === '') {
                throw new \InvalidArgumentException;
            }

            return Carbon::parse($value);
        } catch (\Throwable) {
            throw new BusinessRuleException("{$label} غير صالح.");
        }
    }

    private function integer(mixed $value, string $label): int
    {
        if ($value === null || $value === '' || ! is_numeric($value) || (int) $value < 0 || (float) $value != (int) $value) {
            throw new BusinessRuleException("{$label} غير صالحة.");
        }

        return (int) $value;
    }

    private function clean(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);

        return $value === '' ? null : $value;
    }
}

<?php

namespace App\Services;

use App\Enums\CarStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Car;
use App\Models\FinancialAccount;
use App\Models\JournalEntry;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class SaleService
{
    public const METHODS = [
        'cash' => 'نقداً',
        'bank' => 'حوالة / تحويل بنكي',
        'wallet' => 'محفظة إلكترونية',
    ];

    /**
     * @param  array{car_id:int, buyer_name:string, buyer_phone?:?string, buyer_id_number?:?string, buyer_address?:?string, sale_date:string, price:string, discount?:?string, paid?:?string, method?:?string, notes?:?string, employee_id?:?int}  $data
     */
    public function create(User $actor, array $data): Sale
    {
        $price = Money::toMinor($data['price'] ?? 0);
        $discount = Money::toMinor($data['discount'] ?? 0);
        $paid = Money::toMinor($data['paid'] ?? 0);
        $method = $data['method'] ?? null;
        $employeeId = (int) ($data['employee_id'] ?? $actor->id);

        if ($price <= 0) {
            throw new BusinessRuleException('سعر البيع يجب أن يكون أكبر من صفر.');
        }
        if ($discount < 0 || $discount >= $price) {
            throw new BusinessRuleException('الخصم يجب أن يكون أقل من سعر البيع.');
        }
        $final = $price - $discount;

        if ($paid < 0 || $paid > $final) {
            throw new BusinessRuleException('المبلغ المدفوع لا يمكن أن يتجاوز المبلغ النهائي.');
        }
        if ($paid > 0 && ! isset(self::METHODS[$method])) {
            throw new BusinessRuleException('اختر طريقة الدفع.');
        }
        if ($employeeId !== $actor->id && ! $actor->can('sales.view_all')) {
            throw new BusinessRuleException('لا تملك صلاحية تسجيل البيع باسم موظف آخر.');
        }
        if (! User::whereKey($employeeId)->where('is_active', true)->exists()) {
            throw new BusinessRuleException('الموظف المسؤول غير صالح.');
        }

        return DB::transaction(function () use ($actor, $data, $price, $discount, $final, $paid, $method, $employeeId) {
            // قفل صف السيارة يمنع بيعها مرتين بالتزامن.
            $car = Car::lockForUpdate()->find($data['car_id']);

            if (! $car) {
                throw new BusinessRuleException('السيارة غير موجودة أو مؤرشفة.');
            }
            if ($car->status !== CarStatus::Available || ! $car->is_for_sale) {
                throw new BusinessRuleException('السيارة غير متاحة للبيع.');
            }

            if (\App\Models\RentalContract::where('car_id', $car->id)->whereIn('status', ['reserved', 'active'])->exists()) {
                throw new BusinessRuleException('لا يمكن بيع سيارة عليها عقود تأجير قائمة أو محجوزة.');
            }

            $cost = $car->totalCostMinor();
            if ($final < $cost && ! $actor->can('sales.approve')) {
                throw new BusinessRuleException('البيع بأقل من تكلفة السيارة يحتاج صلاحية اعتماد البيع.');
            }

            $sale = Sale::create([
                'invoice_number' => app(SequenceService::class)->next('invoice', 'INV-'),
                'sale_date' => $data['sale_date'],
                'car_id' => $car->id,
                'buyer_name' => trim($data['buyer_name']),
                'buyer_phone' => $this->clean($data['buyer_phone'] ?? null),
                'buyer_id_number' => $this->clean($data['buyer_id_number'] ?? null),
                'buyer_address' => $this->clean($data['buyer_address'] ?? null),
                'list_price' => Money::fromMinor($price),
                'discount' => Money::fromMinor($discount),
                'final_amount' => Money::fromMinor($final),
                'paid_amount' => '0.00',
                'cost_at_sale' => Money::fromMinor($cost),
                'status' => Sale::COMPLETED,
                'notes' => $this->clean($data['notes'] ?? null),
                'employee_id' => $employeeId,
                'created_by' => $actor->id,
            ]);

            $receivable = $this->account('receivables');
            $lines = [
                ['account_id' => $receivable->id, 'debit' => Money::fromMinor($final), 'credit' => 0],
                ['account_id' => $this->account('sales_revenue')->id, 'debit' => 0, 'credit' => Money::fromMinor($final)],
            ];
            if ($cost > 0) {
                $lines[] = ['account_id' => $this->account('cogs')->id, 'debit' => Money::fromMinor($cost), 'credit' => 0];
                $lines[] = ['account_id' => $this->account('inventory')->id, 'debit' => 0, 'credit' => Money::fromMinor($cost)];
            }

            $entry = app(JournalService::class)->post([
                'date' => $data['sale_date'],
                'description' => "بيع السيارة {$car->internal_number} - فاتورة {$sale->invoice_number}",
                'lines' => $lines,
                'source_type' => 'sale',
                'source_id' => $sale->id,
            ], $actor);

            $sale->forceFill(['sale_journal_entry_id' => $entry->id])->save();
            $car->update(['status' => CarStatus::Sold]);

            ActivityLogger::log('sold', 'cars', $car, "بيع السيارة {$car->internal_number} بالفاتورة {$sale->invoice_number}", null, null, $actor->id);

            if ($paid > 0) {
                $this->recordPayment($actor, $sale, $paid, (string) $method, $data['sale_date'], null);
            }

            ActivityLogger::log(
                'create',
                'sales',
                $sale,
                "إنشاء فاتورة البيع {$sale->invoice_number}",
                null,
                ['car' => $car->internal_number, 'final_amount' => $sale->final_amount, 'paid' => Money::fromMinor($paid)],
                $actor->id,
            );

            return $sale->fresh();
        });
    }

    public function addPayment(User $actor, Sale $sale, array $data): SalePayment
    {
        $minor = Money::toMinor($data['amount'] ?? 0);
        $method = $data['method'] ?? null;

        if ($minor <= 0) {
            throw new BusinessRuleException('المبلغ يجب أن يكون أكبر من صفر.');
        }
        if (! isset(self::METHODS[$method])) {
            throw new BusinessRuleException('اختر طريقة الدفع.');
        }

        return DB::transaction(function () use ($actor, $sale, $data, $minor, $method) {
            $locked = Sale::lockForUpdate()->findOrFail($sale->id);

            if ($locked->status !== Sale::COMPLETED) {
                throw new BusinessRuleException('لا يمكن تسجيل دفعة على فاتورة ملغاة.');
            }
            if ($minor > $locked->remainingMinor()) {
                throw new BusinessRuleException('المبلغ يتجاوز المتبقي على الفاتورة.');
            }

            return $this->recordPayment($actor, $locked, $minor, $method, $data['date'] ?? now()->toDateString(), $data['notes'] ?? null);
        });
    }

    public function updateBuyer(User $actor, Sale $sale, array $data): Sale
    {
        if ($sale->status !== Sale::COMPLETED) {
            throw new BusinessRuleException('لا يمكن تعديل فاتورة ملغاة.');
        }
        if (trim((string) ($data['buyer_name'] ?? '')) === '') {
            throw new BusinessRuleException('اسم المشتري مطلوب.');
        }

        return DB::transaction(function () use ($actor, $sale, $data) {
            $old = $sale->only(['buyer_name', 'buyer_phone', 'buyer_id_number', 'buyer_address', 'notes']);
            $sale->update([
                'buyer_name' => trim($data['buyer_name']),
                'buyer_phone' => $this->clean($data['buyer_phone'] ?? null),
                'buyer_id_number' => $this->clean($data['buyer_id_number'] ?? null),
                'buyer_address' => $this->clean($data['buyer_address'] ?? null),
                'notes' => $this->clean($data['notes'] ?? null),
            ]);

            ActivityLogger::log(
                'update',
                'sales',
                $sale,
                "تعديل بيانات المشتري في الفاتورة {$sale->invoice_number}",
                $old,
                $sale->only(['buyer_name', 'buyer_phone', 'buyer_id_number', 'buyer_address', 'notes']),
                $actor->id,
            );

            return $sale;
        });
    }

    /** إلغاء الفاتورة: عكس قيودها ودفعاتها وإعادة السيارة للمتاحة. */
    public function cancel(User $actor, Sale $sale, string $reason): Sale
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new BusinessRuleException('سبب الإلغاء مطلوب.');
        }

        return DB::transaction(function () use ($actor, $sale, $reason) {
            $locked = Sale::with('payments')->lockForUpdate()->findOrFail($sale->id);

            if ($locked->status !== Sale::COMPLETED) {
                throw new BusinessRuleException('الفاتورة ملغاة مسبقاً.');
            }

            $this->assertRefundable($locked);

            $journal = app(JournalService::class);
            $text = "إلغاء الفاتورة {$locked->invoice_number}: {$reason}";

            foreach ($locked->payments as $payment) {
                $journal->reverse(JournalEntry::findOrFail($payment->journal_entry_id), $text, $actor, true);
            }
            $journal->reverse(JournalEntry::findOrFail($locked->sale_journal_entry_id), $text, $actor, true);

            $locked->forceFill([
                'status' => Sale::CANCELLED,
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ])->save();

            $car = Car::withTrashed()->find($locked->car_id);
            if ($car && $car->status === CarStatus::Sold) {
                $car->update(['status' => CarStatus::Available]);
                ActivityLogger::log('unsold', 'cars', $car, "إعادة السيارة {$car->internal_number} للمتاحة بعد إلغاء الفاتورة {$locked->invoice_number}", null, null, $actor->id);
            }

            ActivityLogger::log('cancel', 'sales', $locked, $text, ['status' => Sale::COMPLETED], ['status' => Sale::CANCELLED], $actor->id);

            return $locked;
        });
    }

    /** الإلغاء يرد المبالغ المقبوضة، فيجب توفر الرصيد والجلسة. */
    private function assertRefundable(Sale $sale): void
    {
        $byMethod = [];
        foreach ($sale->payments as $payment) {
            $byMethod[$payment->method] = ($byMethod[$payment->method] ?? 0) + Money::toMinor($payment->amount);
        }

        $ledger = app(LedgerService::class);

        if (($byMethod['cash'] ?? 0) > 0) {
            $cashbox = app(CashboxService::class);
            $cashbox->assertOpen();
            if ($cashbox->balanceMinor() < $byMethod['cash']) {
                throw new BusinessRuleException('رصيد الصندوق غير كافٍ لرد المبالغ النقدية.');
            }
        }

        foreach (['bank', 'wallet'] as $key) {
            if (($byMethod[$key] ?? 0) > 0 && $ledger->signedBalanceMinor($this->account($key)) < $byMethod[$key]) {
                throw new BusinessRuleException('رصيد الحساب المالي غير كافٍ لرد المبالغ المستلمة.');
            }
        }
    }

    private function recordPayment(User $actor, Sale $sale, int $minor, string $method, string $date, ?string $notes): SalePayment
    {
        $receivable = $this->account('receivables');
        $amount = Money::fromMinor($minor);
        $description = "دفعة على الفاتورة {$sale->invoice_number}";

        if ($method === 'cash') {
            $entry = app(CashboxService::class)->receiveToCash($actor, $receivable, $amount, $date, $description, 'sale_payment', $sale->id);
        } else {
            $entry = app(JournalService::class)->post([
                'date' => $date,
                'description' => $description,
                'lines' => [
                    ['account_id' => $this->account($method)->id, 'debit' => $amount, 'credit' => 0],
                    ['account_id' => $receivable->id, 'debit' => 0, 'credit' => $amount],
                ],
                'source_type' => 'sale_payment',
                'source_id' => $sale->id,
            ], $actor);
        }

        $payment = SalePayment::create([
            'sale_id' => $sale->id,
            'payment_date' => $date,
            'amount' => $amount,
            'method' => $method,
            'journal_entry_id' => $entry->id,
            'notes' => $this->clean($notes),
            'received_by' => $actor->id,
        ]);

        $sale->forceFill(['paid_amount' => Money::fromMinor(Money::toMinor($sale->paid_amount) + $minor)])->save();

        ActivityLogger::log('payment', 'sales', $sale, "دفعة {$amount} على الفاتورة {$sale->invoice_number} (".self::METHODS[$method].')', null, ['amount' => $amount, 'method' => $method], $actor->id);

        return $payment;
    }

    private function account(string $key): FinancialAccount
    {
        return FinancialAccount::where('system_key', $key)->firstOrFail();
    }

    private function clean(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);

        return $value === '' ? null : $value;
    }
}

<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Exceptions\BusinessRuleException;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Models\MaintenanceRecord;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * مشتريات الموردين (مستلزمات/قطع غيار) وذممهم الدائنة.
 * قيد الفاتورة: مدين حساب تصنيف المصروف / دائن ذمم الموردين، والدفع: مدين ذمم الموردين / دائن الصندوق أو البنك.
 */
class PurchaseService
{
    /**
     * @param  array{supplier_id:int, purchase_date:string, category_id:int, items:array, discount?:?string, notes?:?string, paid?:?string, method?:?string}  $data
     */
    public function create(User $actor, array $data): Purchase
    {
        $supplier = Supplier::find($data['supplier_id'] ?? null);
        if (! $supplier || ! $supplier->is_active) {
            throw new BusinessRuleException('المورد غير صالح.');
        }

        $category = ExpenseCategory::with('account')->find($data['category_id'] ?? null);
        if (! $category || ! $category->is_active || $category->account->type !== AccountType::Expense) {
            throw new BusinessRuleException('تصنيف المشتريات غير صالح.');
        }

        $lines = [];
        $subtotal = 0;
        foreach (array_values($data['items'] ?? []) as $item) {
            $desc = trim((string) ($item['description'] ?? ''));
            $qty = (float) ($item['quantity'] ?? 0);
            $unit = Money::toMinor($item['unit_cost'] ?? 0);

            if ($desc === '' && $qty == 0 && $unit == 0) {
                continue;
            }
            if ($desc === '' || $qty <= 0 || $unit < 0) {
                throw new BusinessRuleException('بيانات أحد بنود الفاتورة غير صالحة.');
            }

            $total = (int) round($qty * $unit);
            $lines[] = ['description' => $desc, 'quantity' => $qty, 'unit' => $unit, 'total' => $total];
            $subtotal += $total;
        }

        if ($lines === []) {
            throw new BusinessRuleException('أضف بنداً واحداً على الأقل.');
        }

        $discount = Money::toMinor($data['discount'] ?? 0);
        if ($discount < 0 || $discount >= $subtotal) {
            throw new BusinessRuleException('الخصم يجب أن يكون أقل من إجمالي الفاتورة.');
        }
        $total = $subtotal - $discount;

        $paid = Money::toMinor($data['paid'] ?? 0);
        if ($paid < 0 || $paid > $total) {
            throw new BusinessRuleException('المدفوع لا يمكن أن يتجاوز إجمالي الفاتورة.');
        }
        if ($paid > 0 && ! isset(MoneyMovement::METHODS[$data['method'] ?? ''])) {
            throw new BusinessRuleException('اختر طريقة الدفع.');
        }
        if ($paid > 0 && ! $actor->can('purchases.approve')) {
            throw new BusinessRuleException('تسجيل دفعة مع الفاتورة يحتاج صلاحية اعتماد المشتريات.');
        }

        return DB::transaction(function () use ($actor, $data, $supplier, $category, $lines, $subtotal, $discount, $total, $paid) {
            $money = app(MoneyMovement::class);

            $purchase = Purchase::create([
                'purchase_number' => app(SequenceService::class)->next('purchase', 'PUR-'),
                'type' => 'general',
                'supplier_id' => $supplier->id,
                'purchase_date' => $data['purchase_date'] ?? now()->toDateString(),
                'category_id' => $category->id,
                'subtotal' => Money::fromMinor($subtotal),
                'discount' => Money::fromMinor($discount),
                'total_amount' => Money::fromMinor($total),
                'paid_amount' => '0.00',
                'status' => Purchase::OPEN,
                'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
                'created_by' => $actor->id,
            ]);

            foreach ($lines as $l) {
                $purchase->items()->create([
                    'description' => $l['description'], 'quantity' => $l['quantity'],
                    'unit_cost' => Money::fromMinor($l['unit']), 'total' => Money::fromMinor($l['total']),
                ]);
            }

            $amount = Money::fromMinor($total);
            $entry = app(JournalService::class)->post([
                'date' => $purchase->purchase_date->toDateString(),
                'description' => "فاتورة شراء {$purchase->purchase_number} - {$supplier->name}",
                'lines' => [
                    ['account_id' => $category->account_id, 'debit' => $amount, 'credit' => 0],
                    ['account_id' => $money->account('suppliers_payable')->id, 'debit' => 0, 'credit' => $amount],
                ],
                'source_type' => 'purchase',
                'source_id' => $purchase->id,
            ], $actor);
            $purchase->forceFill(['journal_entry_id' => $entry->id])->save();

            ActivityLogger::log('create', 'purchases', $purchase, "إنشاء فاتورة الشراء {$purchase->purchase_number} من {$supplier->name}", null, ['total' => $amount], $actor->id);

            if ($paid > 0) {
                $this->pay($actor, $purchase, ['amount' => Money::fromMinor($paid), 'method' => $data['method'], 'date' => $purchase->purchase_date->toDateString()]);
            }

            return $purchase->fresh();
        });
    }

    /** دفعة لمورد مقابل فاتورة شراء أو سجل صيانة. */
    public function pay(User $actor, Model $payable, array $data): SupplierPayment
    {
        $minor = Money::toMinor($data['amount'] ?? 0);
        $method = $data['method'] ?? '';

        if ($minor <= 0) {
            throw new BusinessRuleException('المبلغ يجب أن يكون أكبر من صفر.');
        }
        if (! isset(MoneyMovement::METHODS[$method])) {
            throw new BusinessRuleException('اختر طريقة الدفع.');
        }

        return DB::transaction(function () use ($actor, $payable, $data, $minor, $method) {
            $locked = $payable::lockForUpdate()->findOrFail($payable->id);

            if (! $locked->isPayable()) {
                throw new BusinessRuleException('لا يمكن تسجيل دفعة على هذا السجل في حالته الحالية.');
            }
            if ($minor > $locked->remainingMinor()) {
                throw new BusinessRuleException('المبلغ يتجاوز المتبقي المستحق للمورد.');
            }

            $date = $data['date'] ?? now()->toDateString();
            $money = app(MoneyMovement::class);
            $entry = $money->out($actor, $method, $money->account('suppliers_payable'), $minor, $date, 'دفعة لمورد - '.$locked->payableLabel(), $locked->payableSourceType(), $locked->id);

            $payment = SupplierPayment::create([
                'payable_type' => $locked->getMorphClass(), 'payable_id' => $locked->id, 'supplier_id' => $locked->supplier_id,
                'amount' => Money::fromMinor($minor), 'method' => $method, 'payment_date' => $date,
                'journal_entry_id' => $entry->id,
                'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
                'user_id' => $actor->id,
            ]);

            $locked->forceFill(['paid_amount' => Money::fromMinor(Money::toMinor($locked->paid_amount) + $minor)])->save();

            ActivityLogger::log('payment', $locked instanceof MaintenanceRecord ? 'maintenance' : 'purchases', $locked, 'دفعة '.Money::fromMinor($minor).' - '.$locked->payableLabel(), null, ['method' => $method], $actor->id);

            return $payment;
        });
    }

    public function cancel(User $actor, Purchase $purchase, string $reason): Purchase
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new BusinessRuleException('سبب الإلغاء مطلوب.');
        }

        return DB::transaction(function () use ($actor, $purchase, $reason) {
            $locked = Purchase::lockForUpdate()->findOrFail($purchase->id);

            if ($locked->type !== 'general') {
                throw new BusinessRuleException('فواتير شراء السيارات تُعالج من شاشة السيارة.');
            }
            if ($locked->status !== Purchase::OPEN) {
                throw new BusinessRuleException('الفاتورة ملغاة مسبقاً.');
            }
            if (Money::toMinor($locked->paid_amount) > 0) {
                throw new BusinessRuleException('لا يمكن إلغاء فاتورة سُددت منها دفعات.');
            }

            app(JournalService::class)->reverse(JournalEntry::findOrFail($locked->journal_entry_id), "إلغاء فاتورة شراء {$locked->purchase_number}: {$reason}", $actor, true);

            $locked->forceFill(['status' => Purchase::CANCELLED, 'cancelled_by' => $actor->id, 'cancelled_at' => now(), 'cancel_reason' => $reason])->save();
            ActivityLogger::log('cancel', 'purchases', $locked, "إلغاء فاتورة الشراء {$locked->purchase_number}: {$reason}", null, null, $actor->id);

            return $locked;
        });
    }
}

<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Exceptions\BusinessRuleException;
use App\Models\Car;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class ExpenseService
{
    /**
     * مصروف مدفوع فعلياً. إن كان خصماً على موظف يُسجَّل ذمة على الموظف (بدل مصروف تشغيل)
     * ويُنشأ خصم معلق يُسترد من راتبه عند اعتماد المسير، فلا يُحتسب مرتين.
     */
    public function create(User $actor, array $data): Expense
    {
        $minor = Money::toMinor($data['amount'] ?? 0);
        $method = $data['method'] ?? '';
        $description = trim((string) ($data['description'] ?? ''));
        $deduct = (bool) ($data['deduct_from_salary'] ?? false);

        if ($minor <= 0) {
            throw new BusinessRuleException('المبلغ يجب أن يكون أكبر من صفر.');
        }
        if ($description === '') {
            throw new BusinessRuleException('وصف المصروف مطلوب.');
        }
        if (! isset(MoneyMovement::METHODS[$method])) {
            throw new BusinessRuleException('اختر طريقة الدفع.');
        }

        $category = ExpenseCategory::with('account')->find($data['category_id'] ?? null);
        if (! $category || ! $category->is_active) {
            throw new BusinessRuleException('تصنيف المصروف غير صالح.');
        }

        $employee = null;
        if (! empty($data['employee_id'])) {
            $employee = Employee::find($data['employee_id']);
            if (! $employee) {
                throw new BusinessRuleException('الموظف غير موجود.');
            }
        }
        if ($deduct) {
            if (! $employee) {
                throw new BusinessRuleException('اختر الموظف لتطبيق الخصم من راتبه.');
            }
            if (! $actor->can('payroll.create')) {
                throw new BusinessRuleException('الخصم من الراتب يحتاج صلاحية إدارة الخصومات.');
            }
        }

        $car = null;
        if (! empty($data['car_id'])) {
            $car = Car::withTrashed()->find($data['car_id']);
            if (! $car) {
                throw new BusinessRuleException('السيارة غير موجودة.');
            }
        }

        return DB::transaction(function () use ($actor, $data, $minor, $method, $description, $deduct, $category, $employee, $car) {
            $date = $data['expense_date'] ?? now()->toDateString();
            $money = app(MoneyMovement::class);

            $expense = Expense::create([
                'expense_number' => app(SequenceService::class)->next('expense', 'EXP-'),
                'category_id' => $category->id,
                'amount' => Money::fromMinor($minor),
                'expense_date' => $date,
                'description' => $description,
                'method' => $method,
                'car_id' => $car?->id,
                'employee_id' => $employee?->id,
                'deduct_from_salary' => $deduct,
                'status' => Expense::POSTED,
                'created_by' => $actor->id,
            ]);

            $debit = $deduct ? $money->account('employee_advances') : $category->account;
            $entry = $money->out($actor, $method, $debit, $minor, $date, "مصروف {$expense->expense_number}: {$description}", 'expense', $expense->id);
            $expense->forceFill(['journal_entry_id' => $entry->id])->save();

            if ($deduct) {
                $deduction = app(AdjustmentService::class)->addDeduction($actor, $employee, [
                    'amount' => Money::fromMinor($minor), 'type' => 'other',
                    'reason' => "مصروف {$expense->expense_number}: {$description}",
                    'date' => $date, 'credit_to' => 'employee_receivable',
                    'source_type' => 'expense', 'source_id' => $expense->id,
                ]);
                $expense->forceFill(['deduction_id' => $deduction->id])->save();
            }

            ActivityLogger::log('create', 'expenses', $expense, "تسجيل المصروف {$expense->expense_number} ({$category->name}) ".$expense->amount, null, ['deduct' => $deduct], $actor->id);

            return $expense->fresh();
        });
    }

    public function void(User $actor, Expense $expense, string $reason): Expense
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new BusinessRuleException('سبب الإلغاء مطلوب.');
        }

        return DB::transaction(function () use ($actor, $expense, $reason) {
            $locked = Expense::lockForUpdate()->findOrFail($expense->id);

            if ($locked->status !== Expense::POSTED) {
                throw new BusinessRuleException('المصروف ملغى مسبقاً.');
            }

            if ($locked->deduction_id) {
                $deduction = \App\Models\EmployeeDeduction::lockForUpdate()->find($locked->deduction_id);
                if ($deduction && $deduction->status === 'applied') {
                    throw new BusinessRuleException('خُصم هذا المصروف من راتب الموظف في مسير معتمد، ولا يمكن إلغاؤه.');
                }
                if ($deduction && $deduction->status === 'pending') {
                    $deduction->update(['status' => 'cancelled']);
                }
            }

            app(JournalService::class)->reverse(\App\Models\JournalEntry::findOrFail($locked->journal_entry_id), "إلغاء مصروف {$locked->expense_number}: {$reason}", $actor, true);

            $locked->forceFill([
                'status' => Expense::VOIDED, 'void_reason' => $reason, 'voided_by' => $actor->id, 'voided_at' => now(),
            ])->save();

            ActivityLogger::log('void', 'expenses', $locked, "إلغاء المصروف {$locked->expense_number}: {$reason}", null, null, $actor->id);

            return $locked;
        });
    }

    public function saveCategory(User $actor, ?ExpenseCategory $category, string $name, int $accountId, bool $active = true): ExpenseCategory
    {
        $account = FinancialAccount::find($accountId);
        if (! $account || $account->type !== AccountType::Expense || ! $account->is_postable || ! $account->is_active) {
            throw new BusinessRuleException('اختر حساب مصروف صالحاً للتصنيف.');
        }
        if ($category && $category->expenses()->exists() && $category->account_id !== $account->id) {
            throw new BusinessRuleException('لا يمكن تغيير حساب تصنيف عليه مصروفات.');
        }

        return DB::transaction(function () use ($actor, $category, $name, $account, $active) {
            $payload = ['name' => trim($name), 'account_id' => $account->id, 'is_active' => $active];
            $category = $category ? tap($category)->update($payload) : ExpenseCategory::create($payload);
            ActivityLogger::log('category_save', 'expenses', $category, "حفظ تصنيف المصروفات {$category->name}", null, null, $actor->id);

            return $category;
        });
    }

    public function deleteCategory(User $actor, ExpenseCategory $category): void
    {
        if ($category->expenses()->exists() || \App\Models\Purchase::where('category_id', $category->id)->exists()) {
            throw new BusinessRuleException('لا يمكن حذف تصنيف مستخدم. عطّله بدلاً من ذلك.');
        }

        $name = $category->name;
        $category->delete();
        ActivityLogger::log('category_delete', 'expenses', null, "حذف تصنيف المصروفات {$name}", null, null, $actor->id);
    }
}

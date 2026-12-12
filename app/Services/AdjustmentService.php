<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeBonus;
use App\Models\EmployeeDeduction;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** الخصومات والمكافآت والسلف. تدخل المسير عند اعتماده، ولا تُحتسب مرتين. */
class AdjustmentService
{
    public function addDeduction(User $actor, Employee $employee, array $data): EmployeeDeduction
    {
        $this->assertEmployee($employee);
        $minor = Money::toMinor($data['amount'] ?? 0);
        $type = $data['type'] ?? '';
        $reason = trim((string) ($data['reason'] ?? ''));
        $creditTo = $data['credit_to'] ?? 'salary_expense';

        if ($minor <= 0) {
            throw new BusinessRuleException('مبلغ الخصم يجب أن يكون أكبر من صفر.');
        }
        if (! isset(EmployeeDeduction::TYPES[$type])) {
            throw new BusinessRuleException('نوع الخصم غير صالح.');
        }
        if ($reason === '') {
            throw new BusinessRuleException('سبب الخصم مطلوب.');
        }
        if (! in_array($creditTo, ['salary_expense', 'employee_receivable'], true)) {
            throw new BusinessRuleException('جهة قيد الخصم غير صالحة.');
        }
        if (! empty($data['source_type']) && ! empty($data['source_id'])
            && EmployeeDeduction::where('source_type', $data['source_type'])->where('source_id', $data['source_id'])->where('status', '!=', 'cancelled')->exists()) {
            throw new BusinessRuleException('هذا المصدر خُصم من الموظف مسبقاً.');
        }

        return DB::transaction(function () use ($actor, $employee, $minor, $type, $reason, $creditTo, $data) {
            $deduction = $employee->deductions()->create([
                'amount' => Money::fromMinor($minor),
                'type' => $type,
                'reason' => $reason,
                'deduction_date' => $data['date'] ?? now()->toDateString(),
                'credit_to' => $creditTo,
                'source_type' => $data['source_type'] ?? null,
                'source_id' => $data['source_id'] ?? null,
                'status' => 'pending',
                'created_by' => $actor->id,
            ]);

            ActivityLogger::log('deduction_add', 'payroll', $employee, "خصم {$deduction->amount} على {$employee->full_name}: {$reason}", null, ['type' => $type], $actor->id);

            return $deduction;
        });
    }

    public function cancelDeduction(User $actor, EmployeeDeduction $deduction): void
    {
        if ($deduction->status !== 'pending') {
            throw new BusinessRuleException('لا يمكن إلغاء خصم مطبق على مسير أو ملغى.');
        }

        DB::transaction(function () use ($actor, $deduction) {
            $deduction->update(['status' => 'cancelled']);
            ActivityLogger::log('deduction_cancel', 'payroll', Employee::withTrashed()->find($deduction->employee_id), "إلغاء خصم {$deduction->amount}: {$deduction->reason}", null, null, $actor->id);
        });
    }

    public function addBonus(User $actor, Employee $employee, array $data): EmployeeBonus
    {
        $this->assertEmployee($employee);
        $minor = Money::toMinor($data['amount'] ?? 0);
        $reason = trim((string) ($data['reason'] ?? ''));

        if ($minor <= 0) {
            throw new BusinessRuleException('مبلغ المكافأة يجب أن يكون أكبر من صفر.');
        }
        if ($reason === '') {
            throw new BusinessRuleException('سبب المكافأة مطلوب.');
        }

        return DB::transaction(function () use ($actor, $employee, $minor, $reason, $data) {
            $bonus = $employee->bonuses()->create([
                'amount' => Money::fromMinor($minor), 'reason' => $reason,
                'bonus_date' => $data['date'] ?? now()->toDateString(), 'status' => 'pending', 'created_by' => $actor->id,
            ]);
            ActivityLogger::log('bonus_add', 'payroll', $employee, "مكافأة {$bonus->amount} لـ {$employee->full_name}: {$reason}", null, null, $actor->id);

            return $bonus;
        });
    }

    public function cancelBonus(User $actor, EmployeeBonus $bonus): void
    {
        if ($bonus->status !== 'pending') {
            throw new BusinessRuleException('لا يمكن إلغاء مكافأة مطبقة على مسير أو ملغاة.');
        }

        DB::transaction(function () use ($actor, $bonus) {
            $bonus->update(['status' => 'cancelled']);
            ActivityLogger::log('bonus_cancel', 'payroll', Employee::withTrashed()->find($bonus->employee_id), "إلغاء مكافأة {$bonus->amount}: {$bonus->reason}", null, null, $actor->id);
        });
    }

    /** صرف سلفة: مدين سلف الموظفين / دائن الصندوق أو البنك. */
    public function issueAdvance(User $actor, Employee $employee, array $data): EmployeeAdvance
    {
        $this->assertEmployee($employee);
        $minor = Money::toMinor($data['amount'] ?? 0);
        $installment = Money::toMinor($data['installment'] ?? 0);
        $method = $data['method'] ?? '';

        if ($minor <= 0) {
            throw new BusinessRuleException('مبلغ السلفة يجب أن يكون أكبر من صفر.');
        }
        if ($installment < 0 || $installment > $minor) {
            throw new BusinessRuleException('قسط السداد الشهري غير صالح.');
        }
        if (! isset(MoneyMovement::METHODS[$method])) {
            throw new BusinessRuleException('اختر طريقة صرف السلفة.');
        }

        return DB::transaction(function () use ($actor, $employee, $minor, $installment, $method, $data) {
            $date = $data['date'] ?? now()->toDateString();
            $money = app(MoneyMovement::class);

            $advance = $employee->advances()->create([
                'amount' => Money::fromMinor($minor), 'advance_date' => $date, 'method' => $method,
                'installment' => Money::fromMinor($installment), 'repaid_amount' => '0.00',
                'status' => 'active', 'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
                'created_by' => $actor->id,
            ]);

            $entry = $money->out($actor, $method, $money->account('employee_advances'), $minor, $date, "سلفة للموظف {$employee->employee_number} - {$employee->full_name}", 'employee_advance', $advance->id);
            $advance->forceFill(['journal_entry_id' => $entry->id])->save();

            ActivityLogger::log('advance_issue', 'payroll', $employee, "صرف سلفة {$advance->amount} للموظف {$employee->full_name}", null, ['installment' => $advance->installment], $actor->id);

            return $advance;
        });
    }

    /** إلغاء سلفة لم يُسدَّد منها شيء بعكس قيدها. */
    public function cancelAdvance(User $actor, EmployeeAdvance $advance, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new BusinessRuleException('سبب الإلغاء مطلوب.');
        }

        DB::transaction(function () use ($actor, $advance, $reason) {
            $locked = EmployeeAdvance::lockForUpdate()->findOrFail($advance->id);

            if ($locked->status !== 'active' || Money::toMinor($locked->repaid_amount) > 0) {
                throw new BusinessRuleException('لا يمكن إلغاء سلفة سُدد جزء منها أو ملغاة.');
            }

            app(JournalService::class)->reverse(\App\Models\JournalEntry::findOrFail($locked->journal_entry_id), "إلغاء سلفة: {$reason}", $actor, true);
            $locked->update(['status' => 'cancelled']);

            ActivityLogger::log('advance_cancel', 'payroll', Employee::withTrashed()->find($locked->employee_id), "إلغاء سلفة {$locked->amount}: {$reason}", null, null, $actor->id);
        });
    }

    private function assertEmployee(Employee $employee): void
    {
        if ($employee->trashed() || $employee->status === 'terminated') {
            throw new BusinessRuleException('لا يمكن تسجيل حركات على موظف منتهي الخدمة أو مؤرشف.');
        }
    }
}

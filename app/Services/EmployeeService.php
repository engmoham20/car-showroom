<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAllowance;
use App\Models\JobTitle;
use App\Models\PayrollItem;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class EmployeeService
{
    private const FIELDS = [
        'full_name', 'gender', 'birth_date', 'phone', 'phone2', 'email', 'address', 'national_id',
        'marital_status', 'department_id', 'job_title_id', 'hire_date', 'employment_type', 'status',
        'notes', 'user_id',
    ];

    private const SALARY_FIELDS = ['base_salary', 'pay_method', 'pay_day'];

    public function create(User $actor, array $data): Employee
    {
        $payload = $this->normalize($data);
        $salary = $this->salaryPayload($data);

        if ($salary !== [] && ! $actor->can('payroll.edit') && Money::toMinor($salary['base_salary'] ?? 0) > 0) {
            throw new BusinessRuleException('تحديد الراتب يحتاج صلاحية إدارة الرواتب.');
        }

        $this->assertUser($payload['user_id'] ?? null, null);

        return DB::transaction(function () use ($actor, $payload, $salary, $data) {
            $employee = Employee::create($payload + $salary + [
                'employee_number' => app(SequenceService::class)->next('employee', 'EMP-', 4),
                'photo_path' => $data['photo_path'] ?? null,
                'created_by' => $actor->id,
            ]);

            ActivityLogger::log('create', 'employees', $employee, "إضافة الموظف {$employee->employee_number} - {$employee->full_name}", null, ['status' => $employee->status], $actor->id);

            return $employee->fresh();
        });
    }

    public function update(User $actor, Employee $employee, array $data): Employee
    {
        if ($employee->trashed()) {
            throw new BusinessRuleException('لا يمكن تعديل موظف مؤرشف.');
        }

        $payload = $this->normalize($data);
        $salary = $this->salaryPayload($data);

        if ($salary !== []) {
            $changed = Money::toMinor($salary['base_salary']) !== Money::toMinor($employee->base_salary)
                || $salary['pay_method'] !== $employee->pay_method
                || ($salary['pay_day'] ?? null) !== $employee->pay_day;

            if ($changed && ! $actor->can('payroll.edit')) {
                throw new BusinessRuleException('تعديل الراتب أو طريقة الصرف يحتاج صلاحية إدارة الرواتب.');
            }
            if (! $changed) {
                $salary = [];
            }
        }

        if ($payload['status'] === 'terminated' && $employee->status !== 'terminated') {
            throw new BusinessRuleException('إنهاء الخدمة يتم من خيار «إنهاء الخدمة» في ملف الموظف.');
        }

        $this->assertUser($payload['user_id'] ?? null, $employee->id);

        return DB::transaction(function () use ($actor, $employee, $payload, $salary, $data) {
            $employee->fill($payload + $salary);
            if (array_key_exists('photo_path', $data) && $data['photo_path']) {
                $employee->photo_path = $data['photo_path'];
            }

            $dirty = $employee->getDirty();
            $old = array_intersect_key($employee->getOriginal(), $dirty);
            $employee->save();

            if ($dirty !== []) {
                ActivityLogger::log('update', 'employees', $employee, "تعديل الموظف {$employee->employee_number}", $old, array_intersect_key($employee->getAttributes(), $dirty), $actor->id);
            }

            return $employee;
        });
    }

    public function terminate(User $actor, Employee $employee, string $date, ?string $reason = null): Employee
    {
        if ($employee->status === 'terminated') {
            throw new BusinessRuleException('الموظف منتهي الخدمة مسبقاً.');
        }

        $hasDebt = $employee->advances()->where('status', 'active')->exists();

        return DB::transaction(function () use ($actor, $employee, $date, $reason, $hasDebt) {
            $employee->update(['status' => 'terminated', 'termination_date' => $date]);

            ActivityLogger::log('terminate', 'employees', $employee, "إنهاء خدمة الموظف {$employee->employee_number}".($reason ? ": {$reason}" : '').($hasDebt ? ' (عليه سلف قائمة)' : ''), null, ['termination_date' => $date], $actor->id);

            return $employee;
        });
    }

    public function archive(User $actor, Employee $employee): void
    {
        if (PayrollItem::where('employee_id', $employee->id)->exists() || $employee->advances()->exists()
            || $employee->deductions()->exists() || $employee->bonuses()->exists()) {
            throw new BusinessRuleException('لا يمكن أرشفة موظف له حركات مالية أو رواتب. أنهِ خدمته بدلاً من ذلك.');
        }

        DB::transaction(function () use ($actor, $employee) {
            $employee->delete();
            ActivityLogger::log('archive', 'employees', $employee, "أرشفة الموظف {$employee->employee_number}", null, null, $actor->id);
        });
    }

    public function addAllowance(User $actor, Employee $employee, string $name, string $amount): EmployeeAllowance
    {
        $this->assertCanEditSalary($actor);
        $minor = Money::toMinor($amount);
        if (trim($name) === '' || $minor <= 0) {
            throw new BusinessRuleException('اسم البدل ومبلغه مطلوبان.');
        }

        return DB::transaction(function () use ($actor, $employee, $name, $minor) {
            $allowance = $employee->allowances()->create(['name' => trim($name), 'amount' => Money::fromMinor($minor), 'is_active' => true]);
            ActivityLogger::log('allowance_add', 'employees', $employee, "إضافة بدل «{$allowance->name}» ".$allowance->amount." للموظف {$employee->employee_number}", null, null, $actor->id);

            return $allowance;
        });
    }

    public function toggleAllowance(User $actor, EmployeeAllowance $allowance): void
    {
        $this->assertCanEditSalary($actor);
        $allowance->update(['is_active' => ! $allowance->is_active]);
        ActivityLogger::log('allowance_toggle', 'employees', Employee::withTrashed()->find($allowance->employee_id), ($allowance->is_active ? 'تفعيل' : 'إيقاف')." البدل «{$allowance->name}»", null, null, $actor->id);
    }

    public function removeAllowance(User $actor, EmployeeAllowance $allowance): void
    {
        $this->assertCanEditSalary($actor);
        $employee = Employee::withTrashed()->find($allowance->employee_id);
        $name = $allowance->name;
        $allowance->delete();
        ActivityLogger::log('allowance_remove', 'employees', $employee, "حذف البدل «{$name}»", null, null, $actor->id);
    }

    public function saveDepartment(?Department $department, string $name): Department
    {
        $name = trim($name);

        return $department ? tap($department)->update(['name' => $name]) : Department::create(['name' => $name]);
    }

    public function saveJobTitle(?JobTitle $title, string $name): JobTitle
    {
        $name = trim($name);

        return $title ? tap($title)->update(['name' => $name]) : JobTitle::create(['name' => $name]);
    }

    public function deleteDepartment(Department $department): void
    {
        if ($department->employees()->withTrashed()->exists()) {
            throw new BusinessRuleException('لا يمكن حذف قسم مرتبط بموظفين.');
        }
        $department->delete();
    }

    public function deleteJobTitle(JobTitle $title): void
    {
        if ($title->employees()->withTrashed()->exists()) {
            throw new BusinessRuleException('لا يمكن حذف مسمى وظيفي مرتبط بموظفين.');
        }
        $title->delete();
    }

    private function assertCanEditSalary(User $actor): void
    {
        if (! $actor->can('payroll.edit')) {
            throw new BusinessRuleException('هذه العملية تحتاج صلاحية إدارة الرواتب.');
        }
    }

    private function assertUser(?int $userId, ?int $ignoreEmployeeId): void
    {
        if ($userId === null) {
            return;
        }
        if (! User::whereKey($userId)->exists()) {
            throw new BusinessRuleException('حساب المستخدم المحدد غير موجود.');
        }
        $taken = Employee::withTrashed()->where('user_id', $userId)
            ->when($ignoreEmployeeId, fn ($q) => $q->where('id', '!=', $ignoreEmployeeId))->exists();
        if ($taken) {
            throw new BusinessRuleException('حساب المستخدم مرتبط بموظف آخر.');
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
            $out[$field] = ($value === '' || $value === null) ? null : $value;
        }

        $out['status'] = $out['status'] ?? 'active';
        $out['employment_type'] = $out['employment_type'] ?? 'full_time';
        foreach (['department_id', 'job_title_id', 'user_id'] as $k) {
            $out[$k] = $out[$k] !== null ? (int) $out[$k] : null;
        }

        if (($out['full_name'] ?? null) === null) {
            throw new BusinessRuleException('اسم الموظف مطلوب.');
        }

        return $out;
    }

    private function salaryPayload(array $data): array
    {
        if (! array_key_exists('base_salary', $data) && ! array_key_exists('pay_method', $data)) {
            return [];
        }

        $method = $data['pay_method'] ?? 'cash';
        if (! isset(SaleService::METHODS[$method])) {
            throw new BusinessRuleException('طريقة صرف الراتب غير صالحة.');
        }

        $day = $data['pay_day'] ?? null;
        $day = ($day === '' || $day === null) ? null : (int) $day;
        if ($day !== null && ($day < 1 || $day > 31)) {
            throw new BusinessRuleException('يوم الاستحقاق يجب أن يكون بين 1 و31.');
        }

        $minor = Money::toMinor($data['base_salary'] ?? 0);
        if ($minor < 0) {
            throw new BusinessRuleException('الراتب غير صالح.');
        }

        return ['base_salary' => Money::fromMinor($minor), 'pay_method' => $method, 'pay_day' => $day];
    }
}

<?php

namespace App\Livewire\Employees;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobTitle;
use App\Models\User;
use App\Services\EmployeeService;
use App\Services\SaleService;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;

class Form extends Component
{
    use AuthorizesPermissions;
    use WithFileUploads;

    public ?int $employeeId = null;

    public string $full_name = '';
    public string $gender = '';
    public string $birth_date = '';
    public string $phone = '';
    public string $phone2 = '';
    public string $email = '';
    public string $address = '';
    public string $national_id = '';
    public string $marital_status = '';
    public string $department_id = '';
    public string $job_title_id = '';
    public string $hire_date = '';
    public string $employment_type = 'full_time';
    public string $status = 'active';
    public string $notes = '';
    public string $user_id = '';
    public string $base_salary = '';
    public string $pay_method = 'cash';
    public string $pay_day = '';

    public ?string $currentPhoto = null;

    public $photo = null;

    public function mount(?int $employeeId = null): void
    {
        $this->employeeId = $employeeId;

        if ($employeeId === null) {
            $this->ensureCan('employees.create');
            $this->hire_date = now()->toDateString();

            return;
        }

        $this->ensureCan('employees.edit');
        $e = Employee::findOrFail($employeeId);

        foreach (['full_name', 'phone', 'phone2', 'email', 'address', 'national_id', 'notes', 'gender', 'marital_status', 'employment_type', 'status'] as $f) {
            $this->{$f} = (string) ($e->{$f} ?? '');
        }
        $this->birth_date = $e->birth_date?->toDateString() ?? '';
        $this->hire_date = $e->hire_date?->toDateString() ?? '';
        $this->department_id = (string) ($e->department_id ?? '');
        $this->job_title_id = (string) ($e->job_title_id ?? '');
        $this->user_id = (string) ($e->user_id ?? '');
        $this->base_salary = (float) $e->base_salary > 0 ? (string) $e->base_salary : '';
        $this->pay_method = $e->pay_method;
        $this->pay_day = (string) ($e->pay_day ?? '');
        $this->currentPhoto = $e->photo_path;
    }

    protected function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:150'],
            'gender' => ['nullable', Rule::in(array_keys(Employee::GENDERS))],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'phone' => ['nullable', 'string', 'max:30'],
            'phone2' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'national_id' => ['nullable', 'string', 'max:50'],
            'marital_status' => ['nullable', Rule::in(array_keys(Employee::MARITAL))],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'job_title_id' => ['nullable', 'integer', 'exists:job_titles,id'],
            'hire_date' => ['nullable', 'date'],
            'employment_type' => ['required', Rule::in(array_keys(Employee::TYPES))],
            'status' => ['required', Rule::in(['active', 'on_leave', 'terminated'])],
            'notes' => ['nullable', 'string', 'max:2000'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'base_salary' => ['nullable', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'pay_method' => ['nullable', Rule::in(array_keys(SaleService::METHODS))],
            'pay_day' => ['nullable', 'integer', 'between:1,31'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'full_name' => 'الاسم الكامل', 'birth_date' => 'تاريخ الميلاد', 'hire_date' => 'تاريخ التعيين',
            'base_salary' => 'الراتب الأساسي', 'pay_day' => 'يوم الاستحقاق', 'photo' => 'الصورة',
            'phone' => 'رقم الهاتف', 'email' => 'البريد الإلكتروني',
        ];
    }

    public function save(EmployeeService $service)
    {
        $this->ensureCan($this->employeeId ? 'employees.edit' : 'employees.create');
        $data = $this->validate();
        unset($data['photo']);

        if ($this->photo) {
            $data['photo_path'] = $this->photo->store('employees', 'public');
        }

        if (! auth()->user()->can('payroll.edit')) {
            unset($data['base_salary'], $data['pay_method'], $data['pay_day']);
        }

        try {
            if ($this->employeeId) {
                $employee = $service->update(auth()->user(), Employee::findOrFail($this->employeeId), $data);
                $message = 'تم تحديث بيانات الموظف';
            } else {
                $employee = $service->create(auth()->user(), $data);
                $message = 'تمت إضافة الموظف '.$employee->employee_number;
            }
        } catch (BusinessRuleException $e) {
            $this->addError('form', $e->getMessage());

            return;
        }

        session()->flash('success', $message);

        return $this->redirectRoute('employees.show', ['employeeId' => $employee->id]);
    }

    public function render()
    {
        $title = $this->employeeId ? 'تعديل موظف' : 'إضافة موظف';

        return view('livewire.employees.form', [
            'title' => $title,
            'departments' => Department::orderBy('name')->get(),
            'titles' => JobTitle::orderBy('name')->get(),
            'users' => User::orderBy('name')->get(['id', 'name', 'username'])->filter(function ($u) {
                $linked = Employee::withTrashed()->where('user_id', $u->id)->when($this->employeeId, fn ($q) => $q->where('id', '!=', $this->employeeId))->exists();

                return ! $linked;
            }),
            'genders' => Employee::GENDERS,
            'marital' => Employee::MARITAL,
            'types' => Employee::TYPES,
            'statuses' => Employee::STATUSES,
            'methods' => SaleService::METHODS,
            'canEditSalary' => auth()->user()->can('payroll.edit'),
            'photoUrl' => $this->currentPhoto ? '/storage/'.ltrim($this->currentPhoto, '/') : null,
        ])->title($title);
    }
}

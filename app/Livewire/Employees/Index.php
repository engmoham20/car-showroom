<?php

namespace App\Livewire\Employees;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Department;
use App\Models\Employee;
use App\Services\EmployeeService;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('الموظفون')]
class Index extends Component
{
    use AuthorizesPermissions;
    use WithPagination;

    public string $search = '';

    public string $departmentId = '';

    public string $status = '';

    public function mount(): void
    {
        $this->ensureCan('employees.view');
    }

    public function updated(string $property): void
    {
        $this->resetPage();
    }

    public function archive(int $id, EmployeeService $service): void
    {
        $this->ensureCan('employees.delete');

        try {
            $service->archive(auth()->user(), Employee::findOrFail($id));
            $this->dispatch('notify', type: 'success', message: 'تمت أرشفة الموظف');
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function render()
    {
        $term = trim($this->search);

        $employees = Employee::query()
            ->with(['department', 'jobTitle', 'user'])
            ->when($term !== '', function ($q) use ($term) {
                $q->where(function ($q) use ($term) {
                    $q->where('full_name', 'like', "%{$term}%")
                        ->orWhere('employee_number', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%");
                });
            })
            ->when($this->departmentId !== '', fn ($q) => $q->where('department_id', (int) $this->departmentId))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->orderByDesc('id')
            ->paginate(12);

        return view('livewire.employees.index', [
            'employees' => $employees,
            'departments' => Department::orderBy('name')->get(),
            'statuses' => Employee::STATUSES,
            'showSalary' => auth()->user()->can('payroll.view'),
        ]);
    }
}

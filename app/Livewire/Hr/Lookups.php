<?php

namespace App\Livewire\Hr;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Department;
use App\Models\JobTitle;
use App\Services\EmployeeService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('الأقسام والمسميات الوظيفية')]
class Lookups extends Component
{
    use AuthorizesPermissions;

    public string $deptName = '';

    public ?int $editingDeptId = null;

    public string $titleName = '';

    public ?int $editingTitleId = null;

    public function mount(): void
    {
        $this->ensureCan('employees.view');
    }

    public function editDept(int $id): void
    {
        $this->ensureCan('employees.manage');
        $d = Department::findOrFail($id);
        $this->editingDeptId = $d->id;
        $this->deptName = $d->name;
    }

    public function saveDept(EmployeeService $service): void
    {
        $this->ensureCan('employees.manage');
        $this->deptName = trim($this->deptName);
        $this->validate(['deptName' => ['required', 'string', 'max:100', Rule::unique('departments', 'name')->ignore($this->editingDeptId)]], [], ['deptName' => 'اسم القسم']);

        $service->saveDepartment($this->editingDeptId ? Department::findOrFail($this->editingDeptId) : null, $this->deptName);
        $this->reset(['deptName', 'editingDeptId']);
        $this->dispatch('notify', type: 'success', message: 'تم حفظ القسم');
    }

    public function deleteDept(int $id, EmployeeService $service): void
    {
        $this->ensureCan('employees.manage');

        try {
            $service->deleteDepartment(Department::findOrFail($id));
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function editTitle(int $id): void
    {
        $this->ensureCan('employees.manage');
        $t = JobTitle::findOrFail($id);
        $this->editingTitleId = $t->id;
        $this->titleName = $t->name;
    }

    public function saveTitle(EmployeeService $service): void
    {
        $this->ensureCan('employees.manage');
        $this->titleName = trim($this->titleName);
        $this->validate(['titleName' => ['required', 'string', 'max:100', Rule::unique('job_titles', 'name')->ignore($this->editingTitleId)]], [], ['titleName' => 'المسمى الوظيفي']);

        $service->saveJobTitle($this->editingTitleId ? JobTitle::findOrFail($this->editingTitleId) : null, $this->titleName);
        $this->reset(['titleName', 'editingTitleId']);
        $this->dispatch('notify', type: 'success', message: 'تم حفظ المسمى');
    }

    public function deleteTitle(int $id, EmployeeService $service): void
    {
        $this->ensureCan('employees.manage');

        try {
            $service->deleteJobTitle(JobTitle::findOrFail($id));
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.hr.lookups', [
            'departments' => Department::withCount('employees')->orderBy('name')->get(),
            'titles' => JobTitle::withCount('employees')->orderBy('name')->get(),
        ]);
    }
}

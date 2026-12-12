<?php

namespace App\Livewire\Employees;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\EmployeeAllowance;
use App\Models\EmployeeDocument;
use App\Services\ActivityLogger;
use App\Services\EmployeeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('ملف الموظف')]
class Show extends Component
{
    use AuthorizesPermissions;
    use WithFileUploads;

    public int $employeeId;

    public string $tab = 'personal';

    public string $allowanceName = '';

    public string $allowanceAmount = '';

    public string $docTitle = '';

    public $newDoc = null;

    public bool $showTerminate = false;

    public string $terminationDate = '';

    public string $terminationReason = '';

    public function mount(int $employeeId): void
    {
        $this->ensureCan('employees.view');
        $this->employeeId = Employee::withTrashed()->findOrFail($employeeId)->id;
        $this->terminationDate = now()->toDateString();
    }

    private function employee(): Employee
    {
        return Employee::withTrashed()->findOrFail($this->employeeId);
    }

    public function setTab(string $tab): void
    {
        $financial = ['salary', 'deductions', 'advances', 'bonuses', 'payrolls'];
        if (in_array($tab, $financial, true)) {
            $this->ensureCan('payroll.view');
        }
        $this->tab = $tab;
    }

    public function addAllowance(EmployeeService $service): void
    {
        $this->ensureCan('payroll.edit');
        $this->validate([
            'allowanceName' => ['required', 'string', 'max:100'],
            'allowanceAmount' => ['required', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
        ], ['allowanceAmount.regex' => 'المبلغ غير صالح.'], ['allowanceName' => 'اسم البدل', 'allowanceAmount' => 'المبلغ']);

        try {
            $service->addAllowance(auth()->user(), $this->employee(), $this->allowanceName, $this->allowanceAmount);
        } catch (BusinessRuleException $e) {
            $this->addError('allowanceName', $e->getMessage());

            return;
        }

        $this->reset(['allowanceName', 'allowanceAmount']);
    }

    public function toggleAllowance(int $id, EmployeeService $service): void
    {
        $this->ensureCan('payroll.edit');
        $service->toggleAllowance(auth()->user(), EmployeeAllowance::where('employee_id', $this->employeeId)->findOrFail($id));
    }

    public function removeAllowance(int $id, EmployeeService $service): void
    {
        $this->ensureCan('payroll.edit');
        $service->removeAllowance(auth()->user(), EmployeeAllowance::where('employee_id', $this->employeeId)->findOrFail($id));
    }

    public function terminate(EmployeeService $service): void
    {
        $this->ensureCan('employees.edit');
        $this->validate(['terminationDate' => ['required', 'date'], 'terminationReason' => ['nullable', 'string', 'max:300']], [], ['terminationDate' => 'تاريخ إنهاء الخدمة']);

        try {
            $service->terminate(auth()->user(), $this->employee(), $this->terminationDate, $this->terminationReason);
        } catch (BusinessRuleException $e) {
            $this->addError('terminationDate', $e->getMessage());

            return;
        }

        $this->showTerminate = false;
        $this->dispatch('notify', type: 'success', message: 'تم إنهاء خدمة الموظف');
    }

    public function uploadDocument(): void
    {
        $this->ensureCan('employees.edit');
        $employee = $this->employee();

        $this->validate([
            'docTitle' => ['required', 'string', 'max:100'],
            'newDoc' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:8192'],
        ], ['newDoc.mimes' => 'الصيغ المسموحة: PDF, JPG, PNG, DOC, DOCX.', 'newDoc.max' => 'حجم الملف يجب ألا يتجاوز 8 ميغابايت.'], ['docTitle' => 'عنوان المستند']);

        $file = $this->newDoc;

        DB::transaction(function () use ($employee, $file) {
            $path = $file->store('employee-documents/'.$employee->id, 'local');
            EmployeeDocument::create([
                'employee_id' => $employee->id, 'title' => trim($this->docTitle), 'path' => $path,
                'original_name' => $file->getClientOriginalName(), 'mime' => $file->getMimeType(),
                'size' => $file->getSize(), 'uploaded_by' => auth()->id(),
            ]);
            ActivityLogger::log('upload_document', 'employees', $employee, 'إرفاق مستند «'.trim($this->docTitle).'» للموظف '.$employee->employee_number);
        });

        $this->reset(['docTitle', 'newDoc']);
        $this->dispatch('notify', type: 'success', message: 'تم رفع المستند');
    }

    public function deleteDocument(int $id): void
    {
        $this->ensureCan('employees.edit');
        $employee = $this->employee();
        $doc = $employee->documents()->findOrFail($id);

        DB::transaction(function () use ($employee, $doc) {
            Storage::disk('local')->delete($doc->path);
            $title = $doc->title;
            $doc->delete();
            ActivityLogger::log('delete_document', 'employees', $employee, "حذف المستند «{$title}» من الموظف {$employee->employee_number}");
        });
    }

    public function render()
    {
        $employee = $this->employee()->load(['department', 'jobTitle', 'user', 'allowances', 'documents.uploader']);
        $canPayroll = auth()->user()->can('payroll.view');

        $data = ['employee' => $employee, 'canPayroll' => $canPayroll, 'logs' => collect(), 'operations' => collect()];

        if ($this->tab === 'log') {
            $data['logs'] = ActivityLog::with('user')
                ->where('subject_type', $employee->getMorphClass())->where('subject_id', $employee->id)
                ->orderByDesc('id')->limit(30)->get();
        }
        if ($this->tab === 'operations' && $employee->user_id) {
            $data['operations'] = ActivityLog::where('user_id', $employee->user_id)->orderByDesc('id')->limit(30)->get();
        }
        if ($canPayroll) {
            $data['deductions'] = $employee->deductions()->limit(30)->get();
            $data['advances'] = $employee->advances()->limit(30)->get();
            $data['bonuses'] = $employee->bonuses()->limit(30)->get();
            $data['payrollItems'] = $employee->payrollItems()->with('payroll')->limit(24)->get();
        }

        return view('livewire.employees.show', $data + [
            'statuses' => Employee::STATUSES, 'types' => Employee::TYPES, 'genders' => Employee::GENDERS, 'marital' => Employee::MARITAL,
        ]);
    }
}

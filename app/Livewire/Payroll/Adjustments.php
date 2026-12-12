<?php

namespace App\Livewire\Payroll;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeBonus;
use App\Models\EmployeeDeduction;
use App\Services\AdjustmentService;
use App\Services\MoneyMovement;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('الخصومات والمكافآت والسلف')]
class Adjustments extends Component
{
    use AuthorizesPermissions;

    public string $tab = 'deductions';

    public string $employeeId = '';

    public string $filterEmployee = '';

    public bool $showForm = false;

    public string $amount = '';

    public string $type = 'absence';

    public string $reason = '';

    public string $date = '';

    public string $method = 'cash';

    public string $installment = '';

    public string $notes = '';

    public string $cancelReason = '';

    public ?int $cancelAdvanceId = null;

    public function mount(): void
    {
        $this->ensureCan('payroll.view');
        $this->date = now()->toDateString();
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['deductions', 'bonuses', 'advances'], true) ? $tab : 'deductions';
        $this->showForm = false;
        $this->resetValidation();
    }

    public function openForm(): void
    {
        $this->ensureCan($this->tab === 'advances' ? 'payroll.approve' : 'payroll.create');
        $this->reset(['amount', 'reason', 'installment', 'notes']);
        $this->resetValidation();
        $this->showForm = true;
    }

    public function save(AdjustmentService $service): void
    {
        $this->ensureCan($this->tab === 'advances' ? 'payroll.approve' : 'payroll.create');

        $this->validate([
            'employeeId' => ['required', 'integer', 'exists:employees,id'],
            'amount' => ['required', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'date' => ['required', 'date'],
            'reason' => $this->tab === 'advances' ? ['nullable', 'string', 'max:300'] : ['required', 'string', 'max:300'],
            'type' => ['nullable', Rule::in(array_keys(EmployeeDeduction::TYPES))],
            'method' => ['nullable', Rule::in(array_keys(MoneyMovement::METHODS))],
            'installment' => ['nullable', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
        ], ['amount.regex' => 'المبلغ غير صالح.', 'installment.regex' => 'القسط غير صالح.'], ['employeeId' => 'الموظف', 'amount' => 'المبلغ', 'reason' => 'السبب']);

        try {
            $employee = Employee::findOrFail((int) $this->employeeId);
            $user = auth()->user();

            match ($this->tab) {
                'deductions' => $service->addDeduction($user, $employee, ['amount' => $this->amount, 'type' => $this->type, 'reason' => $this->reason, 'date' => $this->date]),
                'bonuses' => $service->addBonus($user, $employee, ['amount' => $this->amount, 'reason' => $this->reason, 'date' => $this->date]),
                default => $service->issueAdvance($user, $employee, ['amount' => $this->amount, 'method' => $this->method, 'installment' => $this->installment, 'date' => $this->date, 'notes' => $this->notes]),
            };
        } catch (BusinessRuleException $e) {
            $this->addError('amount', $e->getMessage());

            return;
        }

        $this->showForm = false;
        $this->dispatch('notify', type: 'success', message: 'تم الحفظ');
    }

    public function cancelDeduction(int $id, AdjustmentService $service): void
    {
        $this->ensureCan('payroll.edit');
        $this->attempt(fn () => $service->cancelDeduction(auth()->user(), EmployeeDeduction::findOrFail($id)), 'تم إلغاء الخصم');
    }

    public function cancelBonus(int $id, AdjustmentService $service): void
    {
        $this->ensureCan('payroll.edit');
        $this->attempt(fn () => $service->cancelBonus(auth()->user(), EmployeeBonus::findOrFail($id)), 'تم إلغاء المكافأة');
    }

    public function startCancelAdvance(int $id): void
    {
        $this->ensureCan('payroll.approve');
        $this->cancelAdvanceId = $id;
        $this->cancelReason = '';
    }

    public function confirmCancelAdvance(AdjustmentService $service): void
    {
        $this->ensureCan('payroll.approve');
        $this->validate(['cancelReason' => ['required', 'string', 'max:300']], [], ['cancelReason' => 'سبب الإلغاء']);

        $this->attempt(function () use ($service) {
            $service->cancelAdvance(auth()->user(), EmployeeAdvance::findOrFail($this->cancelAdvanceId), $this->cancelReason);
            $this->cancelAdvanceId = null;
        }, 'تم إلغاء السلفة');
    }

    private function attempt(callable $action, string $success): void
    {
        try {
            $action();
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());

            return;
        }

        $this->dispatch('notify', type: 'success', message: $success);
    }

    public function render()
    {
        $filter = $this->filterEmployee !== '' ? (int) $this->filterEmployee : null;

        $rows = match ($this->tab) {
            'bonuses' => EmployeeBonus::with('employee')->when($filter, fn ($q) => $q->where('employee_id', $filter))->orderByDesc('id')->limit(100)->get(),
            'advances' => EmployeeAdvance::with('employee')->when($filter, fn ($q) => $q->where('employee_id', $filter))->orderByDesc('id')->limit(100)->get(),
            default => EmployeeDeduction::with('employee')->when($filter, fn ($q) => $q->where('employee_id', $filter))->orderByDesc('id')->limit(100)->get(),
        };

        return view('livewire.payroll.adjustments', [
            'rows' => $rows,
            'employees' => Employee::whereIn('status', ['active', 'on_leave'])->orderBy('full_name')->get(['id', 'full_name', 'employee_number']),
            'allEmployees' => Employee::withTrashed()->orderBy('full_name')->get(['id', 'full_name']),
            'deductionTypes' => EmployeeDeduction::TYPES,
            'methods' => MoneyMovement::METHODS,
        ]);
    }
}

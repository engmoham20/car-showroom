<?php

namespace App\Livewire\Payroll;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Services\MoneyMovement;
use App\Services\PayrollService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('مسير الرواتب')]
class Show extends Component
{
    use AuthorizesPermissions;

    public int $payrollId;

    public ?int $payItemId = null;

    public string $amount = '';

    public string $method = 'cash';

    public string $date = '';

    public string $notes = '';

    public ?int $openItemId = null;

    public function mount(int $payrollId): void
    {
        $this->ensureCan('payroll.view');
        $this->payrollId = Payroll::findOrFail($payrollId)->id;
        $this->date = now()->toDateString();
    }

    private function payroll(): Payroll
    {
        return Payroll::findOrFail($this->payrollId);
    }

    private function guard(callable $action, string $success): void
    {
        try {
            $action();
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());

            return;
        }

        $this->dispatch('notify', type: 'success', message: $success);
    }

    public function regenerate(PayrollService $service): void
    {
        $this->ensureCan('payroll.create');
        $this->guard(fn () => $service->generate(auth()->user(), $this->payroll()->period), 'تم تحديث المسودة');
    }

    public function approve(PayrollService $service): void
    {
        $this->ensureCan('payroll.approve');
        $this->guard(fn () => $service->approve(auth()->user(), $this->payroll()), 'تم اعتماد المسير وتسجيل الاستحقاق');
    }

    public function reopen(PayrollService $service): void
    {
        $this->ensureCan('payroll.approve');
        $this->guard(fn () => $service->reopen(auth()->user(), $this->payroll()), 'أُعيد المسير إلى مسودة');
    }

    public function toggleItem(int $id): void
    {
        $this->openItemId = $this->openItemId === $id ? null : $id;
    }

    public function startPay(int $itemId): void
    {
        $this->ensureCan('payroll.approve');
        $item = PayrollItem::where('payroll_id', $this->payrollId)->findOrFail($itemId);
        $this->payItemId = $item->id;
        $this->amount = number_format($item->remainingMinor() / 100, 2, '.', '');
        $this->resetValidation();
    }

    public function cancelPay(): void
    {
        $this->payItemId = null;
        $this->resetValidation();
    }

    public function pay(PayrollService $service): void
    {
        $this->ensureCan('payroll.approve');
        $this->validate([
            'amount' => ['required', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'method' => ['required', Rule::in(array_keys(MoneyMovement::METHODS))],
            'date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:300'],
        ], ['amount.regex' => 'المبلغ غير صالح.'], ['amount' => 'المبلغ']);

        try {
            $item = PayrollItem::where('payroll_id', $this->payrollId)->findOrFail($this->payItemId);
            $service->pay(auth()->user(), $item, ['amount' => $this->amount, 'method' => $this->method, 'date' => $this->date, 'notes' => $this->notes]);
        } catch (BusinessRuleException $e) {
            $this->addError('amount', $e->getMessage());

            return;
        }

        $this->payItemId = null;
        $this->reset(['amount', 'notes']);
        $this->dispatch('notify', type: 'success', message: 'تم صرف الدفعة');
    }

    public function render()
    {
        $payroll = $this->payroll();

        return view('livewire.payroll.show', [
            'payroll' => $payroll,
            'items' => $payroll->items()->with(['employee.department', 'payments.payer'])->get()->sortBy(fn ($i) => $i->employee->full_name)->values(),
            'methods' => MoneyMovement::METHODS,
        ]);
    }
}

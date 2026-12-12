<?php

namespace App\Livewire\Expenses;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Livewire\Concerns\HandlesAttachments;
use App\Models\Expense;
use App\Services\ExpenseService;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('تفاصيل المصروف')]
class Show extends Component
{
    use AuthorizesPermissions;
    use HandlesAttachments;

    public int $expenseId;

    public bool $showVoid = false;

    public string $reason = '';

    public function mount(int $expenseId): void
    {
        $this->ensureCan('expenses.view');
        $this->expenseId = Expense::visibleTo(auth()->user())->findOrFail($expenseId)->id;
    }

    private function expense(): Expense
    {
        return Expense::visibleTo(auth()->user())->findOrFail($this->expenseId);
    }

    protected function attachable(): Model
    {
        return $this->expense();
    }

    protected function attachPermission(): string
    {
        return 'expenses.create';
    }

    public function voidExpense(ExpenseService $service): void
    {
        $this->ensureCan('expenses.delete');
        $this->validate(['reason' => ['required', 'string', 'max:300']], [], ['reason' => 'سبب الإلغاء']);

        try {
            $service->void(auth()->user(), $this->expense(), $this->reason);
        } catch (BusinessRuleException $e) {
            $this->addError('reason', $e->getMessage());

            return;
        }

        $this->showVoid = false;
        $this->dispatch('notify', type: 'success', message: 'تم إلغاء المصروف وعكس قيده');
    }

    public function render()
    {
        return view('livewire.expenses.show', [
            'expense' => $this->expense()->load(['category.account', 'car', 'employee', 'creator', 'deduction', 'attachments.uploader']),
        ]);
    }
}

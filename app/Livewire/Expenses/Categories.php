<?php

namespace App\Livewire\Expenses;

use App\Enums\AccountType;
use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Services\ExpenseService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('تصنيفات المصروفات')]
class Categories extends Component
{
    use AuthorizesPermissions;

    public ?int $editingId = null;

    public string $name = '';

    public string $account_id = '';

    public bool $is_active = true;

    public function mount(): void
    {
        $this->ensureCan('expenses.view');
    }

    public function edit(int $id): void
    {
        $this->ensureCan('expenses.edit');
        $c = ExpenseCategory::findOrFail($id);
        $this->editingId = $c->id;
        $this->name = $c->name;
        $this->account_id = (string) $c->account_id;
        $this->is_active = $c->is_active;
    }

    public function cancel(): void
    {
        $this->reset(['editingId', 'name', 'account_id']);
        $this->is_active = true;
        $this->resetValidation();
    }

    public function save(ExpenseService $service): void
    {
        $this->ensureCan('expenses.edit');
        $this->name = trim($this->name);
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('expense_categories', 'name')->ignore($this->editingId)],
            'account_id' => ['required', 'integer', 'exists:financial_accounts,id'],
            'is_active' => ['boolean'],
        ], [], ['name' => 'اسم التصنيف', 'account_id' => 'حساب المصروف']);

        try {
            $service->saveCategory(auth()->user(), $this->editingId ? ExpenseCategory::findOrFail($this->editingId) : null, $data['name'], (int) $data['account_id'], $data['is_active']);
        } catch (BusinessRuleException $e) {
            $this->addError('account_id', $e->getMessage());

            return;
        }

        $this->cancel();
        $this->dispatch('notify', type: 'success', message: 'تم حفظ التصنيف');
    }

    public function delete(int $id, ExpenseService $service): void
    {
        $this->ensureCan('expenses.edit');

        try {
            $service->deleteCategory(auth()->user(), ExpenseCategory::findOrFail($id));
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.expenses.categories', [
            'categories' => ExpenseCategory::with('account')->withCount('expenses')->orderBy('name')->get(),
            'accounts' => FinancialAccount::where('type', AccountType::Expense->value)->where('is_postable', true)->where('is_active', true)->orderBy('code')->get(),
        ]);
    }
}

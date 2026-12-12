<?php

namespace App\Livewire\Accounting\Accounts;

use App\Enums\AccountType;
use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\FinancialAccount;
use App\Services\AccountService;
use App\Services\LedgerService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('دليل الحسابات')]
class Index extends Component
{
    use AuthorizesPermissions;

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $code = '';

    public string $name = '';

    public string $type = 'expense';

    public ?string $parent_id = null;

    public bool $is_postable = true;

    public bool $is_active = true;

    public function mount(): void
    {
        $this->ensureCan('accounting.view');
    }

    public function create(): void
    {
        $this->ensureCan('accounting.create');
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->ensureCan('accounting.create');
        $account = FinancialAccount::findOrFail($id);

        $this->resetValidation();
        $this->editingId = $account->id;
        $this->code = $account->code;
        $this->name = $account->name;
        $this->type = $account->type->value;
        $this->parent_id = $account->parent_id ? (string) $account->parent_id : null;
        $this->is_postable = $account->is_postable;
        $this->is_active = $account->is_active;
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(AccountService $service): void
    {
        $this->ensureCan('accounting.create');

        $data = $this->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[0-9A-Za-z.-]+$/', Rule::unique('financial_accounts', 'code')->ignore($this->editingId)],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(array_column(AccountType::cases(), 'value'))],
            'parent_id' => ['nullable', 'integer', 'exists:financial_accounts,id'],
            'is_postable' => ['boolean'],
            'is_active' => ['boolean'],
        ], [], ['code' => 'كود الحساب', 'name' => 'اسم الحساب', 'type' => 'النوع']);

        $data['parent_id'] = $data['parent_id'] === null || $data['parent_id'] === '' ? null : (int) $data['parent_id'];

        try {
            $account = $this->editingId ? FinancialAccount::findOrFail($this->editingId) : null;
            $service->save(auth()->user(), $account, $data);
        } catch (BusinessRuleException $e) {
            $this->addError('code', $e->getMessage());

            return;
        }

        $this->dispatch('notify', type: 'success', message: $this->editingId ? 'تم تحديث الحساب' : 'تم إنشاء الحساب');
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->reset(['showForm', 'editingId', 'code', 'name', 'parent_id']);
        $this->type = 'expense';
        $this->is_postable = true;
        $this->is_active = true;
    }

    public function render()
    {
        $totals = app(LedgerService::class)->totals();
        $accounts = FinancialAccount::with('parent')->orderBy('code')->get();

        $balances = [];
        foreach ($accounts as $account) {
            $t = $totals[$account->id] ?? ['debit' => 0, 'credit' => 0];
            $net = $account->type->isDebitNormal() ? $t['debit'] - $t['credit'] : $t['credit'] - $t['debit'];
            $balances[$account->id] = $net / 100;
        }

        return view('livewire.accounting.accounts.index', [
            'accounts' => $accounts,
            'balances' => $balances,
            'parents' => $accounts->where('is_postable', false)->values(),
            'types' => AccountType::cases(),
        ]);
    }
}

<?php

namespace App\Livewire\Purchases;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Livewire\Concerns\HandlesAttachments;
use App\Models\Purchase;
use App\Services\MoneyMovement;
use App\Services\PurchaseService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('تفاصيل فاتورة الشراء')]
class Show extends Component
{
    use AuthorizesPermissions;
    use HandlesAttachments;

    public int $purchaseId;

    public string $amount = '';
    public string $method = 'cash';
    public string $date = '';
    public string $notes = '';

    public bool $showCancel = false;
    public string $reason = '';

    public function mount(int $purchaseId): void
    {
        $this->ensureCan('purchases.view');
        $this->purchaseId = Purchase::findOrFail($purchaseId)->id;
        $this->date = now()->toDateString();
    }

    private function purchase(): Purchase
    {
        return Purchase::findOrFail($this->purchaseId);
    }

    protected function attachable(): Model
    {
        return $this->purchase();
    }

    protected function attachPermission(): string
    {
        return 'purchases.edit';
    }

    public function pay(PurchaseService $service): void
    {
        $this->ensureCan('purchases.approve');
        $this->validate([
            'amount' => ['required', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'method' => ['required', Rule::in(array_keys(MoneyMovement::METHODS))],
            'date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:300'],
        ], ['amount.regex' => 'المبلغ غير صالح.'], ['amount' => 'المبلغ']);

        try {
            $service->pay(auth()->user(), $this->purchase(), ['amount' => $this->amount, 'method' => $this->method, 'date' => $this->date, 'notes' => $this->notes]);
        } catch (BusinessRuleException $e) {
            $this->addError('amount', $e->getMessage());

            return;
        }

        $this->reset(['amount', 'notes']);
        $this->dispatch('notify', type: 'success', message: 'تم تسجيل الدفعة');
    }

    public function cancelPurchase(PurchaseService $service): void
    {
        $this->ensureCan('purchases.delete');
        $this->validate(['reason' => ['required', 'string', 'max:300']], [], ['reason' => 'سبب الإلغاء']);

        try {
            $service->cancel(auth()->user(), $this->purchase(), $this->reason);
        } catch (BusinessRuleException $e) {
            $this->addError('reason', $e->getMessage());

            return;
        }

        $this->showCancel = false;
        $this->dispatch('notify', type: 'success', message: 'تم إلغاء الفاتورة وعكس قيدها');
    }

    public function render()
    {
        return view('livewire.purchases.show', [
            'purchase' => $this->purchase()->load(['supplier', 'category', 'car', 'creator', 'items', 'payments.user', 'attachments.uploader']),
            'methods' => MoneyMovement::METHODS,
        ]);
    }
}

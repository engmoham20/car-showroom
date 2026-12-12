<?php

namespace App\Livewire\Sales;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Sale;
use App\Services\SaleService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('تفاصيل البيع')]
class Show extends Component
{
    use AuthorizesPermissions;

    public int $saleId;

    public string $payAmount = '';

    public string $payMethod = 'cash';

    public string $payDate = '';

    public string $payNotes = '';

    public bool $showCancel = false;

    public string $cancelReason = '';

    public bool $editBuyer = false;

    public string $buyer_name = '';

    public string $buyer_phone = '';

    public string $buyer_id_number = '';

    public string $buyer_address = '';

    public string $notes = '';

    public function mount(int $saleId): void
    {
        $this->ensureCan('sales.view');
        $sale = Sale::visibleTo(auth()->user())->findOrFail($saleId);
        $this->saleId = $sale->id;
        $this->payDate = now()->toDateString();
    }

    private function sale(): Sale
    {
        return Sale::visibleTo(auth()->user())->findOrFail($this->saleId);
    }

    public function addPayment(SaleService $service): void
    {
        $this->ensureCan('sales.create');

        $data = $this->validate([
            'payAmount' => ['required', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'payMethod' => ['required', Rule::in(array_keys(SaleService::METHODS))],
            'payDate' => ['required', 'date'],
            'payNotes' => ['nullable', 'string', 'max:300'],
        ], ['payAmount.regex' => 'المبلغ غير صالح.'], ['payAmount' => 'المبلغ', 'payMethod' => 'طريقة الدفع', 'payDate' => 'التاريخ']);

        try {
            $service->addPayment(auth()->user(), $this->sale(), [
                'amount' => $data['payAmount'], 'method' => $data['payMethod'],
                'date' => $data['payDate'], 'notes' => $data['payNotes'] ?? null,
            ]);
        } catch (BusinessRuleException $e) {
            $this->addError('payAmount', $e->getMessage());

            return;
        }

        $this->reset(['payAmount', 'payNotes']);
        $this->dispatch('notify', type: 'success', message: 'تم تسجيل الدفعة');
    }

    public function startEdit(): void
    {
        $this->ensureCan('sales.edit');
        $sale = $this->sale();
        $this->buyer_name = $sale->buyer_name;
        $this->buyer_phone = (string) $sale->buyer_phone;
        $this->buyer_id_number = (string) $sale->buyer_id_number;
        $this->buyer_address = (string) $sale->buyer_address;
        $this->notes = (string) $sale->notes;
        $this->editBuyer = true;
    }

    public function saveBuyer(SaleService $service): void
    {
        $this->ensureCan('sales.edit');

        $this->validate([
            'buyer_name' => ['required', 'string', 'max:150'],
            'buyer_phone' => ['required', 'string', 'max:30'],
            'buyer_id_number' => ['nullable', 'string', 'max:50'],
            'buyer_address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [], ['buyer_name' => 'اسم المشتري', 'buyer_phone' => 'رقم الهاتف']);

        try {
            $service->updateBuyer(auth()->user(), $this->sale(), [
                'buyer_name' => $this->buyer_name, 'buyer_phone' => $this->buyer_phone,
                'buyer_id_number' => $this->buyer_id_number, 'buyer_address' => $this->buyer_address,
                'notes' => $this->notes,
            ]);
        } catch (BusinessRuleException $e) {
            $this->addError('buyer_name', $e->getMessage());

            return;
        }

        $this->editBuyer = false;
        $this->dispatch('notify', type: 'success', message: 'تم تحديث البيانات');
    }

    public function cancelSale(SaleService $service): void
    {
        $this->ensureCan('sales.delete');
        $this->validate(['cancelReason' => ['required', 'string', 'max:300']], [], ['cancelReason' => 'سبب الإلغاء']);

        try {
            $service->cancel(auth()->user(), $this->sale(), $this->cancelReason);
        } catch (BusinessRuleException $e) {
            $this->addError('cancelReason', $e->getMessage());

            return;
        }

        $this->showCancel = false;
        $this->cancelReason = '';
        $this->dispatch('notify', type: 'success', message: 'تم إلغاء الفاتورة وإعادة السيارة للمتاحة');
    }

    public function render()
    {
        $sale = $this->sale()->load(['car.brand', 'car.carModel', 'employee', 'creator', 'payments.receiver', 'saleEntry', 'car.images']);

        return view('livewire.sales.show', [
            'sale' => $sale,
            'methods' => SaleService::METHODS,
            'canSeeProfit' => auth()->user()->can('sales.approve'),
        ]);
    }
}

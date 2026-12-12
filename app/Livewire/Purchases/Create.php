<?php

namespace App\Livewire\Purchases;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\ExpenseCategory;
use App\Models\Supplier;
use App\Services\MoneyMovement;
use App\Services\PurchaseService;
use App\Support\Money;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('فاتورة شراء جديدة')]
class Create extends Component
{
    use AuthorizesPermissions;

    public string $supplier_id = '';
    public string $category_id = '';
    public string $purchase_date = '';
    public string $discount = '';
    public string $paid = '';
    public string $method = 'cash';
    public string $notes = '';

    /** @var array<int, array{description:string, quantity:string, unit_cost:string}> */
    public array $items = [];

    public function mount(): void
    {
        $this->ensureCan('purchases.create');
        $this->purchase_date = now()->toDateString();
        $this->items = [$this->blank()];
    }

    private function blank(): array
    {
        return ['description' => '', 'quantity' => '1', 'unit_cost' => ''];
    }

    public function addItem(): void
    {
        $this->items[] = $this->blank();
    }

    public function removeItem(int $i): void
    {
        if (count($this->items) > 1) {
            unset($this->items[$i]);
            $this->items = array_values($this->items);
        }
    }

    public function save(PurchaseService $service)
    {
        $this->ensureCan('purchases.create');

        $data = $this->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'category_id' => ['required', 'integer', 'exists:expense_categories,id'],
            'purchase_date' => ['required', 'date'],
            'discount' => ['nullable', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'paid' => ['nullable', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'method' => ['nullable', Rule::in(array_keys(MoneyMovement::METHODS))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
            'items.*.unit_cost' => ['nullable', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
        ], ['items.*.quantity.regex' => 'الكمية غير صالحة.', 'items.*.unit_cost.regex' => 'سعر الوحدة غير صالح.'], ['supplier_id' => 'المورد', 'category_id' => 'التصنيف', 'purchase_date' => 'التاريخ']);

        try {
            $purchase = $service->create(auth()->user(), array_merge($data, ['supplier_id' => (int) $data['supplier_id'], 'category_id' => (int) $data['category_id']]));
        } catch (BusinessRuleException $e) {
            $this->addError('form', $e->getMessage());

            return;
        }

        session()->flash('success', 'تم إنشاء الفاتورة '.$purchase->purchase_number);

        return $this->redirectRoute('purchases.show', ['purchaseId' => $purchase->id]);
    }

    public function render()
    {
        $subtotal = 0;
        foreach ($this->items as $row) {
            $subtotal += (int) round(((float) ($row['quantity'] ?? 0)) * Money::toMinor($row['unit_cost'] ?? 0));
        }
        $discount = min(Money::toMinor($this->discount), $subtotal);

        return view('livewire.purchases.create', [
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'categories' => ExpenseCategory::where('is_active', true)->orderBy('name')->get(),
            'methods' => MoneyMovement::METHODS,
            'subtotal' => $subtotal / 100,
            'total' => ($subtotal - $discount) / 100,
            'canPay' => auth()->user()->can('purchases.approve'),
        ]);
    }
}

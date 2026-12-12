<?php

namespace App\Livewire\Purchases;

use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Purchase;
use App\Models\Supplier;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('المشتريات')]
class Index extends Component
{
    use AuthorizesPermissions;
    use WithPagination;

    public string $search = '';
    public string $supplierId = '';
    public string $status = '';
    public string $paid = '';
    public string $from = '';
    public string $to = '';

    public function mount(): void
    {
        $this->ensureCan('purchases.view');
    }

    public function updated(string $property): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $term = trim($this->search);

        $purchases = Purchase::query()
            ->with(['supplier', 'car'])
            ->when($term !== '', fn ($q) => $q->where('purchase_number', 'like', "%{$term}%"))
            ->when($this->supplierId !== '', fn ($q) => $q->where('supplier_id', (int) $this->supplierId))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->paid === 'unpaid', fn ($q) => $q->where('paid_amount', '<=', 0))
            ->when($this->paid === 'partial', fn ($q) => $q->where('paid_amount', '>', 0)->whereColumn('paid_amount', '<', 'total_amount'))
            ->when($this->paid === 'paid', fn ($q) => $q->whereColumn('paid_amount', '>=', 'total_amount'))
            ->when($this->from !== '', fn ($q) => $q->whereDate('purchase_date', '>=', $this->from))
            ->when($this->to !== '', fn ($q) => $q->whereDate('purchase_date', '<=', $this->to))
            ->orderByDesc('id')->paginate(12);

        return view('livewire.purchases.index', [
            'purchases' => $purchases,
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
        ]);
    }
}

<?php

namespace App\Livewire\Suppliers;

use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('كشف حساب المورد')]
class Show extends Component
{
    use AuthorizesPermissions;

    public int $supplierId;

    public function mount(int $supplierId): void
    {
        $this->ensureCan('suppliers.view');
        $this->supplierId = Supplier::findOrFail($supplierId)->id;
    }

    public function render()
    {
        $supplier = Supplier::findOrFail($this->supplierId);

        return view('livewire.suppliers.show', [
            'supplier' => $supplier,
            'balance' => $supplier->balanceMinor() / 100,
            'purchases' => $supplier->purchases()->limit(50)->get(),
            'maintenance' => $supplier->maintenanceRecords()->with('car')->limit(50)->get(),
            'payments' => SupplierPayment::where('supplier_id', $supplier->id)->orderByDesc('id')->limit(50)->get(),
        ]);
    }
}

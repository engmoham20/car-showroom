<?php

namespace App\Livewire\Suppliers;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Supplier;
use App\Services\SupplierService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('الموردون')]
class Index extends Component
{
    use AuthorizesPermissions;

    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';
    public string $phone = '';
    public string $email = '';
    public string $address = '';
    public string $notes = '';
    public bool $is_active = true;

    public function mount(): void
    {
        $this->ensureCan('suppliers.view');
    }

    public function create(): void
    {
        $this->ensureCan('suppliers.create');
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->ensureCan('suppliers.edit');
        $s = Supplier::findOrFail($id);
        $this->resetValidation();
        $this->editingId = $s->id;
        $this->name = $s->name;
        $this->phone = (string) $s->phone;
        $this->email = (string) $s->email;
        $this->address = (string) $s->address;
        $this->notes = (string) $s->notes;
        $this->is_active = $s->is_active;
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->reset(['showForm', 'editingId', 'name', 'phone', 'email', 'address', 'notes']);
        $this->is_active = true;
    }

    public function save(SupplierService $service): void
    {
        $this->ensureCan($this->editingId ? 'suppliers.edit' : 'suppliers.create');
        $this->name = trim($this->name);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('suppliers', 'name')->ignore($this->editingId)],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ], [], ['name' => 'اسم المورد', 'phone' => 'رقم الهاتف', 'email' => 'البريد الإلكتروني']);

        try {
            $service->save(auth()->user(), $this->editingId ? Supplier::findOrFail($this->editingId) : null, $data);
        } catch (BusinessRuleException $e) {
            $this->addError('name', $e->getMessage());

            return;
        }

        $this->resetForm();
        $this->dispatch('notify', type: 'success', message: 'تم حفظ المورد');
    }

    public function delete(int $id, SupplierService $service): void
    {
        $this->ensureCan('suppliers.delete');

        try {
            $service->delete(auth()->user(), Supplier::findOrFail($id));
            $this->dispatch('notify', type: 'success', message: 'تم حذف المورد');
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function render()
    {
        $term = trim($this->search);

        $suppliers = Supplier::query()
            ->when($term !== '', fn ($q) => $q->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%");
            }))
            ->orderBy('name')->get();

        return view('livewire.suppliers.index', [
            'suppliers' => $suppliers,
            'balances' => $suppliers->mapWithKeys(fn ($s) => [$s->id => $s->balanceMinor() / 100]),
        ]);
    }
}

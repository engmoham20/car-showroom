<?php

namespace App\Livewire\Maintenance;

use App\Enums\CarStatus;
use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Car;
use App\Models\MaintenanceRecord;
use App\Models\Supplier;
use App\Services\MaintenanceService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('الصيانة')]
class Index extends Component
{
    use AuthorizesPermissions;
    use WithPagination;

    public string $search = '';
    public string $status = '';
    public string $supplierFilter = '';

    public bool $showForm = false;
    public string $car_id = '';
    public string $type = 'repair';
    public string $description = '';
    public string $supplier_id = '';
    public string $workshop_name = '';
    public string $maintenance_date = '';
    public bool $capitalize = false;
    public string $notes = '';

    public function mount(?int $carId = null): void
    {
        $this->ensureCan('maintenance.view');
        $this->maintenance_date = now()->toDateString();

        if ($carId && auth()->user()->can('maintenance.create')) {
            $this->car_id = (string) $carId;
            $this->showForm = true;
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'supplierFilter'], true)) {
            $this->resetPage();
        }
    }

    public function openForm(): void
    {
        $this->ensureCan('maintenance.create');
        $this->resetValidation();
        $this->reset(['car_id', 'description', 'supplier_id', 'workshop_name', 'notes', 'capitalize']);
        $this->type = 'repair';
        $this->maintenance_date = now()->toDateString();
        $this->showForm = true;
    }

    public function save(MaintenanceService $service)
    {
        $this->ensureCan('maintenance.create');

        $data = $this->validate([
            'car_id' => ['required', 'integer', 'exists:cars,id'],
            'type' => ['required', Rule::in(array_keys(MaintenanceRecord::TYPES))],
            'description' => ['required', 'string', 'max:2000'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'workshop_name' => ['nullable', 'string', 'max:150'],
            'maintenance_date' => ['required', 'date'],
            'capitalize' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [], ['car_id' => 'السيارة', 'description' => 'وصف المشكلة', 'maintenance_date' => 'التاريخ']);

        try {
            $record = $service->create(auth()->user(), $data);
        } catch (BusinessRuleException $e) {
            $this->addError('car_id', $e->getMessage());

            return;
        }

        session()->flash('success', 'تم فتح سجل الصيانة '.$record->record_number);

        return $this->redirectRoute('maintenance.show', ['recordId' => $record->id]);
    }

    public function render()
    {
        $term = trim($this->search);

        $records = MaintenanceRecord::query()
            ->with(['car.brand', 'car.carModel', 'supplier'])
            ->when($term !== '', function ($q) use ($term) {
                $q->where(function ($q) use ($term) {
                    $q->where('record_number', 'like', "%{$term}%")
                        ->orWhere('description', 'like', "%{$term}%")
                        ->orWhereHas('car', fn ($c) => $c->where('internal_number', 'like', "%{$term}%")->orWhere('vin', 'like', "%{$term}%"));
                });
            })
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->supplierFilter !== '', fn ($q) => $q->where('supplier_id', (int) $this->supplierFilter))
            ->orderByDesc('id')->paginate(12);

        return view('livewire.maintenance.index', [
            'records' => $records,
            'types' => MaintenanceRecord::TYPES,
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'cars' => $this->showForm
                ? Car::with(['brand', 'carModel'])->whereNotIn('status', [CarStatus::Sold->value, CarStatus::Rented->value])->orderBy('internal_number')->get()
                : collect(),
        ]);
    }
}

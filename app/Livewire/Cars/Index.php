<?php

namespace App\Livewire\Cars;

use App\Enums\CarCondition;
use App\Enums\CarStatus;
use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Brand;
use App\Models\Car;
use App\Services\CarService;
use App\Support\Money;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('السيارات')]
class Index extends Component
{
    use AuthorizesPermissions;
    use WithPagination;

    public string $mode = 'table';

    public string $search = '';

    public string $status = '';

    public string $brandId = '';

    public string $year = '';

    public string $condition = '';

    public string $offer = '';

    public string $priceFrom = '';

    public string $priceTo = '';

    public bool $archived = false;

    public function mount(): void
    {
        $this->ensureCan('cars.view');
    }

    public function updated(string $property): void
    {
        if ($property !== 'mode') {
            $this->resetPage();
        }
    }

    public function setView(string $mode): void
    {
        $this->mode = $mode === 'grid' ? 'grid' : 'table';
    }

    public function archive(int $id, CarService $service): void
    {
        $this->ensureCan('cars.delete');

        try {
            $service->archive(auth()->user(), Car::findOrFail($id));
            $this->dispatch('notify', type: 'success', message: 'تمت أرشفة السيارة');
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function restore(int $id, CarService $service): void
    {
        $this->ensureCan('cars.delete');
        $service->restore(auth()->user(), Car::onlyTrashed()->findOrFail($id));
        $this->dispatch('notify', type: 'success', message: 'تمت استعادة السيارة');
    }

    public function render()
    {
        $term = trim($this->search);
        $query = $this->archived ? Car::onlyTrashed() : Car::query();

        $cars = $query
            ->with(['brand', 'carModel', 'images'])
            ->when($term !== '', function ($q) use ($term) {
                $q->where(function ($q) use ($term) {
                    $q->where('internal_number', 'like', "%{$term}%")
                        ->orWhere('vin', 'like', "%{$term}%")
                        ->orWhere('plate_number', 'like', "%{$term}%")
                        ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', "%{$term}%"))
                        ->orWhereHas('carModel', fn ($m) => $m->where('name', 'like', "%{$term}%"));
                });
            })
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->brandId !== '', fn ($q) => $q->where('brand_id', (int) $this->brandId))
            ->when($this->year !== '', fn ($q) => $q->where('year', (int) $this->year))
            ->when($this->condition !== '', fn ($q) => $q->where('condition', $this->condition))
            ->when($this->offer === 'sale', fn ($q) => $q->where('is_for_sale', true))
            ->when($this->offer === 'rent', fn ($q) => $q->where('is_for_rent', true))
            ->when($this->priceFrom !== '' && is_numeric($this->priceFrom), fn ($q) => $q->where('sale_price', '>=', Money::fromMinor(Money::toMinor($this->priceFrom))))
            ->when($this->priceTo !== '' && is_numeric($this->priceTo), fn ($q) => $q->where('sale_price', '<=', Money::fromMinor(Money::toMinor($this->priceTo))))
            ->orderByDesc('id')
            ->paginate($this->mode === 'grid' ? 12 : 10);

        return view('livewire.cars.index', [
            'cars' => $cars,
            'brands' => Brand::orderBy('name')->get(),
            'statuses' => CarStatus::options(),
            'conditions' => CarCondition::options(),
        ]);
    }
}

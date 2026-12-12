<?php

namespace App\Livewire\Rentals;

use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\RentalContract;
use App\Models\User;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('التأجير')]
class Index extends Component
{
    use AuthorizesPermissions;
    use WithPagination;

    public string $search = '';

    public string $status = '';

    public string $from = '';

    public string $to = '';

    public string $employeeId = '';

    public bool $overdueOnly = false;

    public function mount(): void
    {
        $this->ensureCan('rentals.view');
    }

    public function updated(string $property): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $user = auth()->user();
        $term = trim($this->search);

        $contracts = RentalContract::query()
            ->visibleTo($user)
            ->with(['car.brand', 'car.carModel', 'employee'])
            ->when($term !== '', function ($q) use ($term) {
                $q->where(function ($q) use ($term) {
                    $q->where('contract_number', 'like', "%{$term}%")
                        ->orWhere('renter_name', 'like', "%{$term}%")
                        ->orWhere('renter_phone', 'like', "%{$term}%")
                        ->orWhereHas('car', fn ($c) => $c->where('internal_number', 'like', "%{$term}%")->orWhere('vin', 'like', "%{$term}%"));
                });
            })
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->from !== '', fn ($q) => $q->whereDate('end_at', '>=', $this->from))
            ->when($this->to !== '', fn ($q) => $q->whereDate('start_at', '<=', $this->to))
            ->when($this->employeeId !== '' && $user->can('rentals.view_all'), fn ($q) => $q->where('employee_id', (int) $this->employeeId))
            ->when($this->overdueOnly, fn ($q) => $q->where('status', RentalContract::ACTIVE)->where('end_at', '<', now()))
            ->orderByDesc('id')
            ->paginate(12);

        return view('livewire.rentals.index', [
            'contracts' => $contracts,
            'employees' => $user->can('rentals.view_all') ? User::orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }
}

<?php

namespace App\Livewire\Sales;

use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Sale;
use App\Models\User;
use App\Services\SaleService;
use App\Support\Money;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('المبيعات')]
class Index extends Component
{
    use AuthorizesPermissions;
    use WithPagination;

    public string $search = '';

    public string $from = '';

    public string $to = '';

    public string $employeeId = '';

    public string $paymentStatus = '';

    public string $method = '';

    public string $status = '';

    public function mount(): void
    {
        $this->ensureCan('sales.view');
    }

    public function updated(string $property): void
    {
        $this->resetPage();
    }

    private function baseQuery()
    {
        $term = trim($this->search);
        $user = auth()->user();

        return Sale::query()
            ->visibleTo($user)
            ->when($term !== '', function ($q) use ($term) {
                $q->where(function ($q) use ($term) {
                    $q->where('invoice_number', 'like', "%{$term}%")
                        ->orWhere('buyer_name', 'like', "%{$term}%")
                        ->orWhere('buyer_phone', 'like', "%{$term}%")
                        ->orWhereHas('car', fn ($c) => $c->where('internal_number', 'like', "%{$term}%")->orWhere('vin', 'like', "%{$term}%"));
                });
            })
            ->when($this->from !== '', fn ($q) => $q->whereDate('sale_date', '>=', $this->from))
            ->when($this->to !== '', fn ($q) => $q->whereDate('sale_date', '<=', $this->to))
            ->when($this->employeeId !== '' && $user->can('sales.view_all'), fn ($q) => $q->where('employee_id', (int) $this->employeeId))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->method !== '', fn ($q) => $q->whereHas('payments', fn ($p) => $p->where('method', $this->method)))
            ->when($this->paymentStatus === 'unpaid', fn ($q) => $q->where('paid_amount', '<=', 0))
            ->when($this->paymentStatus === 'partial', fn ($q) => $q->where('paid_amount', '>', 0)->whereColumn('paid_amount', '<', 'final_amount'))
            ->when($this->paymentStatus === 'paid', fn ($q) => $q->whereColumn('paid_amount', '>=', 'final_amount'));
    }

    public function render()
    {
        $sales = $this->baseQuery()->with(['car.brand', 'car.carModel', 'employee'])->orderByDesc('id')->paginate(12);

        // الإجماليات تشمل الفواتير السارية فقط.
        $totals = $this->baseQuery()->where('status', Sale::COMPLETED)
            ->selectRaw('COALESCE(SUM(final_amount),0) as f, COALESCE(SUM(paid_amount),0) as p')->first();

        $final = Money::toMinor($totals->f);
        $paid = Money::toMinor($totals->p);

        return view('livewire.sales.index', [
            'sales' => $sales,
            'totalFinal' => $final / 100,
            'totalPaid' => $paid / 100,
            'totalRemaining' => ($final - $paid) / 100,
            'employees' => auth()->user()->can('sales.view_all') ? User::orderBy('name')->get(['id', 'name']) : collect(),
            'methods' => SaleService::METHODS,
        ]);
    }
}

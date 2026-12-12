<?php

namespace App\Livewire\Sales;

use App\Enums\CarStatus;
use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Car;
use App\Models\User;
use App\Services\SaleService;
use App\Support\Money;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('عملية بيع جديدة')]
class Create extends Component
{
    use AuthorizesPermissions;

    public string $car_id = '';

    public string $buyer_name = '';

    public string $buyer_phone = '';

    public string $buyer_id_number = '';

    public string $buyer_address = '';

    public string $sale_date = '';

    public string $price = '';

    public string $discount = '';

    public string $paid = '';

    public string $method = 'cash';

    public string $notes = '';

    public string $employee_id = '';

    public function mount(?int $carId = null): void
    {
        $this->ensureCan('sales.create');
        $this->sale_date = now()->toDateString();
        $this->employee_id = (string) auth()->id();

        if ($carId) {
            $this->car_id = (string) $carId;
            $this->updatedCarId();
        }
    }

    public function updatedCarId(): void
    {
        $car = $this->car_id !== '' ? Car::find((int) $this->car_id) : null;
        $this->price = $car && (float) $car->sale_price > 0 ? (string) $car->sale_price : '';
    }

    protected function rules(): array
    {
        $money = ['nullable', 'regex:/^\d{1,13}(\.\d{1,2})?$/'];

        return [
            'car_id' => ['required', 'integer', 'exists:cars,id'],
            'buyer_name' => ['required', 'string', 'max:150'],
            'buyer_phone' => ['required', 'string', 'max:30'],
            'buyer_id_number' => ['nullable', 'string', 'max:50'],
            'buyer_address' => ['nullable', 'string', 'max:255'],
            'sale_date' => ['required', 'date'],
            'price' => ['required', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'discount' => $money,
            'paid' => $money,
            'method' => ['nullable', Rule::in(array_keys(SaleService::METHODS))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'employee_id' => ['required', 'integer', 'exists:users,id'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'car_id' => 'السيارة', 'buyer_name' => 'اسم المشتري', 'buyer_phone' => 'رقم الهاتف',
            'sale_date' => 'تاريخ البيع', 'price' => 'سعر البيع', 'discount' => 'الخصم',
            'paid' => 'المبلغ المدفوع', 'method' => 'طريقة الدفع', 'employee_id' => 'الموظف المسؤول',
        ];
    }

    public function save(SaleService $service)
    {
        $this->ensureCan('sales.create');
        $data = $this->validate();

        try {
            $sale = $service->create(auth()->user(), array_merge($data, ['car_id' => (int) $data['car_id'], 'employee_id' => (int) $data['employee_id']]));
        } catch (BusinessRuleException $e) {
            $this->addError('form', $e->getMessage());

            return;
        }

        session()->flash('success', 'تم إنشاء الفاتورة '.$sale->invoice_number);

        return $this->redirectRoute('sales.show', ['saleId' => $sale->id]);
    }

    public function render()
    {
        $final = Money::toMinor($this->price) - Money::toMinor($this->discount);
        $paid = Money::toMinor($this->paid);

        return view('livewire.sales.create', [
            'cars' => Car::with(['brand', 'carModel'])
                ->where('status', CarStatus::Available->value)->where('is_for_sale', true)
                ->orderBy('internal_number')->get(),
            'methods' => SaleService::METHODS,
            'employees' => auth()->user()->can('sales.view_all')
                ? User::where('is_active', true)->orderBy('name')->get(['id', 'name'])
                : collect(),
            'finalAmount' => max($final, 0) / 100,
            'remaining' => max($final - $paid, 0) / 100,
        ]);
    }
}

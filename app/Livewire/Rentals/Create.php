<?php

namespace App\Livewire\Rentals;

use App\Enums\CarStatus;
use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Car;
use App\Models\User;
use App\Services\RentalService;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('عقد تأجير جديد')]
class Create extends Component
{
    use AuthorizesPermissions;

    public string $car_id = '';

    public string $renter_name = '';

    public string $renter_phone = '';

    public string $renter_id_number = '';

    public string $renter_address = '';

    public string $license_number = '';

    public string $start_at = '';

    public string $end_at = '';

    public string $discount = '';

    public string $deposit_amount = '';

    public string $deposit_paid = '';

    public string $deposit_method = 'cash';

    public string $terms = '';

    public string $notes = '';

    public string $employee_id = '';

    public function mount(?int $carId = null): void
    {
        $this->ensureCan('rentals.create');
        $this->employee_id = (string) auth()->id();
        $this->start_at = now()->addHour()->format('Y-m-d\TH:00');
        $this->end_at = now()->addDay()->addHour()->format('Y-m-d\TH:00');

        if ($carId) {
            $this->car_id = (string) $carId;
            $this->updatedCarId();
        }
    }

    public function updatedCarId(): void
    {
        $car = $this->car_id !== '' ? Car::find((int) $this->car_id) : null;
        $this->deposit_amount = $car && (float) $car->rent_deposit > 0 ? (string) $car->rent_deposit : '';
    }

    protected function rules(): array
    {
        $money = ['nullable', 'regex:/^\d{1,13}(\.\d{1,2})?$/'];

        return [
            'car_id' => ['required', 'integer', 'exists:cars,id'],
            'renter_name' => ['required', 'string', 'max:150'],
            'renter_phone' => ['required', 'string', 'max:30'],
            'renter_id_number' => ['nullable', 'string', 'max:50'],
            'renter_address' => ['nullable', 'string', 'max:255'],
            'license_number' => ['nullable', 'string', 'max:50'],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'discount' => $money,
            'deposit_amount' => $money,
            'deposit_paid' => $money,
            'deposit_method' => ['nullable', Rule::in(array_keys(RentalService::METHODS))],
            'terms' => ['nullable', 'string', 'max:3000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'employee_id' => ['required', 'integer', 'exists:users,id'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'car_id' => 'السيارة', 'renter_name' => 'اسم المستأجر', 'renter_phone' => 'رقم الهاتف',
            'start_at' => 'بداية التأجير', 'end_at' => 'نهاية التأجير', 'discount' => 'الخصم',
            'deposit_amount' => 'مبلغ التأمين', 'deposit_paid' => 'التأمين المدفوع',
            'deposit_method' => 'طريقة الدفع', 'employee_id' => 'الموظف المسؤول',
        ];
    }

    public function save(RentalService $service)
    {
        $this->ensureCan('rentals.create');
        $data = $this->validate();

        try {
            $contract = $service->create(auth()->user(), array_merge($data, [
                'car_id' => (int) $data['car_id'],
                'employee_id' => (int) $data['employee_id'],
            ]));
        } catch (BusinessRuleException $e) {
            $this->addError('form', $e->getMessage());

            return;
        }

        session()->flash('success', 'تم إنشاء العقد '.$contract->contract_number);

        return $this->redirectRoute('rentals.show', ['contractId' => $contract->id]);
    }

    public function render()
    {
        $service = app(RentalService::class);
        $preview = null;
        $conflict = null;

        $car = $this->car_id !== '' ? Car::find((int) $this->car_id) : null;

        if ($car && $this->start_at !== '' && $this->end_at !== '') {
            try {
                $start = Carbon::parse($this->start_at);
                $end = Carbon::parse($this->end_at);

                if ($end->gt($start)) {
                    $quote = $service->quote($car, $start, $end);
                    $discount = min(Money::toMinor($this->discount), $quote['subtotal']);
                    $preview = [
                        'days' => $quote['days'],
                        'subtotal' => $quote['subtotal'] / 100,
                        'total' => ($quote['subtotal'] - $discount) / 100,
                    ];

                    $c = $service->conflicts($car->id, $start, $end)->first();
                    $conflict = $c ? "السيارة محجوزة في هذه الفترة بالعقد {$c->contract_number}." : null;
                }
            } catch (\Throwable) {
                $preview = null;
            }
        }

        return view('livewire.rentals.create', [
            'cars' => Car::with(['brand', 'carModel'])
                ->where('is_for_rent', true)
                ->whereNotIn('status', [CarStatus::Sold->value, CarStatus::Maintenance->value])
                ->orderBy('internal_number')->get(),
            'methods' => RentalService::METHODS,
            'employees' => auth()->user()->can('rentals.view_all')
                ? User::where('is_active', true)->orderBy('name')->get(['id', 'name'])
                : collect(),
            'preview' => $preview,
            'conflict' => $conflict,
            'canEditDeposit' => auth()->user()->can('rentals.approve'),
        ]);
    }
}

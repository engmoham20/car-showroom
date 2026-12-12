<?php

namespace App\Livewire\Cars;

use App\Enums\BodyType;
use App\Enums\CarCondition;
use App\Enums\FuelType;
use App\Enums\Transmission;
use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Brand;
use App\Models\Car;
use App\Models\CarModel;
use App\Services\CarService;
use Illuminate\Validation\Rule;
use Livewire\Component;

class Form extends Component
{
    use AuthorizesPermissions;

    public ?int $carId = null;

    public string $brand_id = '';
    public string $car_model_id = '';
    public string $year = '';
    public string $color = '';
    public string $vin = '';
    public string $plate_number = '';
    public string $body_type = '';
    public string $trim = '';
    public string $origin_country = '';
    public string $engine_type = '';
    public string $engine_capacity = '';
    public string $fuel_type = 'petrol';
    public string $transmission = 'automatic';
    public string $cylinders = '';
    public string $seats = '';
    public string $doors = '';
    public string $mileage = '';
    public string $condition = 'used';
    public string $purchase_price = '';
    public string $extra_costs = '';
    public string $sale_price = '';
    public string $rent_daily = '';
    public string $rent_weekly = '';
    public string $rent_monthly = '';
    public string $rent_deposit = '';
    public bool $is_for_sale = true;
    public bool $is_for_rent = false;
    public string $description = '';
    public string $internal_notes = '';
    public string $purchase_date = '';
    public string $supplier_name = '';
    public string $payment_source = '';
    public string $supplier_id = '';

    public bool $costEditable = true;

    public function mount(?int $carId = null): void
    {
        $this->carId = $carId;

        if ($carId === null) {
            $this->ensureCan('cars.create');
            $this->purchase_date = now()->toDateString();

            return;
        }

        $this->ensureCan('cars.edit');
        $car = Car::findOrFail($carId);

        foreach (['year', 'color', 'vin', 'plate_number', 'trim', 'origin_country', 'engine_type', 'engine_capacity',
            'cylinders', 'seats', 'doors', 'mileage', 'description', 'internal_notes', 'supplier_name'] as $f) {
            $this->{$f} = (string) ($car->{$f} ?? '');
        }
        $this->brand_id = (string) $car->brand_id;
        $this->car_model_id = (string) $car->car_model_id;
        $this->body_type = $car->body_type?->value ?? '';
        $this->fuel_type = $car->fuel_type?->value ?? '';
        $this->transmission = $car->transmission?->value ?? '';
        $this->condition = $car->condition?->value ?? 'used';
        foreach (['purchase_price', 'extra_costs', 'sale_price', 'rent_daily', 'rent_weekly', 'rent_monthly', 'rent_deposit'] as $f) {
            $this->{$f} = (float) $car->{$f} > 0 ? (string) $car->{$f} : '';
        }
        $this->is_for_sale = $car->is_for_sale;
        $this->is_for_rent = $car->is_for_rent;
        $this->purchase_date = $car->purchase_date?->toDateString() ?? '';
        $this->costEditable = app(CarService::class)->costEditable($car);
    }

    public function updatedBrandId(): void
    {
        $this->car_model_id = '';
    }

    protected function rules(): array
    {
        $money = ['nullable', 'regex:/^\d{1,13}(\.\d{1,2})?$/'];
        $maxYear = (int) now()->format('Y') + 1;

        return [
            'brand_id' => ['required', 'integer', 'exists:brands,id'],
            'car_model_id' => ['required', 'integer', 'exists:car_models,id'],
            'year' => ['required', 'integer', 'between:1950,'.$maxYear],
            'color' => ['nullable', 'string', 'max:50'],
            'vin' => ['nullable', 'string', 'max:32', Rule::unique('cars', 'vin')->ignore($this->carId)],
            'plate_number' => ['nullable', 'string', 'max:30', Rule::unique('cars', 'plate_number')->ignore($this->carId)],
            'body_type' => ['nullable', Rule::in(array_keys(BodyType::options()))],
            'trim' => ['nullable', 'string', 'max:80'],
            'origin_country' => ['nullable', 'string', 'max:60'],
            'engine_type' => ['nullable', 'string', 'max:60'],
            'engine_capacity' => ['nullable', 'string', 'max:30'],
            'fuel_type' => ['required', Rule::in(array_keys(FuelType::options()))],
            'transmission' => ['required', Rule::in(array_keys(Transmission::options()))],
            'cylinders' => ['nullable', 'integer', 'between:1,16'],
            'seats' => ['nullable', 'integer', 'between:1,60'],
            'doors' => ['nullable', 'integer', 'between:1,10'],
            'mileage' => ['nullable', 'integer', 'min:0', 'max:4000000'],
            'condition' => ['required', Rule::in(array_keys(CarCondition::options()))],
            'purchase_price' => $money,
            'extra_costs' => $money,
            'sale_price' => $money,
            'rent_daily' => $money,
            'rent_weekly' => $money,
            'rent_monthly' => $money,
            'rent_deposit' => $money,
            'is_for_sale' => ['boolean'],
            'is_for_rent' => ['boolean'],
            'description' => ['nullable', 'string', 'max:3000'],
            'internal_notes' => ['nullable', 'string', 'max:3000'],
            'purchase_date' => ['nullable', 'date'],
            'supplier_name' => ['nullable', 'string', 'max:120'],
            'payment_source' => ['nullable', Rule::in(array_keys(CarService::PAYMENT_SOURCES))],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'brand_id' => 'الماركة', 'car_model_id' => 'الموديل', 'year' => 'سنة الصنع',
            'vin' => 'رقم الهيكل', 'plate_number' => 'رقم اللوحة', 'fuel_type' => 'نوع الوقود',
            'transmission' => 'ناقل الحركة', 'condition' => 'حالة السيارة', 'purchase_price' => 'سعر الشراء',
            'extra_costs' => 'التكاليف الإضافية', 'sale_price' => 'سعر البيع', 'rent_daily' => 'سعر التأجير اليومي',
            'rent_weekly' => 'سعر التأجير الأسبوعي', 'rent_monthly' => 'سعر التأجير الشهري', 'rent_deposit' => 'مبلغ التأمين',
            'purchase_date' => 'تاريخ الشراء', 'cylinders' => 'عدد الأسطوانات', 'seats' => 'عدد المقاعد',
            'doors' => 'عدد الأبواب', 'mileage' => 'المسافة المقطوعة',
        ];
    }

    public function save(CarService $service)
    {
        $this->ensureCan($this->carId ? 'cars.edit' : 'cars.create');
        $this->vin = strtoupper(trim($this->vin));
        $this->plate_number = strtoupper(trim($this->plate_number));

        $data = $this->validate();
        $source = $this->payment_source !== '' ? $this->payment_source : null;
        $supplierId = $this->supplier_id !== '' ? (int) $this->supplier_id : null;
        unset($data['supplier_id']);

        try {
            if ($this->carId) {
                $car = $service->update(auth()->user(), Car::findOrFail($this->carId), $data, $source, $supplierId);
                $message = 'تم تحديث السيارة بنجاح';
            } else {
                $car = $service->create(auth()->user(), $data, $source, $supplierId);
                $message = 'تمت إضافة السيارة بنجاح. يمكنك الآن رفع الصور والمستندات.';
            }
        } catch (BusinessRuleException $e) {
            $this->addError('form', $e->getMessage());

            return;
        }

        session()->flash('success', $message);

        return $this->redirectRoute('cars.show', ['carId' => $car->id]);
    }

    public function render()
    {
        $title = $this->carId ? 'تعديل سيارة' : 'إضافة سيارة';

        return view('livewire.cars.form', [
            'title' => $title,
            'brands' => Brand::orderBy('name')->get(),
            'models' => $this->brand_id !== '' ? CarModel::where('brand_id', (int) $this->brand_id)->orderBy('name')->get() : collect(),
            'bodyTypes' => BodyType::options(),
            'fuelTypes' => FuelType::options(),
            'transmissions' => Transmission::options(),
            'conditions' => CarCondition::options(),
            'sources' => CarService::PAYMENT_SOURCES,
            'suppliers' => \App\Models\Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ])->title($title);
    }
}

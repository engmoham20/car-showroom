<?php

namespace App\Livewire\Rentals;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\RentalContract;
use App\Services\RentalService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('تفاصيل عقد التأجير')]
class Show extends Component
{
    use AuthorizesPermissions;

    public int $contractId;

    /** handover | payment | deposit | charge | return | cancel | refund | edit */
    public string $panel = '';

    // الاستلام/التسليم
    public string $odometer = '';
    public string $fuel = 'full';
    public string $condition_notes = '';
    public string $damages = '';

    // الدفعات والتأمين
    public string $amount = '';
    public string $method = 'cash';
    public string $date = '';
    public string $notes = '';

    // الرسوم
    public string $charge_type = 'late_fee';
    public string $charge_description = '';

    /** @var array<int, array{type:string, amount:string, description:string}> */
    public array $returnCharges = [];

    public bool $apply_deposit = true;
    public bool $refund_deposit = true;

    public string $reason = '';

    // تعديل البيانات
    public string $renter_name = '';
    public string $renter_phone = '';
    public string $renter_id_number = '';
    public string $renter_address = '';
    public string $license_number = '';
    public string $terms = '';

    public function mount(int $contractId): void
    {
        $this->ensureCan('rentals.view');
        $this->contractId = RentalContract::visibleTo(auth()->user())->findOrFail($contractId)->id;
        $this->date = now()->toDateString();
    }

    private function contract(): RentalContract
    {
        return RentalContract::visibleTo(auth()->user())->findOrFail($this->contractId);
    }

    public function openPanel(string $panel): void
    {
        $this->resetValidation();
        $contract = $this->contract();

        if ($panel === 'edit') {
            $this->ensureCan('rentals.edit');
            $this->renter_name = $contract->renter_name;
            $this->renter_phone = $contract->renter_phone;
            $this->renter_id_number = (string) $contract->renter_id_number;
            $this->renter_address = (string) $contract->renter_address;
            $this->license_number = (string) $contract->license_number;
            $this->terms = (string) $contract->terms;
            $this->notes = (string) $contract->notes;
        } elseif ($panel === 'cancel') {
            $this->ensureCan('rentals.delete');
        } else {
            $this->ensureCan('rentals.create');
        }

        if ($panel === 'return') {
            $this->returnCharges = [['type' => 'late_fee', 'amount' => '', 'description' => '']];
            $this->odometer = (string) ($contract->odometer_out ?? '');
        }
        if ($panel === 'refund') {
            $this->amount = (string) number_format($contract->depositHeldMinor() / 100, 2, '.', '');
        }
        if ($panel === 'deposit') {
            $this->amount = (string) number_format($contract->depositRemainingMinor() / 100, 2, '.', '');
        }
        if ($panel === 'payment') {
            $this->amount = (string) number_format(max($contract->balanceDueMinor(), 0) / 100, 2, '.', '');
        }

        $this->panel = $panel;
    }

    public function closePanel(): void
    {
        $this->panel = '';
        $this->resetValidation();
    }

    public function addReturnCharge(): void
    {
        if (count($this->returnCharges) < 6) {
            $this->returnCharges[] = ['type' => 'other', 'amount' => '', 'description' => ''];
        }
    }

    public function removeReturnCharge(int $index): void
    {
        unset($this->returnCharges[$index]);
        $this->returnCharges = array_values($this->returnCharges);
    }

    private function run(callable $action, string $errorField, string $success): void
    {
        try {
            $action();
        } catch (BusinessRuleException $e) {
            $this->addError($errorField, $e->getMessage());

            return;
        }

        $this->panel = '';
        $this->reset(['amount', 'notes', 'reason', 'damages', 'condition_notes', 'charge_description']);
        $this->dispatch('notify', type: 'success', message: $success);
    }

    private function moneyRule(): array
    {
        return ['required', 'regex:/^\d{1,13}(\.\d{1,2})?$/'];
    }

    public function handover(RentalService $service): void
    {
        $this->ensureCan('rentals.create');
        $this->validate([
            'odometer' => ['required', 'integer', 'min:0'],
            'fuel' => ['required', Rule::in(array_keys(RentalService::FUEL))],
            'condition_notes' => ['nullable', 'string', 'max:1000'],
            'damages' => ['nullable', 'string', 'max:1000'],
        ], [], ['odometer' => 'قراءة العداد', 'fuel' => 'مستوى الوقود']);

        $this->run(fn () => $service->handover(auth()->user(), $this->contract(), [
            'odometer' => $this->odometer, 'fuel' => $this->fuel,
            'condition_notes' => $this->condition_notes, 'damages' => $this->damages,
        ]), 'odometer', 'تم تسليم السيارة وتسجيل الإيراد');
    }

    public function addPayment(RentalService $service): void
    {
        $this->ensureCan('rentals.create');
        $this->validate(['amount' => $this->moneyRule(), 'method' => ['required', Rule::in(array_keys(RentalService::METHODS))], 'date' => ['required', 'date']], [], ['amount' => 'المبلغ']);

        $this->run(fn () => $service->addPayment(auth()->user(), $this->contract(), [
            'amount' => $this->amount, 'method' => $this->method, 'date' => $this->date, 'notes' => $this->notes,
        ]), 'amount', 'تم تسجيل الدفعة');
    }

    public function receiveDeposit(RentalService $service): void
    {
        $this->ensureCan('rentals.create');
        $this->validate(['amount' => $this->moneyRule(), 'method' => ['required', Rule::in(array_keys(RentalService::METHODS))], 'date' => ['required', 'date']], [], ['amount' => 'المبلغ']);

        $this->run(fn () => $service->receiveDeposit(auth()->user(), $this->contract(), [
            'amount' => $this->amount, 'method' => $this->method, 'date' => $this->date, 'notes' => $this->notes,
        ]), 'amount', 'تم استلام التأمين');
    }

    public function refundDeposit(RentalService $service): void
    {
        $this->ensureCan('rentals.create');
        $this->validate(['amount' => $this->moneyRule(), 'method' => ['required', Rule::in(array_keys(RentalService::METHODS))], 'date' => ['required', 'date']], [], ['amount' => 'المبلغ']);

        $this->run(fn () => $service->refundDeposit(auth()->user(), $this->contract(), [
            'amount' => $this->amount, 'method' => $this->method, 'date' => $this->date,
        ]), 'amount', 'تم استرداد التأمين');
    }

    public function addCharge(RentalService $service): void
    {
        $this->ensureCan('rentals.create');
        $this->validate([
            'amount' => $this->moneyRule(),
            'charge_type' => ['required', Rule::in(array_keys(RentalService::CHARGE_TYPES))],
            'charge_description' => ['nullable', 'string', 'max:300'],
        ], [], ['amount' => 'المبلغ']);

        $this->run(fn () => $service->addCharge(auth()->user(), $this->contract(), [
            'type' => $this->charge_type, 'amount' => $this->amount, 'description' => $this->charge_description,
        ]), 'amount', 'تم تسجيل الرسوم');
    }

    public function completeContract(RentalService $service): void
    {
        $this->ensureCan('rentals.create');
        $this->validate([
            'odometer' => ['required', 'integer', 'min:0'],
            'fuel' => ['required', Rule::in(array_keys(RentalService::FUEL))],
            'condition_notes' => ['nullable', 'string', 'max:1000'],
            'damages' => ['nullable', 'string', 'max:1000'],
            'returnCharges.*.type' => ['required', Rule::in(array_keys(RentalService::CHARGE_TYPES))],
            'returnCharges.*.amount' => ['nullable', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'returnCharges.*.description' => ['nullable', 'string', 'max:300'],
            'method' => ['nullable', Rule::in(array_keys(RentalService::METHODS))],
        ], ['returnCharges.*.amount.regex' => 'مبلغ الرسوم غير صالح.'], ['odometer' => 'قراءة العداد']);

        $this->run(fn () => $service->complete(auth()->user(), $this->contract(), [
            'odometer' => $this->odometer, 'fuel' => $this->fuel,
            'condition_notes' => $this->condition_notes, 'damages' => $this->damages,
            'charges' => $this->returnCharges,
            'apply_deposit' => $this->apply_deposit, 'refund_deposit' => $this->refund_deposit,
            'refund_method' => $this->method,
        ]), 'odometer', 'تم استلام السيارة وإغلاق العقد');
    }

    public function cancelContract(RentalService $service): void
    {
        $this->ensureCan('rentals.delete');
        $this->validate(['reason' => ['required', 'string', 'max:300'], 'method' => ['required', Rule::in(array_keys(RentalService::METHODS))]], [], ['reason' => 'سبب الإلغاء']);

        $this->run(fn () => $service->cancel(auth()->user(), $this->contract(), $this->reason, $this->method), 'reason', 'تم إلغاء الحجز');
    }

    public function saveInfo(RentalService $service): void
    {
        $this->ensureCan('rentals.edit');
        $this->validate([
            'renter_name' => ['required', 'string', 'max:150'],
            'renter_phone' => ['required', 'string', 'max:30'],
            'renter_id_number' => ['nullable', 'string', 'max:50'],
            'renter_address' => ['nullable', 'string', 'max:255'],
            'license_number' => ['nullable', 'string', 'max:50'],
            'terms' => ['nullable', 'string', 'max:3000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [], ['renter_name' => 'اسم المستأجر', 'renter_phone' => 'رقم الهاتف']);

        $this->run(fn () => $service->updateInfo(auth()->user(), $this->contract(), [
            'renter_name' => $this->renter_name, 'renter_phone' => $this->renter_phone,
            'renter_id_number' => $this->renter_id_number, 'renter_address' => $this->renter_address,
            'license_number' => $this->license_number, 'terms' => $this->terms, 'notes' => $this->notes,
        ]), 'renter_name', 'تم تحديث بيانات العقد');
    }

    public function render()
    {
        $contract = $this->contract()->load(['car.brand', 'car.carModel', 'employee', 'creator', 'payments.user', 'charges', 'inspections.inspector']);

        return view('livewire.rentals.show', [
            'contract' => $contract,
            'methods' => RentalService::METHODS,
            'fuels' => RentalService::FUEL,
            'chargeTypes' => RentalService::CHARGE_TYPES,
        ]);
    }
}

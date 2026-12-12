<?php

namespace App\Livewire\Maintenance;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Livewire\Concerns\HandlesAttachments;
use App\Models\MaintenanceRecord;
use App\Models\Supplier;
use App\Services\MaintenanceService;
use App\Services\MoneyMovement;
use App\Services\PurchaseService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('تفاصيل سجل الصيانة')]
class Show extends Component
{
    use AuthorizesPermissions;
    use HandlesAttachments;

    public int $recordId;

    /** edit | complete | cancel */
    public string $panel = '';

    public string $description = '';
    public string $supplier_id = '';
    public string $workshop_name = '';
    public string $maintenance_date = '';
    public bool $capitalize = false;
    public string $notes = '';
    public string $cost = '';
    public string $reason = '';

    public string $amount = '';
    public string $method = 'cash';
    public string $date = '';

    public function mount(int $recordId): void
    {
        $this->ensureCan('maintenance.view');
        $this->recordId = MaintenanceRecord::findOrFail($recordId)->id;
        $this->date = now()->toDateString();
    }

    private function record(): MaintenanceRecord
    {
        return MaintenanceRecord::findOrFail($this->recordId);
    }

    protected function attachable(): Model
    {
        return $this->record();
    }

    protected function attachPermission(): string
    {
        return 'maintenance.edit';
    }

    public function openPanel(string $panel): void
    {
        $this->resetValidation();
        $r = $this->record();

        if ($panel === 'edit') {
            $this->ensureCan('maintenance.edit');
            $this->description = $r->description;
            $this->supplier_id = (string) ($r->supplier_id ?? '');
            $this->workshop_name = (string) $r->workshop_name;
            $this->maintenance_date = $r->maintenance_date->toDateString();
            $this->capitalize = $r->capitalize;
            $this->notes = (string) $r->notes;
        } elseif ($panel === 'complete') {
            $this->ensureCan('maintenance.create');
            $this->cost = '';
            $this->notes = (string) $r->notes;
        } else {
            $this->ensureCan('maintenance.delete');
        }

        $this->panel = $panel;
    }

    public function closePanel(): void
    {
        $this->panel = '';
        $this->resetValidation();
    }

    public function saveEdit(MaintenanceService $service): void
    {
        $this->ensureCan('maintenance.edit');
        $this->validate([
            'description' => ['required', 'string', 'max:2000'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'workshop_name' => ['nullable', 'string', 'max:150'],
            'maintenance_date' => ['required', 'date'],
            'capitalize' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [], ['description' => 'وصف المشكلة']);

        $this->attempt(fn () => $service->update(auth()->user(), $this->record(), [
            'description' => $this->description, 'supplier_id' => $this->supplier_id, 'workshop_name' => $this->workshop_name,
            'maintenance_date' => $this->maintenance_date, 'capitalize' => $this->capitalize, 'notes' => $this->notes,
        ]), 'description', 'تم تحديث السجل');
    }

    public function complete(MaintenanceService $service): void
    {
        $this->ensureCan('maintenance.create');
        $this->validate(['cost' => ['required', 'regex:/^\d{1,13}(\.\d{1,2})?$/'], 'notes' => ['nullable', 'string', 'max:1000']], ['cost.regex' => 'التكلفة غير صالحة.'], ['cost' => 'التكلفة']);

        $this->attempt(fn () => $service->complete(auth()->user(), $this->record(), ['cost' => $this->cost, 'notes' => $this->notes]), 'cost', 'تم إنجاز الصيانة وتسجيل التكلفة');
    }

    public function cancelRecord(MaintenanceService $service): void
    {
        $this->ensureCan('maintenance.delete');
        $this->validate(['reason' => ['required', 'string', 'max:300']], [], ['reason' => 'سبب الإلغاء']);

        $this->attempt(fn () => $service->cancel(auth()->user(), $this->record(), $this->reason), 'reason', 'تم إلغاء السجل');
    }

    public function pay(PurchaseService $service): void
    {
        $this->ensureCan('maintenance.approve');
        $this->validate([
            'amount' => ['required', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'method' => ['required', Rule::in(array_keys(MoneyMovement::METHODS))],
            'date' => ['required', 'date'],
        ], ['amount.regex' => 'المبلغ غير صالح.'], ['amount' => 'المبلغ']);

        try {
            $service->pay(auth()->user(), $this->record(), ['amount' => $this->amount, 'method' => $this->method, 'date' => $this->date]);
        } catch (BusinessRuleException $e) {
            $this->addError('amount', $e->getMessage());

            return;
        }

        $this->reset('amount');
        $this->dispatch('notify', type: 'success', message: 'تم تسجيل الدفعة');
    }

    private function attempt(callable $action, string $field, string $success): void
    {
        try {
            $action();
        } catch (BusinessRuleException $e) {
            $this->addError($field, $e->getMessage());

            return;
        }

        $this->panel = '';
        $this->reset(['reason']);
        $this->dispatch('notify', type: 'success', message: $success);
    }

    public function render()
    {
        return view('livewire.maintenance.show', [
            'record' => $this->record()->load(['car.brand', 'car.carModel', 'supplier', 'creator', 'payments.user', 'attachments.uploader']),
            'types' => MaintenanceRecord::TYPES,
            'methods' => MoneyMovement::METHODS,
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }
}

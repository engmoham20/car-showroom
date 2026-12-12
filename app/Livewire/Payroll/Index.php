<?php

namespace App\Livewire\Payroll;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Payroll;
use App\Services\PayrollService;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('مسير الرواتب')]
class Index extends Component
{
    use AuthorizesPermissions;

    public string $period = '';

    public function mount(): void
    {
        $this->ensureCan('payroll.view');
        $this->period = now()->format('Y-m');
    }

    public function generate(PayrollService $service)
    {
        $this->ensureCan('payroll.create');
        $this->validate(['period' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']], ['period.regex' => 'صيغة الشهر غير صالحة.'], ['period' => 'الشهر']);

        try {
            $payroll = $service->generate(auth()->user(), $this->period);
        } catch (BusinessRuleException $e) {
            $this->addError('period', $e->getMessage());

            return;
        }

        return $this->redirectRoute('payroll.show', ['payrollId' => $payroll->id]);
    }

    public function render()
    {
        return view('livewire.payroll.index', [
            'payrolls' => Payroll::withCount('items')->orderByDesc('period')->limit(36)->get(),
        ]);
    }
}

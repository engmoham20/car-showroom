<?php

namespace App\Livewire\Accounting;

use App\Livewire\Concerns\AuthorizesPermissions;
use App\Services\LedgerService;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('ميزان المراجعة')]
class TrialBalance extends Component
{
    use AuthorizesPermissions;

    public string $asOf = '';

    public function mount(): void
    {
        $this->ensureCan('accounting.view');
        $this->asOf = now()->toDateString();
    }

    public function render()
    {
        $data = app(LedgerService::class)->trialBalance($this->asOf !== '' ? $this->asOf : null);

        return view('livewire.accounting.trial-balance', ['data' => $data]);
    }
}

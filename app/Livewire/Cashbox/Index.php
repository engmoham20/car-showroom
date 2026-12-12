<?php

namespace App\Livewire\Cashbox;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\CashboxSession;
use App\Models\JournalEntryLine;
use App\Services\CashboxService;
use App\Services\LedgerService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('الصندوق')]
class Index extends Component
{
    use AuthorizesPermissions;
    use WithPagination;

    public string $from = '';

    public string $to = '';

    public string $openNotes = '';

    public bool $showClose = false;

    public string $counted = '';

    public string $closeNotes = '';

    public bool $showTxn = false;

    public string $type = 'other_income';

    public string $amount = '';

    public string $date = '';

    public ?string $counter_id = null;

    public string $description = '';

    public function mount(): void
    {
        $this->ensureCan('cashbox.view');
        $this->date = now()->toDateString();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function updatedType(): void
    {
        $this->counter_id = null;
    }

    public function openCashbox(CashboxService $service): void
    {
        $this->ensureCan('cashbox.manage');

        try {
            $service->open(auth()->user(), $this->openNotes);
            $this->openNotes = '';
            $this->dispatch('notify', type: 'success', message: 'تم فتح الصندوق');
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function startClose(): void
    {
        $this->ensureCan('cashbox.manage');
        $this->showClose = true;
        $this->counted = '';
        $this->closeNotes = '';
        $this->resetValidation();
    }

    public function closeCashbox(CashboxService $service): void
    {
        $this->ensureCan('cashbox.manage');

        $this->validate([
            'counted' => ['required', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'closeNotes' => ['nullable', 'string', 'max:500'],
        ], ['counted.regex' => 'المبلغ المعدود غير صالح.'], ['counted' => 'المبلغ المعدود']);

        try {
            $session = $service->close(auth()->user(), $this->counted, $this->closeNotes);
            $this->showClose = false;

            $diff = (float) $session->difference;
            $msg = 'تم إغلاق الصندوق'.($diff < 0 ? ' (عجز '.number_format(abs($diff), 2).')' : ($diff > 0 ? ' (زيادة '.number_format($diff, 2).')' : ''));
            $this->dispatch('notify', type: 'success', message: $msg);
        } catch (BusinessRuleException $e) {
            $this->addError('counted', $e->getMessage());
        }
    }

    public function newTransaction(): void
    {
        $this->ensureCan('cashbox.create');
        $this->resetValidation();
        $this->reset(['amount', 'counter_id', 'description']);
        $this->type = 'other_income';
        $this->date = now()->toDateString();
        $this->showTxn = true;
    }

    public function saveTransaction(CashboxService $service): void
    {
        $this->ensureCan('cashbox.create');

        $data = $this->validate([
            'type' => ['required', Rule::in(array_keys(CashboxService::TYPES))],
            'amount' => ['required', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'date' => ['required', 'date'],
            'counter_id' => ['nullable', 'integer'],
            'description' => ['nullable', 'string', 'max:300'],
        ], ['amount.regex' => 'المبلغ غير صالح.'], ['type' => 'نوع الحركة', 'amount' => 'المبلغ', 'date' => 'التاريخ']);

        try {
            $service->record(
                auth()->user(),
                $data['type'],
                $data['amount'],
                $data['date'],
                $data['counter_id'] ? (int) $data['counter_id'] : null,
                $data['description'] ?? null,
            );
        } catch (BusinessRuleException $e) {
            $this->addError('amount', $e->getMessage());

            return;
        }

        $this->showTxn = false;
        $this->dispatch('notify', type: 'success', message: 'تم تسجيل الحركة');
    }

    public function render()
    {
        $service = app(CashboxService::class);
        $cash = $service->cashAccount();
        $ledger = app(LedgerService::class);
        $today = now()->toDateString();
        $flowToday = $ledger->flow($cash, $today, $today);

        $movements = JournalEntryLine::query()
            ->where('account_id', $cash->id)
            ->with(['entry.creator'])
            ->whereHas('entry', function ($q) {
                $q->when($this->from !== '', fn ($q) => $q->whereDate('entry_date', '>=', $this->from))
                    ->when($this->to !== '', fn ($q) => $q->whereDate('entry_date', '<=', $this->to));
            })
            ->orderByDesc('id')
            ->paginate(15);

        $kind = CashboxService::TYPES[$this->type]['counter'] ?? null;

        return view('livewire.cashbox.index', [
            'session' => $service->currentSession(),
            'balance' => $service->balanceMinor() / 100,
            'todayIn' => $flowToday['in'] / 100,
            'todayOut' => $flowToday['out'] / 100,
            'movements' => $movements,
            'types' => CashboxService::TYPES,
            'counterOptions' => match ($kind) {
                'bank' => $service->bankAccounts(),
                'expense' => $service->expenseAccounts(),
                default => collect(),
            },
            'counterKind' => $kind,
            'recentSessions' => CashboxSession::with(['opener', 'closer'])->orderByDesc('id')->limit(5)->get(),
        ]);
    }
}

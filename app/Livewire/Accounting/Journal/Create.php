<?php

namespace App\Livewire\Accounting\Journal;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\FinancialAccount;
use App\Services\JournalService;
use App\Support\Money;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('قيد يدوي جديد')]
class Create extends Component
{
    use AuthorizesPermissions;

    public string $date = '';

    public string $description = '';

    /** @var array<int, array{account_id:string, debit:string, credit:string, description:string}> */
    public array $lines = [];

    public function mount(): void
    {
        $this->ensureCan('accounting.create');
        $this->date = now()->toDateString();
        $this->lines = [$this->blankLine(), $this->blankLine()];
    }

    private function blankLine(): array
    {
        return ['account_id' => '', 'debit' => '', 'credit' => '', 'description' => ''];
    }

    public function addLine(): void
    {
        $this->lines[] = $this->blankLine();
    }

    public function removeLine(int $index): void
    {
        if (count($this->lines) <= 2) {
            return;
        }
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    public function save(JournalService $service)
    {
        $this->ensureCan('accounting.create');

        $this->validate([
            'date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'integer', 'exists:financial_accounts,id'],
            'lines.*.debit' => ['nullable', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'lines.*.credit' => ['nullable', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
        ], [
            'lines.*.account_id.required' => 'اختر الحساب في كل سطر.',
            'lines.*.debit.regex' => 'مبلغ المدين غير صالح.',
            'lines.*.credit.regex' => 'مبلغ الدائن غير صالح.',
        ], ['date' => 'التاريخ', 'description' => 'البيان']);

        try {
            $entry = $service->post([
                'date' => $this->date,
                'description' => trim($this->description),
                'lines' => $this->lines,
                'is_manual' => true,
            ], auth()->user());
        } catch (BusinessRuleException $e) {
            $this->addError('lines', $e->getMessage());

            return;
        }

        session()->flash('success', 'تم ترحيل القيد '.$entry->entry_number);

        return $this->redirectRoute('journal.index');
    }

    public function render()
    {
        $debit = 0;
        $credit = 0;
        foreach ($this->lines as $line) {
            $debit += Money::toMinor($line['debit'] ?? 0);
            $credit += Money::toMinor($line['credit'] ?? 0);
        }

        return view('livewire.accounting.journal.create', [
            'accounts' => FinancialAccount::where('is_postable', true)->where('is_active', true)
                ->where(function ($q) {
                    $q->whereNull('system_key')->orWhere('system_key', '!=', 'cash');
                })->orderBy('code')->get(),
            'totalDebit' => $debit / 100,
            'totalCredit' => $credit / 100,
            'balanced' => $debit === $credit && $debit > 0,
        ]);
    }
}

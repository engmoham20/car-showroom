<?php

namespace App\Livewire\Accounting\Journal;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\JournalEntry;
use App\Services\JournalService;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('القيود اليومية')]
class Index extends Component
{
    use AuthorizesPermissions;
    use WithPagination;

    public string $search = '';

    public string $status = '';

    public string $from = '';

    public string $to = '';

    public ?int $openId = null;

    public ?int $reverseId = null;

    public string $reason = '';

    public function mount(): void
    {
        $this->ensureCan('accounting.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function toggle(int $id): void
    {
        $this->openId = $this->openId === $id ? null : $id;
    }

    public function startReverse(int $id): void
    {
        $this->ensureCan('accounting.approve');
        $this->reverseId = $id;
        $this->reason = '';
        $this->resetValidation();
    }

    public function cancelReverse(): void
    {
        $this->reverseId = null;
        $this->reason = '';
    }

    public function confirmReverse(JournalService $service): void
    {
        $this->ensureCan('accounting.approve');
        $this->validate(['reason' => ['required', 'string', 'max:300']], [], ['reason' => 'سبب العكس']);

        try {
            $reversal = $service->reverse(JournalEntry::findOrFail($this->reverseId), $this->reason, auth()->user());
            $this->dispatch('notify', type: 'success', message: 'تم العكس بالقيد '.$reversal->entry_number);
            $this->cancelReverse();
        } catch (BusinessRuleException $e) {
            $this->addError('reason', $e->getMessage());
        }
    }

    public function render()
    {
        $term = trim($this->search);

        $entries = JournalEntry::query()
            ->with('creator')
            ->when($term !== '', function ($q) use ($term) {
                $q->where(function ($q) use ($term) {
                    $q->where('entry_number', 'like', "%{$term}%")->orWhere('description', 'like', "%{$term}%");
                });
            })
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->from !== '', fn ($q) => $q->whereDate('entry_date', '>=', $this->from))
            ->when($this->to !== '', fn ($q) => $q->whereDate('entry_date', '<=', $this->to))
            ->orderByDesc('id')
            ->paginate(15);

        $lines = $this->openId
            ? JournalEntry::with('lines.account')->find($this->openId)?->lines
            : null;

        return view('livewire.accounting.journal.index', ['entries' => $entries, 'openLines' => $lines]);
    }
}

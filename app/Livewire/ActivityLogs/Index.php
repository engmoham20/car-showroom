<?php

namespace App\Livewire\ActivityLogs;

use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\ActivityLog;
use App\Models\User;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('سجل النشاطات')]
class Index extends Component
{
    use AuthorizesPermissions;
    use WithPagination;

    public string $search = '';

    public string $module = '';

    public string $userId = '';

    public string $from = '';

    public string $to = '';

    public function mount(): void
    {
        $this->ensureCan('activity_logs.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'module', 'userId', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function render()
    {
        $term = trim($this->search);

        $logs = ActivityLog::query()
            ->with('user')
            ->when($term !== '', fn ($q) => $q->where('description', 'like', "%{$term}%"))
            ->when($this->module !== '', fn ($q) => $q->where('module', $this->module))
            ->when($this->userId !== '', fn ($q) => $q->where('user_id', (int) $this->userId))
            ->when($this->from !== '', fn ($q) => $q->whereDate('created_at', '>=', $this->from))
            ->when($this->to !== '', fn ($q) => $q->whereDate('created_at', '<=', $this->to))
            ->orderByDesc('id')
            ->paginate(15);

        return view('livewire.activity-logs.index', [
            'logs' => $logs,
            'modules' => ActivityLog::query()->distinct()->orderBy('module')->pluck('module'),
            'users' => User::withTrashed()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}

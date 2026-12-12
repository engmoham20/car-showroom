<?php

namespace App\Livewire\Users;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\User;
use App\Services\UserService;
use App\Support\PermissionRegistry;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

#[Title('المستخدمون')]
class Index extends Component
{
    use AuthorizesPermissions;
    use WithPagination;

    public string $search = '';

    public string $role = '';

    public string $status = '';

    public ?string $newPassword = null;

    public ?string $newPasswordFor = null;

    public function mount(): void
    {
        $this->ensureCan('users.view');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingRole(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function toggleActive(int $id, UserService $service): void
    {
        $this->ensureCan('users.edit');
        $user = User::findOrFail($id);

        try {
            $service->setActive(auth()->user(), $user, ! $user->is_active);
            $this->dispatch('notify', type: 'success', message: $user->is_active ? 'تم تفعيل الحساب' : 'تم تعطيل الحساب');
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function resetPassword(int $id, UserService $service): void
    {
        $this->ensureCan('users.edit');
        $user = User::findOrFail($id);

        try {
            $this->newPassword = $service->resetPassword(auth()->user(), $user);
            $this->newPasswordFor = $user->username;
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function dismissPassword(): void
    {
        $this->newPassword = null;
        $this->newPasswordFor = null;
    }

    public function delete(int $id, UserService $service): void
    {
        $this->ensureCan('users.delete');
        $user = User::findOrFail($id);

        try {
            $service->delete(auth()->user(), $user);
            $this->dispatch('notify', type: 'success', message: 'تم حذف المستخدم');
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function render()
    {
        $actor = auth()->user();
        $term = trim($this->search);

        $users = User::query()
            ->with('roles')
            ->when($term !== '', function ($q) use ($term) {
                $q->where(function ($q) use ($term) {
                    $q->where('name', 'like', "%{$term}%")
                        ->orWhere('username', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%");
                });
            })
            ->when($this->role !== '', fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', $this->role)))
            ->when($this->status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderByDesc('id')
            ->paginate(10);

        return view('livewire.users.index', [
            'users' => $users,
            'roles' => Role::orderBy('name')->get(),
            'actorIsSuper' => $actor->isSuperAdmin(),
            'superRole' => PermissionRegistry::SUPER_ADMIN,
        ]);
    }
}

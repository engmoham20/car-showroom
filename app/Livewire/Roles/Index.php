<?php

namespace App\Livewire\Roles;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Services\RoleService;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Role;

#[Title('الأدوار والصلاحيات')]
class Index extends Component
{
    use AuthorizesPermissions;

    public function mount(): void
    {
        $this->ensureCan('roles.view');
    }

    public function delete(int $id, RoleService $service): void
    {
        $this->ensureCan('roles.delete');

        try {
            $service->delete(auth()->user(), Role::findOrFail($id));
            $this->dispatch('notify', type: 'success', message: 'تم حذف الدور');
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.roles.index', [
            'roles' => Role::withCount(['users', 'permissions'])->orderBy('name')->get(),
        ]);
    }
}

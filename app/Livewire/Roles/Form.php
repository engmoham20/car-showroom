<?php

namespace App\Livewire\Roles;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Services\RoleService;
use App\Support\PermissionRegistry;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Spatie\Permission\Models\Role;

class Form extends Component
{
    use AuthorizesPermissions;

    public ?int $roleId = null;

    public string $name = '';

    /** @var string[] */
    public array $selected = [];

    public function mount(?int $roleId = null): void
    {
        $this->roleId = $roleId;

        if ($roleId === null) {
            $this->ensureCan('roles.create');

            return;
        }

        $this->ensureCan('roles.edit');
        $role = Role::with('permissions')->findOrFail($roleId);
        abort_if($role->name === PermissionRegistry::SUPER_ADMIN, 403);

        $this->name = $role->name;
        $this->selected = $role->permissions->pluck('name')->all();
    }

    public function toggleModule(string $module, RoleService $service): void
    {
        $names = array_values(array_intersect(
            PermissionRegistry::moduleNames($module),
            $service->grantable(auth()->user())
        ));
        if ($names === []) {
            return;
        }

        $allSelected = count(array_diff($names, $this->selected)) === 0;

        $this->selected = $allSelected
            ? array_values(array_diff($this->selected, $names))
            : array_values(array_unique(array_merge($this->selected, $names)));
    }

    protected function validationAttributes(): array
    {
        return ['name' => 'اسم الدور'];
    }

    public function save(RoleService $service)
    {
        $this->ensureCan($this->roleId ? 'roles.edit' : 'roles.create');

        $this->name = trim($this->name);
        $this->validate([
            'name' => [
                'required', 'string', 'max:50',
                Rule::unique('roles', 'name')->ignore($this->roleId),
            ],
            'selected' => ['array'],
            'selected.*' => ['string'],
        ]);

        try {
            $role = $this->roleId ? Role::findOrFail($this->roleId) : null;
            $service->save(auth()->user(), $role, $this->name, $this->selected);
        } catch (BusinessRuleException $e) {
            $this->addError('name', $e->getMessage());

            return;
        }

        session()->flash('success', $this->roleId ? 'تم تحديث الدور بنجاح' : 'تم إنشاء الدور بنجاح');

        return $this->redirectRoute('roles.index');
    }

    public function render()
    {
        $grantable = app(RoleService::class)->grantable(auth()->user());

        $modules = [];
        foreach (PermissionRegistry::modules() as $key => $def) {
            $items = [];
            foreach ($def['actions'] as $action) {
                $permission = $key.'.'.$action;
                if (in_array($permission, $grantable, true)) {
                    $items[$permission] = PermissionRegistry::ACTIONS[$action] ?? $action;
                }
            }
            if ($items !== []) {
                $modules[$key] = ['label' => $def['label'], 'items' => $items];
            }
        }

        $title = $this->roleId ? 'تعديل دور' : 'إضافة دور';

        return view('livewire.roles.form', [
            'modules' => $modules,
            'title' => $title,
        ])->title($title);
    }
}

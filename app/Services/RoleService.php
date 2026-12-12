<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleService
{
    /** الصلاحيات التي يحق للمنفّذ منحها (لا يمنح ما لا يملكه). */
    public function grantable(User $actor): array
    {
        if ($actor->isSuperAdmin()) {
            return PermissionRegistry::all();
        }

        return array_values(array_intersect(
            PermissionRegistry::all(),
            $actor->getAllPermissions()->pluck('name')->all()
        ));
    }

    public function save(User $actor, ?Role $role, string $name, array $permissions): Role
    {
        $name = trim($name);

        if ($name === PermissionRegistry::SUPER_ADMIN) {
            throw new BusinessRuleException('هذا الاسم محجوز للنظام.');
        }
        if ($role && $role->name === PermissionRegistry::SUPER_ADMIN) {
            throw new BusinessRuleException('لا يمكن تعديل دور مدير النظام.');
        }

        $grantable = $this->grantable($actor);
        $requested = array_values(array_intersect($permissions, PermissionRegistry::all()));

        if (array_diff($requested, $grantable) !== []) {
            throw new BusinessRuleException('لا يمكنك منح صلاحيات لا تملكها.');
        }

        return DB::transaction(function () use ($role, $name, $requested, $grantable) {
            $old = null;

            if ($role) {
                $old = ['name' => $role->name, 'permissions' => $role->permissions->pluck('name')->sort()->values()->all()];
                // نحتفظ بالصلاحيات الحالية التي لا يستطيع المنفّذ رؤيتها.
                $kept = array_values(array_diff($role->permissions->pluck('name')->all(), $grantable));
                $role->update(['name' => $name]);
            } else {
                $kept = [];
                $role = Role::create(['name' => $name, 'guard_name' => 'web']);
            }

            $role->syncPermissions(array_values(array_unique(array_merge($requested, $kept))));
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $role->load('permissions');
            ActivityLogger::log(
                $old ? 'update' : 'create',
                'roles',
                $role,
                ($old ? 'تعديل' : 'إنشاء')." الدور {$role->name}",
                $old,
                ['name' => $role->name, 'permissions' => $role->permissions->pluck('name')->sort()->values()->all()],
            );

            return $role;
        });
    }

    public function delete(User $actor, Role $role): void
    {
        if ($role->name === PermissionRegistry::SUPER_ADMIN) {
            throw new BusinessRuleException('لا يمكن حذف دور مدير النظام.');
        }
        if ($role->users()->count() > 0) {
            throw new BusinessRuleException('لا يمكن حذف دور مرتبط بمستخدمين.');
        }

        DB::transaction(function () use ($role) {
            $name = $role->name;
            $old = ['name' => $name, 'permissions' => $role->permissions->pluck('name')->sort()->values()->all()];
            $role->delete();
            ActivityLogger::log('delete', 'roles', null, "حذف الدور {$name}", $old, null);
        });
    }
}

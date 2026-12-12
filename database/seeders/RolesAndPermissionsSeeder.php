<?php

namespace Database\Seeders;

use App\Support\PermissionRegistry;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionRegistry::all() as $name) {
            Permission::findOrCreate($name, 'web');
        }

        $super = Role::findOrCreate(PermissionRegistry::SUPER_ADMIN, 'web');
        $super->syncPermissions(Permission::where('guard_name', 'web')->get());

        // قوالب الأدوار تُنشأ مرة واحدة فقط حتى لا تُستبدل تعديلات المدير.
        foreach (PermissionRegistry::templates() as $name => $permissions) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            if ($role->wasRecentlyCreated) {
                $role->syncPermissions(array_values(array_intersect($permissions, PermissionRegistry::all())));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

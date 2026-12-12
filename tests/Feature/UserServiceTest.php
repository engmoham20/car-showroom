<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\RoleService;
use App\Services\UserService;
use App\Support\PermissionRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserServiceTest extends TestCase
{
    use RefreshDatabase;

    private UserService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->service = app(UserService::class);
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(PermissionRegistry::SUPER_ADMIN);

        return $user;
    }

    public function test_admin_can_create_user_with_role_and_log(): void
    {
        $admin = $this->superAdmin();

        $user = $this->service->create($admin, [
            'name' => 'موظف مبيعات',
            'username' => 'Sales1',
            'email' => '',
            'password' => 'Secret123',
            'role' => 'مبيعات',
            'is_active' => true,
        ]);

        $this->assertSame('sales1', $user->username);
        $this->assertNull($user->email);
        $this->assertTrue($user->hasRole('مبيعات'));
        $this->assertTrue($user->can('sales.create'));
        $this->assertFalse($user->can('users.view'));
        $this->assertTrue(ActivityLog::where('module', 'users')->where('action', 'create')->exists());
    }

    public function test_non_super_admin_cannot_assign_super_admin_role(): void
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(['users.create']);

        $this->expectException(BusinessRuleException::class);

        $this->service->create($manager, [
            'name' => 'x', 'username' => 'x1', 'password' => 'Secret123',
            'role' => PermissionRegistry::SUPER_ADMIN,
        ]);
    }

    public function test_non_super_admin_cannot_manage_super_admin(): void
    {
        $admin = $this->superAdmin();
        $manager = User::factory()->create();
        $manager->givePermissionTo(['users.edit', 'users.delete']);

        $this->expectException(BusinessRuleException::class);

        $this->service->resetPassword($manager, $admin);
    }

    public function test_cannot_delete_or_deactivate_self(): void
    {
        $admin = $this->superAdmin();

        try {
            $this->service->delete($admin, $admin);
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertTrue(true);
        }

        $this->expectException(BusinessRuleException::class);
        $this->service->setActive($admin, $admin, false);
    }

    public function test_cannot_remove_last_super_admin(): void
    {
        $admin = $this->superAdmin();
        $other = $this->superAdmin();
        $other->update(['is_active' => false]);

        // $admin هو آخر مدير فعّال، ولا يجوز لأي طرف حذفه.
        $this->expectException(BusinessRuleException::class);
        $this->service->delete($other, $admin);
    }

    public function test_can_delete_super_admin_when_another_active_exists(): void
    {
        $a = $this->superAdmin();
        $b = $this->superAdmin();

        $this->service->delete($a, $b);

        $this->assertSoftDeleted('users', ['id' => $b->id]);
    }

    public function test_reset_password_changes_password(): void
    {
        $admin = $this->superAdmin();
        $user = User::factory()->create(['password' => 'OldSecret1']);

        $new = $this->service->resetPassword($admin, $user);

        $this->assertNotSame('', $new);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check($new, $user->fresh()->password));
    }

    public function test_activity_log_cannot_be_modified_or_deleted(): void
    {
        $admin = $this->superAdmin();
        $log = \App\Services\ActivityLogger::log('test', 'users', null, 'x', null, null, $admin->id);

        $log->description = 'changed';
        $this->assertFalse($log->save());
        $this->assertFalse($log->delete());
        $this->assertSame('x', $log->fresh()->description);
    }

    public function test_role_service_prevents_granting_permissions_actor_lacks(): void
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(['roles.create', 'cars.view']);

        $this->expectException(BusinessRuleException::class);

        app(RoleService::class)->save($manager, null, 'دور جديد', ['cars.view', 'cashbox.manage']);
    }

    public function test_role_service_creates_role_and_protects_super_admin(): void
    {
        $admin = $this->superAdmin();
        $role = app(RoleService::class)->save($admin, null, 'مشرف', ['cars.view', 'sales.view']);

        $this->assertTrue($role->hasPermissionTo('cars.view'));

        $this->expectException(BusinessRuleException::class);
        app(RoleService::class)->save($admin, null, PermissionRegistry::SUPER_ADMIN, []);
    }
}

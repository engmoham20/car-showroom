<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PermissionRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_employee_without_permission_gets_403(): void
    {
        $employee = User::factory()->create();

        $this->actingAs($employee)->get('/users')->assertForbidden();
        $this->actingAs($employee)->get('/roles')->assertForbidden();
        $this->actingAs($employee)->get('/activity-logs')->assertForbidden();
    }

    public function test_employee_with_permission_can_open_page(): void
    {
        $employee = User::factory()->create();
        $employee->givePermissionTo('users.view');

        $this->actingAs($employee)->get('/users')->assertOk();
        $this->actingAs($employee)->get('/users/create')->assertForbidden();
    }

    public function test_super_admin_can_open_all_pages(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(PermissionRegistry::SUPER_ADMIN);

        foreach (['/dashboard', '/users', '/users/create', '/roles', '/roles/create', '/activity-logs', '/profile'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_activity_log_filters_have_accessible_names(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(PermissionRegistry::SUPER_ADMIN);

        $this->actingAs($admin)
            ->get('/activity-logs')
            ->assertOk()
            ->assertSee('aria-label="بحث في وصف سجل النشاطات"', false)
            ->assertSee('aria-label="القسم"', false)
            ->assertSee('aria-label="المستخدم"', false);
    }

    public function test_dashboard_filter_is_labeled_and_summary_has_readable_contrast(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(PermissionRegistry::SUPER_ADMIN);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('<label for="dashboard-range"', false)
            ->assertSee('<select id="dashboard-range"', false)
            ->assertSee('text-slate-600 dark:text-slate-400', false);
    }

    public function test_dashboard_charts_keep_a_fixed_height(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(PermissionRegistry::SUPER_ADMIN);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('viewBox="0 0 560 200"', false)
            ->assertSee('preserveAspectRatio="none"', false)
            ->assertSee('height: 200px', false);
    }

    public function test_rental_filters_and_action_column_have_accessible_names(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(PermissionRegistry::SUPER_ADMIN);

        $this->actingAs($admin)
            ->get('/rentals')
            ->assertOk()
            ->assertSee('aria-label="حالة عقد التأجير"', false)
            ->assertSee('aria-label="الموظف المسؤول"', false)
            ->assertSee('<th scope="col" class="th"><span class="sr-only">الإجراء</span></th>', false);
    }

    public function test_every_user_can_open_dashboard_and_profile(): void
    {
        $employee = User::factory()->create();

        $this->actingAs($employee)->get('/dashboard')->assertOk();
        $this->actingAs($employee)->get('/profile')->assertOk();
    }

    public function test_authenticated_page_navigation_prefetches_on_hover(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(PermissionRegistry::SUPER_ADMIN);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('wire:navigate.hover', false);
    }

    public function test_seeded_permissions_exist(): void
    {
        $this->assertDatabaseHas('permissions', ['name' => 'sales.create']);
        $this->assertDatabaseHas('permissions', ['name' => 'cashbox.manage']);
        $this->assertDatabaseHas('roles', ['name' => PermissionRegistry::SUPER_ADMIN]);
    }
}

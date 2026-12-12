<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PermissionRegistry;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountingAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);
    }

    public function test_employee_without_permissions_is_forbidden(): void
    {
        $user = User::factory()->create();

        foreach (['/cashbox', '/accounting/accounts', '/accounting/journal', '/accounting/trial-balance', '/accounting/journal/create'] as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }

    public function test_cashier_template_sees_cashbox_only(): void
    {
        $user = User::factory()->create();
        $user->assignRole('أمين الصندوق');

        $this->actingAs($user)->get('/cashbox')->assertOk();
        $this->actingAs($user)->get('/accounting/journal')->assertForbidden();
    }

    public function test_super_admin_can_open_all_accounting_pages(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(PermissionRegistry::SUPER_ADMIN);

        foreach (['/cashbox', '/accounting/accounts', '/accounting/journal', '/accounting/journal/create', '/accounting/trial-balance', '/dashboard'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }
}

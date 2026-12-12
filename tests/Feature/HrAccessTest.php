<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeeService;
use App\Services\PayrollService;
use App\Support\PermissionRegistry;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(PermissionRegistry::SUPER_ADMIN);

        return $user;
    }

    private function employee(User $actor): Employee
    {
        return app(EmployeeService::class)->create($actor, [
            'full_name' => 'ياسر', 'base_salary' => '800', 'pay_method' => 'cash',
            'hire_date' => now()->subMonth()->toDateString(),
        ]);
    }

    public function test_user_without_permissions_is_forbidden(): void
    {
        $user = User::factory()->create();

        foreach (['/employees', '/employees/create', '/hr/lookups', '/payroll', '/payroll/adjustments'] as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }

    public function test_super_admin_can_open_all_hr_pages(): void
    {
        $admin = $this->admin();
        $e = $this->employee($admin);
        $p = app(PayrollService::class)->generate($admin, now()->format('Y-m'));

        foreach ([
            '/employees', '/employees/create', "/employees/{$e->id}", "/employees/{$e->id}/edit", '/hr/lookups',
            '/payroll', '/payroll/adjustments', "/payroll/{$p->id}", "/payroll/{$p->id}/sheet", '/dashboard',
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_hr_user_without_payroll_permission_cannot_see_money(): void
    {
        $admin = $this->admin();
        $e = $this->employee($admin);

        $hr = User::factory()->create();
        $hr->givePermissionTo(['employees.view', 'employees.create', 'employees.edit']);

        $this->actingAs($hr)->get('/employees')->assertOk()->assertDontSee('الراتب الأساسي');
        $this->actingAs($hr)->get("/employees/{$e->id}")->assertOk();
        $this->actingAs($hr)->get('/payroll')->assertForbidden();
        $this->actingAs($hr)->get('/payroll/adjustments')->assertForbidden();
    }

    public function test_payroll_viewer_sees_salary_column(): void
    {
        $admin = $this->admin();
        $this->employee($admin);

        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['employees.view', 'payroll.view']);

        $this->actingAs($viewer)->get('/employees')->assertOk()->assertSee('الراتب الأساسي');
        $this->actingAs($viewer)->get('/payroll')->assertOk();
    }

    public function test_document_download_requires_login(): void
    {
        $this->get('/employees/documents/1')->assertRedirect(route('login'));
    }

    public function test_employee_photo_url_is_relative_to_the_current_host(): void
    {
        $employee = new Employee(['photo_path' => 'employees/profile.jpg']);

        $this->assertSame('/storage/employees/profile.jpg', $employee->photoUrl());
    }
}

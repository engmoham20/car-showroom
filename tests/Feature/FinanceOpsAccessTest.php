<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\CarModel;
use App\Models\ExpenseCategory;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CarService;
use App\Services\CashboxService;
use App\Services\ExpenseService;
use App\Services\MaintenanceService;
use App\Services\PurchaseService;
use App\Support\PermissionRegistry;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceOpsAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);
        $this->seed(ExpenseCategorySeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(PermissionRegistry::SUPER_ADMIN);

        return $user;
    }

    public function test_user_without_permissions_is_forbidden(): void
    {
        $user = User::factory()->create();

        foreach (['/expenses', '/expenses/categories', '/suppliers', '/purchases', '/purchases/create', '/maintenance'] as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }

    public function test_super_admin_can_open_all_pages(): void
    {
        $admin = $this->admin();
        $cashbox = app(CashboxService::class);
        $cashbox->open($admin);
        $cashbox->record($admin, 'funding', '1000', now()->toDateString(), null, null);

        $expense = app(ExpenseService::class)->create($admin, [
            'category_id' => ExpenseCategory::where('name', 'أخرى')->firstOrFail()->id, 'amount' => '10', 'description' => 'س', 'method' => 'cash',
        ]);
        $supplier = Supplier::create(['name' => 'مورد']);
        $purchase = app(PurchaseService::class)->create($admin, [
            'supplier_id' => $supplier->id, 'purchase_date' => now()->toDateString(),
            'category_id' => ExpenseCategory::where('name', 'مشتريات')->firstOrFail()->id,
            'items' => [['description' => 'صنف', 'quantity' => '1', 'unit_cost' => '20']],
        ]);

        $brand = Brand::create(['name' => 'كيا']);
        $model = CarModel::create(['brand_id' => $brand->id, 'name' => 'سيراتو']);
        $car = app(CarService::class)->create($admin, [
            'brand_id' => $brand->id, 'car_model_id' => $model->id, 'year' => '2022', 'fuel_type' => 'petrol', 'transmission' => 'automatic',
            'condition' => 'used', 'purchase_price' => '0', 'extra_costs' => '0', 'sale_price' => '1000', 'is_for_sale' => true, 'is_for_rent' => false,
        ], null);
        $record = app(MaintenanceService::class)->create($admin, ['car_id' => $car->id, 'type' => 'repair', 'description' => 'عطل']);

        foreach ([
            '/expenses', '/expenses/categories', "/expenses/{$expense->id}", '/suppliers', "/suppliers/{$supplier->id}",
            '/purchases', '/purchases/create', "/purchases/{$purchase->id}", '/maintenance', "/maintenance/new/{$car->id}",
            "/maintenance/{$record->id}", "/cars/{$car->id}", "/cars/{$car->id}/edit", '/cars/create', '/dashboard',
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_expense_visibility_is_limited_to_own_records(): void
    {
        $admin = $this->admin();
        $cashbox = app(CashboxService::class);
        $cashbox->open($admin);
        $cashbox->record($admin, 'funding', '1000', now()->toDateString(), null, null);
        $cat = ExpenseCategory::where('name', 'أخرى')->firstOrFail();

        $others = app(ExpenseService::class)->create($admin, ['category_id' => $cat->id, 'amount' => '10', 'description' => 'س', 'method' => 'cash']);

        $clerk = User::factory()->create();
        $clerk->givePermissionTo(['expenses.view', 'expenses.create']);

        $this->actingAs($clerk)->get('/expenses')->assertOk();
        $this->actingAs($clerk)->get("/expenses/{$others->id}")->assertNotFound();
    }

    public function test_attachment_download_requires_login(): void
    {
        $this->get('/attachments/1')->assertRedirect(route('login'));
    }
}

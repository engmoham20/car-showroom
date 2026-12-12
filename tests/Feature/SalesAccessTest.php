<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Car;
use App\Models\CarModel;
use App\Models\User;
use App\Services\CarService;
use App\Services\SaleService;
use App\Services\SettingsService;
use App\Support\PermissionRegistry;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesAccessTest extends TestCase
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

    private function sale(User $actor, string $vin = 'X1')
    {
        $brand = Brand::firstOrCreate(['name' => 'هيونداي']);
        $model = CarModel::firstOrCreate(['brand_id' => $brand->id, 'name' => 'إلنترا']);

        $car = app(CarService::class)->create($actor, [
            'brand_id' => $brand->id, 'car_model_id' => $model->id, 'year' => '2023', 'vin' => $vin,
            'fuel_type' => 'petrol', 'transmission' => 'automatic', 'condition' => 'new',
            'purchase_price' => '0', 'extra_costs' => '0', 'sale_price' => '9000',
            'is_for_sale' => true, 'is_for_rent' => false,
        ], null);

        return app(SaleService::class)->create($actor, [
            'car_id' => $car->id, 'buyer_name' => 'مشتري', 'buyer_phone' => '1',
            'sale_date' => now()->toDateString(), 'price' => '9000',
        ]);
    }

    public function test_employee_without_permissions_is_forbidden(): void
    {
        $user = User::factory()->create();

        foreach (['/sales', '/sales/create', '/settings/showroom'] as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }

    public function test_super_admin_can_open_sales_pages(): void
    {
        $admin = $this->admin();
        $sale = $this->sale($admin);

        foreach (['/sales', '/sales/create', "/sales/{$sale->id}", "/sales/{$sale->id}/invoice", '/settings/showroom'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_sales_employee_cannot_see_other_employees_sale(): void
    {
        $admin = $this->admin();
        $saleOfAdmin = $this->sale($admin);

        $seller = User::factory()->create();
        $seller->assignRole('مبيعات');

        $this->actingAs($seller)->get('/sales')->assertOk();
        $this->actingAs($seller)->get("/sales/{$saleOfAdmin->id}")->assertNotFound();
        $this->actingAs($seller)->get("/sales/{$saleOfAdmin->id}/invoice")->assertNotFound();
    }

    public function test_sales_employee_can_open_own_sale_and_invoice(): void
    {
        $seller = User::factory()->create();
        $seller->assignRole('مبيعات');
        $sale = $this->sale($seller);

        $this->actingAs($seller)->get("/sales/{$sale->id}")->assertOk();
        $this->actingAs($seller)->get("/sales/{$sale->id}/invoice")->assertOk();
    }

    public function test_settings_service_stores_showroom_info(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('showroom.name', 'معرض النخبة');
        $settings->set('showroom.phone', '777');

        $s = $settings->showroom();

        $this->assertSame('معرض النخبة', $s['showroom.name']);
        $this->assertSame('777', $s['showroom.phone']);
        $this->assertNull($s['showroom.address']);
    }
}

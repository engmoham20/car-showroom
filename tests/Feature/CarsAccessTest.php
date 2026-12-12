<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Models\Brand;
use App\Models\CarModel;
use App\Models\User;
use App\Services\CarService;
use App\Services\CatalogService;
use App\Support\PermissionRegistry;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CarsAccessTest extends TestCase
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

    public function test_employee_without_permissions_is_forbidden(): void
    {
        $user = User::factory()->create();

        foreach (['/cars', '/cars/create', '/brands'] as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }

    public function test_sales_template_can_view_but_not_create_cars(): void
    {
        $user = User::factory()->create();
        $user->assignRole('مبيعات');

        $this->actingAs($user)->get('/cars')->assertOk();
        $this->actingAs($user)->get('/cars/create')->assertForbidden();
        $this->actingAs($user)->get('/brands')->assertForbidden();
    }

    public function test_super_admin_can_open_car_pages(): void
    {
        $admin = $this->admin();
        $brand = Brand::create(['name' => 'هيونداي']);
        $model = CarModel::create(['brand_id' => $brand->id, 'name' => 'إلنترا']);

        $car = app(CarService::class)->create($admin, [
            'brand_id' => $brand->id, 'car_model_id' => $model->id, 'year' => '2023',
            'fuel_type' => 'petrol', 'transmission' => 'automatic', 'condition' => 'new',
            'purchase_price' => '0', 'extra_costs' => '0', 'sale_price' => '9000',
            'is_for_sale' => true, 'is_for_rent' => false,
        ], null);

        $car->images()->create([
            'path' => 'cars/'.$car->id.'/cover.jpg',
            'is_primary' => true,
        ]);

        $this->actingAs($admin)
            ->get('http://127.0.0.1:8000/cars')
            ->assertOk()
            ->assertSee('/storage/cars/'.$car->id.'/cover.jpg', false);

        foreach (['/cars', '/cars/create', '/brands', "/cars/{$car->id}", "/cars/{$car->id}/edit", "/cars/{$car->id}/print", '/dashboard'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_document_download_requires_authentication(): void
    {
        $this->get('/cars/documents/1')->assertRedirect(route('login'));
    }

    public function test_catalog_delete_rules(): void
    {
        $admin = $this->admin();
        $catalog = app(CatalogService::class);

        $brand = $catalog->saveBrand($admin, null, 'كيا');
        $model = $catalog->saveModel($admin, $brand, null, 'سبورتاج');

        try {
            $catalog->deleteBrand($admin, $brand);
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertTrue(true);
        }

        $car = app(CarService::class)->create($admin, [
            'brand_id' => $brand->id, 'car_model_id' => $model->id, 'year' => '2021',
            'fuel_type' => 'diesel', 'transmission' => 'manual', 'condition' => 'used',
            'purchase_price' => '0', 'extra_costs' => '0', 'sale_price' => '5000',
            'is_for_sale' => true, 'is_for_rent' => false,
        ], null);

        try {
            $catalog->deleteModel($admin, $model);
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertTrue(true);
        }

        $car->forceDelete();
        $catalog->deleteModel($admin, $model);
        $catalog->deleteBrand($admin, $brand);

        $this->assertSame(0, Brand::count());
    }
}

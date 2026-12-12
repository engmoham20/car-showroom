<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Car;
use App\Models\CarModel;
use App\Models\RentalContract;
use App\Models\User;
use App\Services\CarService;
use App\Services\RentalService;
use App\Support\PermissionRegistry;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RentalsAccessTest extends TestCase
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

    private function contract(User $actor, string $vin = 'Z1'): RentalContract
    {
        $brand = Brand::firstOrCreate(['name' => 'نيسان']);
        $model = CarModel::firstOrCreate(['brand_id' => $brand->id, 'name' => 'صني']);

        $car = app(CarService::class)->create($actor, [
            'brand_id' => $brand->id, 'car_model_id' => $model->id, 'year' => '2023', 'vin' => $vin,
            'fuel_type' => 'petrol', 'transmission' => 'automatic', 'condition' => 'new',
            'purchase_price' => '0', 'extra_costs' => '0', 'sale_price' => '0',
            'rent_daily' => '80', 'rent_deposit' => '0', 'is_for_sale' => false, 'is_for_rent' => true,
        ], null);

        return app(RentalService::class)->create($actor, [
            'car_id' => $car->id, 'renter_name' => 'عمر', 'renter_phone' => '700',
            'start_at' => now()->addHour()->format('Y-m-d H:i'),
            'end_at' => now()->addDays(2)->addHour()->format('Y-m-d H:i'),
        ]);
    }

    public function test_employee_without_permissions_is_forbidden(): void
    {
        $user = User::factory()->create();

        foreach (['/rentals', '/rentals/create'] as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }

    public function test_super_admin_can_open_rental_pages(): void
    {
        $admin = $this->admin();
        $c = $this->contract($admin);

        foreach (['/rentals', '/rentals/create', "/rentals/{$c->id}", "/rentals/{$c->id}/contract", "/cars/{$c->car_id}"] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_rental_agent_sees_only_own_contracts(): void
    {
        $admin = $this->admin();
        $others = $this->contract($admin, 'Z1');

        $agent = User::factory()->create();
        $agent->assignRole('تأجير');
        $mine = $this->contract($agent, 'Z2');

        $this->actingAs($agent)->get('/rentals')->assertOk();
        $this->actingAs($agent)->get("/rentals/{$mine->id}")->assertOk();
        $this->actingAs($agent)->get("/rentals/{$others->id}")->assertNotFound();
        $this->actingAs($agent)->get("/rentals/{$others->id}/contract")->assertNotFound();
    }

    public function test_car_page_shows_rent_button_for_authorized_user(): void
    {
        $admin = $this->admin();
        $c = $this->contract($admin);

        $this->actingAs($admin)->get("/cars/{$c->car_id}")->assertOk()->assertSee('إنشاء طلب تأجير');
        $this->assertInstanceOf(Car::class, $c->car);
    }
}

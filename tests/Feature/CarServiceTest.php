<?php

namespace Tests\Feature;

use App\Enums\CarStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\ActivityLog;
use App\Models\Brand;
use App\Models\Car;
use App\Models\CarModel;
use App\Models\FinancialAccount;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\CarService;
use App\Services\CashboxService;
use App\Services\JournalService;
use App\Services\LedgerService;
use App\Support\PermissionRegistry;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CarServiceTest extends TestCase
{
    use RefreshDatabase;

    private CarService $cars;

    private LedgerService $ledger;

    private User $user;

    private Brand $brand;

    private CarModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);

        $this->cars = app(CarService::class);
        $this->ledger = app(LedgerService::class);
        $this->user = User::factory()->create();
        $this->user->assignRole(PermissionRegistry::SUPER_ADMIN);

        $this->brand = Brand::create(['name' => 'تويوتا']);
        $this->model = CarModel::create(['brand_id' => $this->brand->id, 'name' => 'كامري']);
    }

    private function acc(string $key): FinancialAccount
    {
        return FinancialAccount::where('system_key', $key)->firstOrFail();
    }

    private function fundCash(string $amount): void
    {
        $cashbox = app(CashboxService::class);
        $cashbox->open($this->user);
        $cashbox->record($this->user, 'funding', $amount, now()->toDateString(), null, null);
    }

    private function data(array $override = []): array
    {
        return array_merge([
            'brand_id' => $this->brand->id,
            'car_model_id' => $this->model->id,
            'year' => '2022',
            'color' => 'أبيض',
            'vin' => 'abc123',
            'plate_number' => '',
            'fuel_type' => 'petrol',
            'transmission' => 'automatic',
            'condition' => 'used',
            'purchase_price' => '10000',
            'extra_costs' => '500',
            'sale_price' => '12000',
            'rent_daily' => '',
            'is_for_sale' => true,
            'is_for_rent' => false,
            'purchase_date' => now()->toDateString(),
        ], $override);
    }

    public function test_create_with_cash_posts_inventory_entry(): void
    {
        $this->fundCash('50000');

        $car = $this->cars->create($this->user, $this->data(), 'cash');

        $this->assertSame('CAR-000001', $car->internal_number);
        $this->assertSame(CarStatus::Available, $car->status);
        $this->assertSame('ABC123', $car->vin);
        $this->assertNotNull($car->purchase_journal_entry_id);
        $this->assertSame(1050000, $this->ledger->signedBalanceMinor($this->acc('inventory')));
        $this->assertSame(3950000, app(CashboxService::class)->balanceMinor());
        $this->assertTrue($this->ledger->trialBalance()['balanced']);
    }

    public function test_cash_purchase_without_open_session_rolls_back(): void
    {
        try {
            $this->cars->create($this->user, $this->data(), 'cash');
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertSame(0, Car::count());
            $this->assertSame(0, JournalEntry::count());
        }
    }

    public function test_cash_purchase_exceeding_balance_is_rejected(): void
    {
        $this->fundCash('100');

        $this->expectException(BusinessRuleException::class);
        $this->cars->create($this->user, $this->data(), 'cash');
    }

    public function test_payable_and_capital_sources(): void
    {
        $supplier = \App\Models\Supplier::create(['name' => 'مورد السيارات']);
        $this->cars->create($this->user, $this->data(['vin' => 'V1']), 'payable', $supplier->id);
        $this->cars->create($this->user, $this->data(['vin' => 'V2', 'purchase_price' => '2000', 'extra_costs' => '0']), 'capital');

        $this->assertSame(1050000, $this->ledger->signedBalanceMinor($this->acc('suppliers_payable')));
        $this->assertSame(200000, $this->ledger->signedBalanceMinor($this->acc('capital')));
        $this->assertSame(1250000, $this->ledger->signedBalanceMinor($this->acc('inventory')));
    }

    public function test_bank_purchase_requires_enough_balance(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->cars->create($this->user, $this->data(), 'bank');
    }

    public function test_missing_payment_source_is_rejected_when_cost_positive(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->cars->create($this->user, $this->data(), null);
    }

    public function test_zero_cost_car_needs_no_source_and_no_entry(): void
    {
        $car = $this->cars->create($this->user, $this->data(['purchase_price' => '0', 'extra_costs' => '0']), null);

        $this->assertNull($car->purchase_journal_entry_id);
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_model_must_belong_to_brand(): void
    {
        $other = Brand::create(['name' => 'نيسان']);

        $this->expectException(BusinessRuleException::class);
        $this->cars->create($this->user, $this->data(['brand_id' => $other->id]), 'capital');
    }

    public function test_sale_price_required_when_offered_for_sale(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->cars->create($this->user, $this->data(['sale_price' => '0']), 'capital');
    }

    public function test_rent_daily_required_when_offered_for_rent(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->cars->create($this->user, $this->data(['is_for_rent' => true, 'rent_daily' => '']), 'capital');
    }

    public function test_cost_is_locked_after_posting_but_other_fields_can_change(): void
    {
        $car = $this->cars->create($this->user, $this->data(), 'capital');

        try {
            $this->cars->update($this->user, $car, $this->data(['purchase_price' => '9000']), 'capital');
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertTrue(true);
        }

        $updated = $this->cars->update($this->user, $car, $this->data(['sale_price' => '13000']), null);

        $this->assertSame('13000.00', $updated->sale_price);
        $this->assertSame(1, ActivityLog::where('module', 'cars')->where('action', 'update')->count());
        $this->assertSame(1050000, $this->ledger->signedBalanceMinor($this->acc('inventory')));
    }

    public function test_reversing_purchase_entry_unlocks_cost_and_reposts(): void
    {
        $car = $this->cars->create($this->user, $this->data(), 'capital');
        $this->assertFalse($this->cars->costEditable($car));

        app(JournalService::class)->reverse($car->purchaseEntry, 'سعر خاطئ', $this->user);
        $car = $car->fresh();
        $this->assertTrue($this->cars->costEditable($car));
        $this->assertSame(0, $this->ledger->signedBalanceMinor($this->acc('inventory')));

        $car = $this->cars->update($this->user, $car, $this->data(['purchase_price' => '9000', 'extra_costs' => '0']), 'capital');

        $this->assertSame(900000, $this->ledger->signedBalanceMinor($this->acc('inventory')));
        $this->assertFalse($this->cars->costEditable($car));
        $this->assertTrue($this->ledger->trialBalance()['balanced']);
    }

    public function test_archive_only_available_cars_and_restore(): void
    {
        $car = $this->cars->create($this->user, $this->data(['vin' => 'A1', 'purchase_price' => '0', 'extra_costs' => '0']), null);

        $this->cars->archive($this->user, $car);
        $this->assertSoftDeleted('cars', ['id' => $car->id]);

        $this->cars->restore($this->user, Car::onlyTrashed()->find($car->id));
        $this->assertNotSoftDeleted('cars', ['id' => $car->id]);

        $car->update(['status' => CarStatus::Rented]);
        $this->expectException(BusinessRuleException::class);
        $this->cars->archive($this->user, $car->fresh());
    }

    public function test_sold_car_cannot_be_edited(): void
    {
        $car = $this->cars->create($this->user, $this->data(['purchase_price' => '0', 'extra_costs' => '0']), null);
        $car->update(['status' => CarStatus::Sold]);

        $this->expectException(BusinessRuleException::class);
        $this->cars->update($this->user, $car->fresh(), $this->data(['purchase_price' => '0', 'extra_costs' => '0']), null);
    }

    public function test_internal_numbers_are_sequential(): void
    {
        $a = $this->cars->create($this->user, $this->data(['vin' => 'S1', 'purchase_price' => '0', 'extra_costs' => '0']), null);
        $b = $this->cars->create($this->user, $this->data(['vin' => 'S2', 'purchase_price' => '0', 'extra_costs' => '0']), null);

        $this->assertSame('CAR-000001', $a->internal_number);
        $this->assertSame('CAR-000002', $b->internal_number);
    }
}

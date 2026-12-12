<?php

namespace Tests\Feature;

use App\Enums\CarStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Brand;
use App\Models\Car;
use App\Models\CarModel;
use App\Models\FinancialAccount;
use App\Models\JournalEntry;
use App\Models\Sale;
use App\Models\User;
use App\Services\CarService;
use App\Services\CashboxService;
use App\Services\JournalService;
use App\Services\LedgerService;
use App\Services\SaleService;
use App\Support\PermissionRegistry;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaleServiceTest extends TestCase
{
    use RefreshDatabase;

    private SaleService $sales;

    private LedgerService $ledger;

    private CashboxService $cashbox;

    private User $admin;

    private Brand $brand;

    private CarModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);

        $this->sales = app(SaleService::class);
        $this->ledger = app(LedgerService::class);
        $this->cashbox = app(CashboxService::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole(PermissionRegistry::SUPER_ADMIN);

        $this->brand = Brand::create(['name' => 'تويوتا']);
        $this->model = CarModel::create(['brand_id' => $this->brand->id, 'name' => 'كامري']);
    }

    private function acc(string $key): FinancialAccount
    {
        return FinancialAccount::where('system_key', $key)->firstOrFail();
    }

    private function bal(string $key): int
    {
        return $this->ledger->signedBalanceMinor($this->acc($key));
    }

    /** سيارة تكلفتها 10,500 (مساهمة رأس مال) وسعر بيعها 12,000. */
    private function car(string $vin = 'V1', string $cost = '10000', string $extra = '500'): Car
    {
        return app(CarService::class)->create($this->admin, [
            'brand_id' => $this->brand->id, 'car_model_id' => $this->model->id, 'year' => '2022',
            'vin' => $vin, 'fuel_type' => 'petrol', 'transmission' => 'automatic', 'condition' => 'used',
            'purchase_price' => $cost, 'extra_costs' => $extra, 'sale_price' => '12000',
            'is_for_sale' => true, 'is_for_rent' => false,
        ], 'capital');
    }

    private function openCash(string $amount = '0'): void
    {
        $this->cashbox->open($this->admin);
        if ($amount !== '0') {
            $this->cashbox->record($this->admin, 'funding', $amount, now()->toDateString(), null, null);
        }
    }

    private function data(Car $car, array $override = []): array
    {
        return array_merge([
            'car_id' => $car->id,
            'buyer_name' => 'أحمد علي',
            'buyer_phone' => '777000111',
            'sale_date' => now()->toDateString(),
            'price' => '12000',
            'discount' => '0',
            'paid' => '0',
            'method' => 'cash',
        ], $override);
    }

    public function test_full_cash_sale_posts_revenue_cogs_and_cash(): void
    {
        $this->openCash();
        $car = $this->car();

        $sale = $this->sales->create($this->admin, $this->data($car, ['paid' => '12000']));

        $this->assertSame('INV-000001', $sale->invoice_number);
        $this->assertSame('12000.00', $sale->final_amount);
        $this->assertSame('12000.00', $sale->paid_amount);
        $this->assertSame('10500.00', $sale->cost_at_sale);
        $this->assertSame('paid', $sale->paymentStatus());
        $this->assertSame(CarStatus::Sold, $car->fresh()->status);

        $this->assertSame(0, $this->bal('receivables'));
        $this->assertSame(1200000, $this->bal('sales_revenue'));
        $this->assertSame(1050000, $this->bal('cogs'));
        $this->assertSame(0, $this->bal('inventory'));
        $this->assertSame(1200000, $this->cashbox->balanceMinor());
        $this->assertTrue($this->ledger->trialBalance()['balanced']);
    }

    public function test_unpaid_sale_creates_receivable_then_partial_payments(): void
    {
        $car = $this->car();

        $sale = $this->sales->create($this->admin, $this->data($car, ['discount' => '1000']));
        $this->assertSame('11000.00', $sale->final_amount);
        $this->assertSame(1100000, $this->bal('receivables'));
        $this->assertSame('unpaid', $sale->paymentStatus());

        $this->sales->addPayment($this->admin, $sale, ['amount' => '4000', 'method' => 'bank', 'date' => now()->toDateString()]);
        $sale = $sale->fresh();
        $this->assertSame('partial', $sale->paymentStatus());
        $this->assertSame(700000, $this->bal('receivables'));
        $this->assertSame(400000, $this->bal('bank'));

        $this->sales->addPayment($this->admin, $sale, ['amount' => '7000', 'method' => 'wallet', 'date' => now()->toDateString()]);
        $sale = $sale->fresh();
        $this->assertSame('paid', $sale->paymentStatus());
        $this->assertSame(0, $sale->remainingMinor());
        $this->assertSame(0, $this->bal('receivables'));
        $this->assertTrue($this->ledger->trialBalance()['balanced']);
    }

    public function test_overpayment_is_rejected(): void
    {
        $sale = $this->sales->create($this->admin, $this->data($this->car()));

        $this->expectException(BusinessRuleException::class);
        $this->sales->addPayment($this->admin, $sale, ['amount' => '12000.01', 'method' => 'bank', 'date' => now()->toDateString()]);
    }

    public function test_initial_payment_cannot_exceed_final_amount(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->sales->create($this->admin, $this->data($this->car(), ['paid' => '13000']));
    }

    public function test_discount_must_be_less_than_price(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->sales->create($this->admin, $this->data($this->car(), ['discount' => '12000']));
    }

    public function test_car_cannot_be_sold_twice(): void
    {
        $car = $this->car();
        $this->sales->create($this->admin, $this->data($car));

        $this->expectException(BusinessRuleException::class);
        $this->sales->create($this->admin, $this->data($car));
    }

    public function test_car_not_offered_for_sale_is_rejected(): void
    {
        $car = $this->car();
        $car->update(['is_for_sale' => false]);

        $this->expectException(BusinessRuleException::class);
        $this->sales->create($this->admin, $this->data($car));
    }

    public function test_cash_payment_without_open_session_rolls_back_everything(): void
    {
        $car = $this->car();
        $entries = JournalEntry::count();

        try {
            $this->sales->create($this->admin, $this->data($car, ['paid' => '5000']));
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertSame(0, Sale::count());
            $this->assertSame(CarStatus::Available, $car->fresh()->status);
            $this->assertSame($entries, JournalEntry::count());
        }
    }

    public function test_selling_below_cost_requires_approval_permission(): void
    {
        $seller = User::factory()->create();
        $seller->assignRole('مبيعات');
        $car = $this->car();

        try {
            $this->sales->create($seller, $this->data($car, ['price' => '10000']));
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertSame(CarStatus::Available, $car->fresh()->status);
        }

        $sale = $this->sales->create($this->admin, $this->data($car, ['price' => '10000']));
        $this->assertSame('10000.00', $sale->final_amount);
    }

    public function test_employee_cannot_register_sale_for_another_employee(): void
    {
        $seller = User::factory()->create();
        $seller->assignRole('مبيعات');
        $other = User::factory()->create();

        $this->expectException(BusinessRuleException::class);
        $this->sales->create($seller, $this->data($this->car(), ['employee_id' => $other->id]));
    }

    public function test_cancel_reverses_entries_and_restores_car(): void
    {
        $this->openCash();
        $car = $this->car();
        $sale = $this->sales->create($this->admin, $this->data($car, ['paid' => '12000']));
        $this->assertSame(1200000, $this->cashbox->balanceMinor());

        $this->sales->cancel($this->admin, $sale, 'تراجع المشتري');

        $this->assertSame(Sale::CANCELLED, $sale->fresh()->status);
        $this->assertSame(CarStatus::Available, $car->fresh()->status);
        $this->assertSame(0, $this->cashbox->balanceMinor());
        $this->assertSame(0, $this->bal('sales_revenue'));
        $this->assertSame(0, $this->bal('cogs'));
        $this->assertSame(0, $this->bal('receivables'));
        $this->assertSame(1050000, $this->bal('inventory'));
        $this->assertTrue($this->ledger->trialBalance()['balanced']);

        // يمكن بيعها مجدداً بعد الإلغاء
        $again = $this->sales->create($this->admin, $this->data($car));
        $this->assertSame('INV-000002', $again->invoice_number);
    }

    public function test_cancel_twice_and_payment_on_cancelled_are_rejected(): void
    {
        $sale = $this->sales->create($this->admin, $this->data($this->car()));
        $this->sales->cancel($this->admin, $sale, 'سبب');

        try {
            $this->sales->addPayment($this->admin, $sale->fresh(), ['amount' => '10', 'method' => 'bank', 'date' => now()->toDateString()]);
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertTrue(true);
        }

        $this->expectException(BusinessRuleException::class);
        $this->sales->cancel($this->admin, $sale->fresh(), 'مرة ثانية');
    }

    public function test_cancel_with_cash_payments_requires_open_session(): void
    {
        $this->openCash();
        $sale = $this->sales->create($this->admin, $this->data($this->car(), ['paid' => '3000']));
        $this->cashbox->close($this->admin, '3000');

        $this->expectException(BusinessRuleException::class);
        $this->sales->cancel($this->admin, $sale, 'سبب');
    }

    public function test_sale_entries_cannot_be_reversed_from_accounting_screen(): void
    {
        $sale = $this->sales->create($this->admin, $this->data($this->car()));

        $this->expectException(BusinessRuleException::class);
        app(JournalService::class)->reverse($sale->saleEntry, 'محاولة مباشرة', $this->admin);
    }

    public function test_purchase_entry_of_sold_car_cannot_be_reversed(): void
    {
        $car = $this->car();
        $this->sales->create($this->admin, $this->data($car));

        $this->expectException(BusinessRuleException::class);
        app(JournalService::class)->reverse($car->fresh()->purchaseEntry, 'محاولة', $this->admin);
    }

    public function test_update_buyer_data(): void
    {
        $sale = $this->sales->create($this->admin, $this->data($this->car()));

        $updated = $this->sales->updateBuyer($this->admin, $sale, [
            'buyer_name' => 'محمد', 'buyer_phone' => '733', 'buyer_id_number' => '', 'buyer_address' => 'صنعاء', 'notes' => '',
        ]);

        $this->assertSame('محمد', $updated->buyer_name);
        $this->assertNull($updated->buyer_id_number);
    }

    public function test_visibility_scope_limits_employee_to_own_sales(): void
    {
        $seller = User::factory()->create();
        $seller->assignRole('مبيعات');

        $this->sales->create($seller, $this->data($this->car('A1'), ['price' => '13000']));
        $this->sales->create($this->admin, $this->data($this->car('A2')));

        $this->assertSame(1, Sale::visibleTo($seller)->count());
        $this->assertSame(2, Sale::visibleTo($this->admin)->count());
    }
}

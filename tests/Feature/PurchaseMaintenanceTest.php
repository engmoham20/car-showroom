<?php

namespace Tests\Feature;

use App\Enums\CarStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Brand;
use App\Models\Car;
use App\Models\CarModel;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Models\MaintenanceRecord;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CarService;
use App\Services\CashboxService;
use App\Services\JournalService;
use App\Services\LedgerService;
use App\Services\MaintenanceService;
use App\Services\PurchaseService;
use App\Services\SaleService;
use App\Services\SupplierService;
use App\Support\PermissionRegistry;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    private PurchaseService $purchases;

    private MaintenanceService $maintenance;

    private LedgerService $ledger;

    private CashboxService $cashbox;

    private User $admin;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);
        $this->seed(ExpenseCategorySeeder::class);

        $this->purchases = app(PurchaseService::class);
        $this->maintenance = app(MaintenanceService::class);
        $this->ledger = app(LedgerService::class);
        $this->cashbox = app(CashboxService::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole(PermissionRegistry::SUPER_ADMIN);
        $this->supplier = Supplier::create(['name' => 'مورد القطع']);
    }

    private function bal(string $key): int
    {
        return $this->ledger->signedBalanceMinor(FinancialAccount::where('system_key', $key)->firstOrFail());
    }

    private function balCode(string $code): int
    {
        return $this->ledger->signedBalanceMinor(FinancialAccount::where('code', $code)->firstOrFail());
    }

    private function openCash(string $fund = '5000'): void
    {
        $this->cashbox->open($this->admin);
        $this->cashbox->record($this->admin, 'funding', $fund, now()->toDateString(), null, null);
    }

    private function purchaseData(array $override = []): array
    {
        return array_merge([
            'supplier_id' => $this->supplier->id,
            'purchase_date' => now()->toDateString(),
            'category_id' => ExpenseCategory::where('name', 'مشتريات')->firstOrFail()->id,
            'items' => [
                ['description' => 'فلتر زيت', 'quantity' => '2', 'unit_cost' => '50'],
                ['description' => 'زيت محرك', 'quantity' => '1.5', 'unit_cost' => '40'],
                ['description' => '', 'quantity' => '', 'unit_cost' => ''],
            ],
            'discount' => '10',
        ], $override);
    }

    private function car(string $vin = 'M1', string $cost = '1000', ?string $source = 'capital', ?int $supplierId = null): Car
    {
        $brand = Brand::firstOrCreate(['name' => 'تويوتا']);
        $model = CarModel::firstOrCreate(['brand_id' => $brand->id, 'name' => 'كورولا']);

        return app(CarService::class)->create($this->admin, [
            'brand_id' => $brand->id, 'car_model_id' => $model->id, 'year' => '2022', 'vin' => $vin,
            'fuel_type' => 'petrol', 'transmission' => 'automatic', 'condition' => 'used',
            'purchase_price' => $cost, 'extra_costs' => '0', 'sale_price' => '3000', 'is_for_sale' => true, 'is_for_rent' => false,
        ], $cost === '0' ? null : $source, $supplierId);
    }

    public function test_purchase_posts_expense_and_payable(): void
    {
        $p = $this->purchases->create($this->admin, $this->purchaseData());

        $this->assertSame('PUR-000001', $p->purchase_number);
        $this->assertSame('160.00', $p->subtotal);
        $this->assertSame('150.00', $p->total_amount);
        $this->assertSame(2, $p->items()->count());
        $this->assertSame(15000, $this->balCode('5750'));
        $this->assertSame(15000, $this->bal('suppliers_payable'));
        $this->assertSame(15000, $this->supplier->balanceMinor());
        $this->assertTrue($this->ledger->trialBalance()['balanced']);
    }

    public function test_partial_payments_and_overpayment(): void
    {
        $this->openCash();
        $p = $this->purchases->create($this->admin, $this->purchaseData(['paid' => '100', 'method' => 'cash']));

        $this->assertSame('100.00', $p->paid_amount);
        $this->assertSame(5000, $p->remainingMinor());
        $this->assertSame(5000, $this->supplier->balanceMinor());
        $this->assertSame(490000, $this->cashbox->balanceMinor());

        try {
            $this->purchases->pay($this->admin, $p, ['amount' => '50.01', 'method' => 'cash']);
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertTrue(true);
        }

        $this->purchases->pay($this->admin, $p->fresh(), ['amount' => '50', 'method' => 'cash']);

        $this->assertSame(0, $this->bal('suppliers_payable'));
        $this->assertSame(0, $this->supplier->balanceMinor());
        $this->assertTrue($this->ledger->trialBalance()['balanced']);
    }

    public function test_payment_with_invoice_requires_approval_permission(): void
    {
        $clerk = User::factory()->create();
        $clerk->givePermissionTo(['purchases.create']);

        $this->expectException(BusinessRuleException::class);
        $this->purchases->create($clerk, $this->purchaseData(['paid' => '10', 'method' => 'cash']));
    }

    public function test_purchase_validation(): void
    {
        foreach ([
            ['items' => [['description' => '', 'quantity' => '', 'unit_cost' => '']]],
            ['discount' => '160'],
            ['items' => [['description' => 'صنف', 'quantity' => '0', 'unit_cost' => '10']]],
        ] as $bad) {
            try {
                $this->purchases->create($this->admin, $this->purchaseData($bad));
                $this->fail('expected exception');
            } catch (BusinessRuleException $e) {
                $this->assertTrue(true);
            }
        }

        $revenue = FinancialAccount::where('system_key', 'sales_revenue')->firstOrFail();
        $badCategory = ExpenseCategory::create(['name' => 'خطأ', 'account_id' => $revenue->id]);

        $this->expectException(BusinessRuleException::class);
        $this->purchases->create($this->admin, $this->purchaseData(['category_id' => $badCategory->id]));
    }

    public function test_cancel_purchase_rules(): void
    {
        $this->openCash();
        $a = $this->purchases->create($this->admin, $this->purchaseData());
        $this->purchases->cancel($this->admin, $a, 'خطأ');

        $this->assertSame(Purchase::CANCELLED, $a->fresh()->status);
        $this->assertSame(0, $this->bal('suppliers_payable'));
        $this->assertSame(0, $this->supplier->balanceMinor());

        $b = $this->purchases->create($this->admin, $this->purchaseData(['paid' => '20', 'method' => 'cash']));
        try {
            $this->purchases->cancel($this->admin, $b, 'متأخر');
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertTrue(true);
        }

        $this->expectException(BusinessRuleException::class);
        $this->purchases->cancel($this->admin, $a->fresh(), 'مرة ثانية');
    }

    public function test_purchase_entries_cannot_be_reversed_from_accounting(): void
    {
        $p = $this->purchases->create($this->admin, $this->purchaseData());

        $this->expectException(BusinessRuleException::class);
        app(JournalService::class)->reverse(\App\Models\JournalEntry::findOrFail($p->journal_entry_id), 'محاولة', $this->admin);
    }

    public function test_car_bought_on_credit_creates_supplier_liability(): void
    {
        $car = $this->car('C1', '2000', 'payable', $this->supplier->id);

        $p = Purchase::where('car_id', $car->id)->firstOrFail();
        $this->assertSame('car', $p->type);
        $this->assertSame('2000.00', $p->total_amount);
        $this->assertSame(200000, $this->supplier->balanceMinor());

        $this->openCash();
        $this->purchases->pay($this->admin, $p, ['amount' => '500', 'method' => 'cash']);
        $this->assertSame(150000, $this->supplier->balanceMinor());

        // بعد سداد جزء لا يمكن عكس قيد شراء السيارة
        $this->expectException(BusinessRuleException::class);
        app(JournalService::class)->reverse($car->fresh()->purchaseEntry, 'محاولة', $this->admin);
    }

    public function test_credit_car_purchase_requires_supplier_and_reversal_cancels_liability(): void
    {
        try {
            $this->car('C2', '1000', 'payable', null);
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertSame(0, Car::count());
        }

        $car = $this->car('C3', '1000', 'payable', $this->supplier->id);
        app(JournalService::class)->reverse($car->purchaseEntry, 'سعر خاطئ', $this->admin);

        $this->assertSame('cancelled', Purchase::where('car_id', $car->id)->firstOrFail()->status);
        $this->assertSame(0, $this->supplier->balanceMinor());
    }

    public function test_supplier_delete_and_deactivate_rules(): void
    {
        $service = app(SupplierService::class);
        $this->purchases->create($this->admin, $this->purchaseData());

        try {
            $service->delete($this->admin, $this->supplier);
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertTrue(true);
        }

        $this->expectException(BusinessRuleException::class);
        $service->save($this->admin, $this->supplier, ['name' => 'مورد القطع', 'is_active' => false]);
    }

    public function test_maintenance_locks_car_and_release_logic(): void
    {
        $car = $this->car('K1', '0');

        $a = $this->maintenance->create($this->admin, ['car_id' => $car->id, 'type' => 'repair', 'description' => 'عطل']);
        $b = $this->maintenance->create($this->admin, ['car_id' => $car->id, 'type' => 'routine', 'description' => 'دورية']);
        $this->assertSame(CarStatus::Maintenance, $car->fresh()->status);

        $this->maintenance->cancel($this->admin, $a, 'لا حاجة');
        $this->assertSame(CarStatus::Maintenance, $car->fresh()->status);

        $this->maintenance->complete($this->admin, $b, ['cost' => '0']);
        $this->assertSame(CarStatus::Available, $car->fresh()->status);
        $this->assertSame(0, \App\Models\JournalEntry::count());
    }

    public function test_cannot_open_maintenance_for_sold_or_rented_car(): void
    {
        $sold = $this->car('K2', '0');
        $sold->update(['status' => CarStatus::Sold]);

        try {
            $this->maintenance->create($this->admin, ['car_id' => $sold->id, 'type' => 'repair', 'description' => 'س']);
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertTrue(true);
        }

        $rented = $this->car('K3', '0');
        $rented->update(['status' => CarStatus::Rented]);

        $this->expectException(BusinessRuleException::class);
        $this->maintenance->create($this->admin, ['car_id' => $rented->id, 'type' => 'repair', 'description' => 'س']);
    }

    public function test_maintenance_expense_cost_and_payments(): void
    {
        $this->openCash();
        $car = $this->car('K4', '0');
        $r = $this->maintenance->create($this->admin, ['car_id' => $car->id, 'type' => 'repair', 'description' => 'فرامل', 'supplier_id' => $this->supplier->id, 'capitalize' => false]);

        try {
            $this->purchases->pay($this->admin, $r, ['amount' => '10', 'method' => 'cash']);
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertTrue(true);
        }

        $this->maintenance->complete($this->admin, $r, ['cost' => '300']);

        $this->assertSame(30000, $this->balCode('5300'));
        $this->assertSame(30000, $this->bal('suppliers_payable'));
        $this->assertSame('0.00', $car->fresh()->prep_costs);
        $this->assertSame(30000, $this->supplier->balanceMinor());

        $this->purchases->pay($this->admin, $r->fresh(), ['amount' => '300', 'method' => 'cash']);
        $this->assertSame(0, $this->supplier->balanceMinor());
        $this->assertSame(470000, $this->cashbox->balanceMinor());

        $this->expectException(BusinessRuleException::class);
        $this->maintenance->complete($this->admin, $r->fresh(), ['cost' => '1']);
    }

    public function test_capitalized_maintenance_flows_into_cogs_at_sale(): void
    {
        $car = $this->car('K5', '1000');
        $r = $this->maintenance->create($this->admin, ['car_id' => $car->id, 'type' => 'bodywork', 'description' => 'دهان', 'capitalize' => true]);

        $this->maintenance->complete($this->admin, $r, ['cost' => '200']);

        $car = $car->fresh();
        $this->assertSame('200.00', $car->prep_costs);
        $this->assertSame(120000, $this->bal('inventory'));
        $this->assertSame(120000, $car->totalCostMinor());
        $this->assertSame(0, $this->balCode('5300'));

        $sale = app(SaleService::class)->create($this->admin, [
            'car_id' => $car->id, 'buyer_name' => 'م', 'buyer_phone' => '1', 'sale_date' => now()->toDateString(), 'price' => '3000',
        ]);

        $this->assertSame('1200.00', $sale->cost_at_sale);
        $this->assertSame(120000, $this->bal('cogs'));
        $this->assertSame(0, $this->bal('inventory'));
        $this->assertTrue($this->ledger->trialBalance()['balanced']);
    }

    public function test_maintenance_entries_cannot_be_reversed_from_accounting(): void
    {
        $car = $this->car('K6', '0');
        $r = $this->maintenance->create($this->admin, ['car_id' => $car->id, 'type' => 'repair', 'description' => 'س']);
        $this->maintenance->complete($this->admin, $r, ['cost' => '50']);

        $this->expectException(BusinessRuleException::class);
        app(JournalService::class)->reverse(\App\Models\JournalEntry::findOrFail($r->fresh()->journal_entry_id), 'محاولة', $this->admin);
    }

    public function test_maintenance_blocks_sale_while_open(): void
    {
        $car = $this->car('K7', '0');
        $this->maintenance->create($this->admin, ['car_id' => $car->id, 'type' => 'repair', 'description' => 'س']);

        $this->expectException(BusinessRuleException::class);
        app(SaleService::class)->create($this->admin, [
            'car_id' => $car->id, 'buyer_name' => 'م', 'buyer_phone' => '1', 'sale_date' => now()->toDateString(), 'price' => '3000',
        ]);
    }

    public function test_only_open_records_can_be_edited(): void
    {
        $car = $this->car('K8', '0');
        $r = $this->maintenance->create($this->admin, ['car_id' => $car->id, 'type' => 'repair', 'description' => 'س']);
        $this->maintenance->update($this->admin, $r, ['description' => 'وصف جديد', 'maintenance_date' => now()->toDateString()]);
        $this->assertSame('وصف جديد', $r->fresh()->description);

        $this->maintenance->complete($this->admin, $r, ['cost' => '0']);

        $this->expectException(BusinessRuleException::class);
        $this->maintenance->update($this->admin, $r->fresh(), ['description' => 'تعديل بعد الإنجاز']);
    }
}

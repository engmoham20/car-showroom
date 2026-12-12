<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Car;
use App\Models\CarModel;
use App\Models\Employee;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Models\Supplier;
use App\Models\User;
use App\Reports\FilterCatalog;
use App\Reports\FilterSet;
use App\Reports\ReportRegistry;
use App\Reports\ReportResult;
use App\Services\AdjustmentService;
use App\Services\CarService;
use App\Services\CashboxService;
use App\Services\EmployeeService;
use App\Services\ExpenseService;
use App\Services\MaintenanceService;
use App\Services\PayrollService;
use App\Services\PurchaseService;
use App\Services\RentalService;
use App\Services\SaleService;
use App\Support\PermissionRegistry;
use Carbon\Carbon;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mpdf\Mpdf;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Supplier $supplier;

    private Employee $employee;

    private Brand $brand;

    private CarModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);
        $this->seed(ExpenseCategorySeeder::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole(PermissionRegistry::SUPER_ADMIN);
        $this->brand = Brand::create(['name' => 'تويوتا']);
        $this->model = CarModel::create(['brand_id' => $this->brand->id, 'name' => 'كامري']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function car(string $vin, string $cost, ?string $source, ?int $supplierId = null, array $over = []): Car
    {
        return app(CarService::class)->create($this->admin, array_merge([
            'brand_id' => $this->brand->id, 'car_model_id' => $this->model->id, 'year' => '2022', 'vin' => $vin, 'color' => 'أبيض',
            'fuel_type' => 'petrol', 'transmission' => 'automatic', 'condition' => 'used', 'mileage' => '1000',
            'purchase_price' => $cost, 'extra_costs' => '0', 'sale_price' => '8000',
            'rent_daily' => '100', 'rent_weekly' => '600', 'rent_monthly' => '2000', 'rent_deposit' => '300',
            'is_for_sale' => true, 'is_for_rent' => true,
        ], $over), $source, $supplierId);
    }

    /** بيانات تشمل كل الوحدات لتجربة جميع التقارير. */
    private function seedData(): Car
    {
        $cashbox = app(CashboxService::class);
        $cashbox->open($this->admin);
        $cashbox->record($this->admin, 'funding', '20000', now()->toDateString(), null, null);

        $this->supplier = Supplier::create(['name' => 'مورد التقارير']);
        $car1 = $this->car('RP1', '5000', 'capital');
        $car2 = $this->car('RP2', '3000', 'payable', $this->supplier->id);
        $car3 = $this->car('RP3', '4000', 'capital');

        // بيع
        app(SaleService::class)->create($this->admin, [
            'car_id' => $car2->id, 'buyer_name' => 'مشتري', 'buyer_phone' => '777', 'sale_date' => now()->toDateString(),
            'price' => '5000', 'discount' => '0', 'paid' => '3000', 'method' => 'cash',
        ]);

        // تأجير
        $rentals = app(RentalService::class);
        $contract = $rentals->create($this->admin, [
            'car_id' => $car3->id, 'renter_name' => 'مستأجر', 'renter_phone' => '700',
            'start_at' => now()->addHour()->format('Y-m-d H:i'), 'end_at' => now()->addDays(3)->addHour()->format('Y-m-d H:i'),
            'deposit_paid' => '300', 'deposit_method' => 'cash',
        ]);
        $contract = $rentals->handover($this->admin, $contract, ['odometer' => '1000', 'fuel' => 'full']);
        $rentals->addPayment($this->admin, $contract, ['amount' => '100', 'method' => 'cash']);
        $rentals->addCharge($this->admin, $contract->fresh(), ['type' => 'late_fee', 'amount' => '50', 'description' => 'تأخير']);

        // مصروفات
        $cat = ExpenseCategory::where('name', 'كهرباء ومياه')->firstOrFail();
        app(ExpenseService::class)->create($this->admin, ['category_id' => $cat->id, 'amount' => '120', 'description' => 'كهرباء', 'method' => 'cash']);

        // موظف ورواتب
        $employees = app(EmployeeService::class);
        $this->employee = $employees->create($this->admin, [
            'full_name' => 'موظف التقارير', 'base_salary' => '1000', 'pay_method' => 'cash', 'hire_date' => now()->subMonths(3)->toDateString(), 'phone' => '711',
        ]);
        $employees->addAllowance($this->admin, $this->employee, 'سكن', '200');
        $adj = app(AdjustmentService::class);
        $adj->addBonus($this->admin, $this->employee, ['amount' => '100', 'reason' => 'أداء']);
        $adj->addDeduction($this->admin, $this->employee, ['amount' => '30', 'type' => 'absence', 'reason' => 'غياب']);
        $adj->issueAdvance($this->admin, $this->employee, ['amount' => '400', 'installment' => '100', 'method' => 'cash']);
        app(ExpenseService::class)->create($this->admin, [
            'category_id' => ExpenseCategory::where('name', 'مصروفات موظفين')->firstOrFail()->id, 'amount' => '60', 'description' => 'تلفيات',
            'method' => 'cash', 'employee_id' => $this->employee->id, 'deduct_from_salary' => true,
        ]);
        $payroll = app(PayrollService::class);
        $p = $payroll->approve($this->admin, $payroll->generate($this->admin, now()->format('Y-m')));
        $payroll->pay($this->admin, $p->items()->firstOrFail(), ['amount' => '200', 'method' => 'cash']);

        // مشتريات وصيانة
        $cat2 = ExpenseCategory::where('name', 'مشتريات')->firstOrFail();
        $purchase = app(PurchaseService::class)->create($this->admin, [
            'supplier_id' => $this->supplier->id, 'purchase_date' => now()->toDateString(), 'category_id' => $cat2->id,
            'items' => [['description' => 'فلاتر', 'quantity' => '2', 'unit_cost' => '50']], 'discount' => '10',
        ]);
        app(PurchaseService::class)->pay($this->admin, $purchase, ['amount' => '40', 'method' => 'cash']);

        $maint = app(MaintenanceService::class);
        $rec = $maint->create($this->admin, ['car_id' => $car1->id, 'type' => 'repair', 'description' => 'عطل', 'supplier_id' => $this->supplier->id, 'capitalize' => true]);
        $maint->complete($this->admin, $rec, ['cost' => '200']);

        return $car1;
    }

    private function input(array $def): array
    {
        $input = ['range' => 'all', 'as_of' => now()->toDateString()];
        foreach ($def['required'] ?? [] as $r) {
            $input[$r] = match ($r) {
                'supplier_id' => $this->supplier->id,
                'account_id' => FinancialAccount::where('system_key', 'cash')->firstOrFail()->id,
                'hr_employee_id' => $this->employee->id,
            };
        }

        return $input;
    }

    public function test_registry_definitions_are_consistent(): void
    {
        $all = ReportRegistry::all();
        $this->assertGreaterThan(35, count($all));

        foreach ($all as $key => $def) {
            foreach (['title', 'group', 'permission', 'filters', 'handler', 'description'] as $field) {
                $this->assertArrayHasKey($field, $def, "{$key} missing {$field}");
            }
            $this->assertTrue(method_exists(new $def['class'], $def['handler']), "{$key} handler missing");
            $this->assertNotEmpty(ReportRegistry::filterDefinitions($def));
        }
    }

    public function test_every_report_runs_with_real_data_and_all_group_options(): void
    {
        $this->seedData();

        foreach (ReportRegistry::all() as $key => $def) {
            $variants = [[]];
            if (isset($def['filters']['group_by'])) {
                $variants = array_map(fn ($g) => ['group_by' => $g], array_keys($def['filters']['group_by']));
            }

            foreach ($variants as $variant) {
                [$result] = ReportRegistry::run($key, $this->input($def) + $variant, $this->admin);

                $this->assertInstanceOf(ReportResult::class, $result, $key);
                $this->assertNotEmpty($result->columns, $key);
                $keys = array_column($result->columns, 'key');
                foreach ($result->rows as $i => $row) {
                    $this->assertSame([], array_values(array_diff($keys, array_keys($row))), "{$key} row {$i} lacks columns");
                }
            }
        }
    }

    public function test_every_report_also_runs_on_empty_database(): void
    {
        $this->supplier = Supplier::create(['name' => 'س']);
        $this->employee = Employee::create(['employee_number' => 'E1', 'full_name' => 'س', 'created_by' => $this->admin->id]);

        foreach (ReportRegistry::all() as $key => $def) {
            [$result] = ReportRegistry::run($key, $this->input($def), $this->admin);
            $this->assertInstanceOf(ReportResult::class, $result, $key);
        }
    }

    public function test_key_report_numbers_match_the_ledger_and_sources(): void
    {
        $this->seedData();
        $run = fn (string $key, array $extra = []) => ReportRegistry::run($key, ['range' => 'all', 'as_of' => now()->toDateString()] + $extra, $this->admin)[0];

        $sales = $run('sales_detail');
        $this->assertSame(5000.0, $sales->totals['final']);
        $this->assertSame(3000.0, $sales->totals['paid']);
        $this->assertSame(2000.0, $sales->totals['remaining']);

        $sold = $run('cars_sold');
        $this->assertCount(1, $sold->rows);
        $this->assertSame(2000.0, $sold->rows[0]['profit']);

        $month = $run('sales_summary', ['group_by' => 'month']);
        $this->assertCount(1, $month->rows);
        $this->assertSame(5000.0, $month->totals['final']);

        $tb = $run('trial_balance');
        $this->assertSame('متوازن', $tb->summary[0]['value']);

        $bs = $run('balance_sheet');
        $this->assertSame('متوازنة', end($bs->summary)['value']);

        $cash = $run('cashbox_statement');
        $this->assertEqualsWithDelta(app(CashboxService::class)->balanceMinor() / 100, $cash->summary[3]['value'], 0.001);

        $balances = $run('suppliers_balances');
        $this->assertEqualsWithDelta($this->supplier->balanceMinor() / 100, $balances->totals['balance'], 0.001);

        $exp = $run('expenses_summary', ['group_by' => 'category']);
        $this->assertSame(180.0, $exp->totals['amount']);

        $income = $run('income_statement');
        $netRow = collect($income->rows)->first(fn ($r) => in_array($r['name'], ['صافي الربح', 'صافي الخسارة'], true));
        $netSummary = collect($income->summary)->firstWhere('label', 'صافي الربح');
        $this->assertNotNull($netRow);
        $this->assertEqualsWithDelta($netSummary['value'], $netRow['amount'], 0.001);

        $payroll = $run('payroll_report');
        $this->assertCount(1, $payroll->rows);
        $this->assertSame(200.0, $payroll->rows[0]['paid']);

        $rev = $run('rentals_revenue', ['group_by' => 'month']);
        $this->assertSame(350.0, $rev->totals['total']);
    }

    public function test_permissions_and_visibility(): void
    {
        $this->seedData();

        $plain = User::factory()->create();
        try {
            ReportRegistry::run('sales_detail', [], $plain);
            $this->fail('expected 403');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $seller = User::factory()->create();
        $seller->assignRole('مبيعات');
        $seller->givePermissionTo('reports.view');

        $car = $this->car('RP9', '1000', 'capital');
        app(SaleService::class)->create($seller, [
            'car_id' => $car->id, 'buyer_name' => 'زبون', 'buyer_phone' => '1', 'sale_date' => now()->toDateString(), 'price' => '9000',
        ]);

        [$mine] = ReportRegistry::run('sales_detail', ['range' => 'all'], $seller);
        $this->assertCount(1, $mine->rows);

        [$sold] = ReportRegistry::run('cars_sold', ['range' => 'all'], $seller);
        $this->assertArrayNotHasKey('profit', array_flip(array_column($sold->columns, 'key')));

        $accessible = ReportRegistry::accessible($seller);
        $titles = collect($accessible)->flatten(1)->pluck('key');
        $this->assertTrue($titles->contains('sales_detail'));
        $this->assertFalse($titles->contains('payroll_report'));
        $this->assertFalse($titles->contains('income_statement'));
    }

    public function test_salary_columns_hidden_without_payroll_permission(): void
    {
        $this->seedData();
        $hr = User::factory()->create();
        $hr->givePermissionTo(['reports.view', 'employees.view']);

        [$list] = ReportRegistry::run('employees_list', [], $hr);
        $this->assertNotContains('base', array_column($list->columns, 'key'));

        [$full] = ReportRegistry::run('employees_list', [], $this->admin);
        $this->assertContains('base', array_column($full->columns, 'key'));
    }

    public function test_filter_set_ranges(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 15:30:00'));

        $today = FilterSet::make(['range' => 'today']);
        $this->assertSame('2026-12-10', $today->fromDate());
        $this->assertSame('2026-12-10', $today->toDate());

        $month = FilterSet::make(['range' => 'this_month']);
        $this->assertSame('2026-12-01', $month->fromDate());
        $this->assertSame('2026-12-31', $month->toDate());

        $last = FilterSet::make(['range' => 'last_month']);
        $this->assertSame('2026-11-01', $last->fromDate());
        $this->assertSame('2026-11-30', $last->toDate());

        $year = FilterSet::make(['range' => 'this_year']);
        $this->assertSame('2026-01-01', $year->fromDate());
        $this->assertSame('2026-12-31', $year->toDate());

        $custom = FilterSet::make(['range' => 'custom', 'from' => '2026-03-05', 'to' => '2026-03-20']);
        $this->assertSame('2026-03-05', $custom->fromDate());
        $this->assertSame('2026-03-20', $custom->toDate());

        $all = FilterSet::make(['range' => 'all']);
        $this->assertNull($all->fromDate());

        $bad = FilterSet::make(['range' => 'nonsense']);
        $this->assertSame('this_month', $bad->get('range'));

        $week = FilterSet::make(['range' => 'this_week']);
        $this->assertSame('2026-12-05', $week->fromDate());
    }

    public function test_date_filter_limits_results(): void
    {
        $this->seedData();

        [$none] = ReportRegistry::run('sales_detail', ['range' => 'custom', 'from' => '2000-01-01', 'to' => '2000-01-31'], $this->admin);
        $this->assertCount(0, $none->rows);

        [$today] = ReportRegistry::run('sales_detail', ['range' => 'today'], $this->admin);
        $this->assertCount(1, $today->rows);
    }

    public function test_pages_and_exports(): void
    {
        $this->seedData();

        $this->actingAs($this->admin)->get('/reports')->assertOk()->assertSee('تفصيل المبيعات');
        $reportPage = $this->actingAs($this->admin)->get('/reports/sales_detail')->assertOk();
        if (! class_exists(Mpdf::class)) {
            $reportPage->assertDontSee('/reports/sales_detail/pdf', false)->assertSee('تصدير PDF غير متاح');
        }
        $this->actingAs($this->admin)->get('/reports/nonexistent')->assertNotFound();
        $this->actingAs($this->admin)->get('/dashboard')->assertOk()->assertSee('إجمالي السيارات');

        $print = $this->actingAs($this->admin)->get('/reports/sales_detail/print?f[range]=all');
        $print->assertOk()->assertSee('تفصيل المبيعات');

        $excel = $this->actingAs($this->admin)->get('/reports/sales_detail/excel?f[range]=all');
        $excel->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $excel->headers->get('Content-Type'));
        $this->assertSame('PK', substr($excel->getContent(), 0, 2));

        $this->actingAs($this->admin)->get('/reports/supplier_statement/excel')->assertStatus(422);
        $this->actingAs($this->admin)->get('/reports/supplier_statement/print?f[supplier_id]='.$this->supplier->id)->assertOk();

        if (class_exists(Mpdf::class)) {
            $pdf = $this->actingAs($this->admin)->get('/reports/sales_detail/pdf?f[range]=all');
            $pdf->assertOk();
            $this->assertSame('%PDF', substr($pdf->getContent(), 0, 4));
        } else {
            $this->actingAs($this->admin)->get('/reports/sales_detail/pdf?f[range]=all')->assertStatus(503);
        }
    }

    public function test_export_permissions(): void
    {
        $this->seedData();

        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['reports.view', 'sales.view', 'sales.view_all']);

        $this->actingAs($viewer)->get('/reports/sales_detail')->assertOk();
        $this->actingAs($viewer)->get('/reports/sales_detail/excel?f[range]=all')->assertForbidden();
        $this->actingAs($viewer)->get('/reports/sales_detail/pdf?f[range]=all')->assertForbidden();
        $this->actingAs($viewer)->get('/reports/sales_detail/print?f[range]=all')->assertForbidden();
        $this->actingAs($viewer)->get('/reports/payroll_report')->assertForbidden();

        $nobody = User::factory()->create();
        $this->actingAs($nobody)->get('/reports')->assertForbidden();
    }

    public function test_dashboard_for_limited_user(): void
    {
        $this->seedData();
        $seller = User::factory()->create();
        $seller->assignRole('مبيعات');

        $this->actingAs($seller)->get('/dashboard')->assertOk()->assertSee('إجمالي السيارات')->assertDontSee('رواتب مستحقة غير مصروفة');
        $this->assertNotEmpty(FilterCatalog::build('brand_id')['options']);
    }
}

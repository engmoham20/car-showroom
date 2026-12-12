<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Models\User;
use App\Services\CashboxService;
use App\Services\EmployeeService;
use App\Services\ExpenseService;
use App\Services\JournalService;
use App\Services\LedgerService;
use App\Services\PayrollService;
use App\Support\PermissionRegistry;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseServiceTest extends TestCase
{
    use RefreshDatabase;

    private ExpenseService $expenses;

    private LedgerService $ledger;

    private CashboxService $cashbox;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);
        $this->seed(ExpenseCategorySeeder::class);

        $this->expenses = app(ExpenseService::class);
        $this->ledger = app(LedgerService::class);
        $this->cashbox = app(CashboxService::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole(PermissionRegistry::SUPER_ADMIN);
    }

    private function bal(string $code): int
    {
        return $this->ledger->signedBalanceMinor(FinancialAccount::where('code', $code)->firstOrFail());
    }

    private function cat(string $name): ExpenseCategory
    {
        return ExpenseCategory::where('name', $name)->firstOrFail();
    }

    private function openCash(string $fund = '5000'): void
    {
        $this->cashbox->open($this->admin);
        $this->cashbox->record($this->admin, 'funding', $fund, now()->toDateString(), null, null);
    }

    public function test_categories_are_seeded_idempotently(): void
    {
        $count = ExpenseCategory::count();
        $this->seed(ExpenseCategorySeeder::class);

        $this->assertSame($count, ExpenseCategory::count());
        $this->assertSame('5500', $this->cat('كهرباء ومياه')->account->code);
    }

    public function test_cash_expense_hits_category_account_and_cashbox(): void
    {
        $this->openCash();

        $e = $this->expenses->create($this->admin, [
            'category_id' => $this->cat('كهرباء ومياه')->id, 'amount' => '300', 'description' => 'فاتورة الشهر', 'method' => 'cash',
        ]);

        $this->assertSame('EXP-000001', $e->expense_number);
        $this->assertSame(30000, $this->bal('5500'));
        $this->assertSame(470000, $this->cashbox->balanceMinor());
        $this->assertTrue($this->ledger->trialBalance()['balanced']);
    }

    public function test_cash_expense_requires_open_session_and_balance(): void
    {
        try {
            $this->expenses->create($this->admin, ['category_id' => $this->cat('أخرى')->id, 'amount' => '10', 'description' => 'س', 'method' => 'cash']);
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertSame(0, Expense::count());
        }

        $this->openCash('50');

        $this->expectException(BusinessRuleException::class);
        $this->expenses->create($this->admin, ['category_id' => $this->cat('أخرى')->id, 'amount' => '100', 'description' => 'س', 'method' => 'cash']);
    }

    public function test_validation_rules(): void
    {
        foreach ([
            ['amount' => '0', 'description' => 'س', 'method' => 'cash'],
            ['amount' => '10', 'description' => '', 'method' => 'cash'],
            ['amount' => '10', 'description' => 'س', 'method' => 'cheque'],
        ] as $bad) {
            try {
                $this->expenses->create($this->admin, $bad + ['category_id' => $this->cat('أخرى')->id]);
                $this->fail('expected exception');
            } catch (BusinessRuleException $e) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_deduct_from_salary_creates_receivable_and_single_deduction(): void
    {
        $this->openCash();
        $emp = app(EmployeeService::class)->create($this->admin, [
            'full_name' => 'عادل', 'base_salary' => '1000', 'pay_method' => 'cash', 'hire_date' => now()->subMonths(2)->toDateString(),
        ]);

        $e = $this->expenses->create($this->admin, [
            'category_id' => $this->cat('مصروفات موظفين')->id, 'amount' => '200', 'description' => 'إصلاح تلفيات', 'method' => 'cash',
            'employee_id' => $emp->id, 'deduct_from_salary' => true,
        ]);

        $this->assertNotNull($e->deduction_id);
        $this->assertSame(0, $this->bal('5740'));
        $this->assertSame(20000, $this->bal('1250'));
        $deduction = EmployeeDeduction::findOrFail($e->deduction_id);
        $this->assertSame('employee_receivable', $deduction->credit_to);
        $this->assertSame('expense', $deduction->source_type);

        $payroll = app(PayrollService::class);
        $p = $payroll->approve($this->admin, $payroll->generate($this->admin, now()->format('Y-m')));

        $this->assertSame('applied', $deduction->fresh()->status);
        $this->assertSame(80000, $p->items()->firstOrFail()->net === '800.00' ? 80000 : 0);
        $this->assertSame(0, $this->bal('1250'));
        $this->assertSame(100000, $this->bal('5200'));
        $this->assertTrue($this->ledger->trialBalance()['balanced']);
    }

    public function test_deduct_requires_employee_and_permission(): void
    {
        $this->openCash();
        $clerk = User::factory()->create();
        $clerk->givePermissionTo(['expenses.create']);
        $emp = Employee::create(['employee_number' => 'E1', 'full_name' => 'س', 'created_by' => $this->admin->id]);

        try {
            $this->expenses->create($this->admin, ['category_id' => $this->cat('أخرى')->id, 'amount' => '10', 'description' => 'س', 'method' => 'cash', 'deduct_from_salary' => true]);
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertTrue(true);
        }

        $this->expectException(BusinessRuleException::class);
        $this->expenses->create($clerk, ['category_id' => $this->cat('أخرى')->id, 'amount' => '10', 'description' => 'س', 'method' => 'cash', 'employee_id' => $emp->id, 'deduct_from_salary' => true]);
    }

    public function test_void_reverses_entry_and_cancels_pending_deduction(): void
    {
        $this->openCash();
        $emp = app(EmployeeService::class)->create($this->admin, ['full_name' => 'سعد', 'base_salary' => '500', 'pay_method' => 'cash']);
        $plain = $this->expenses->create($this->admin, ['category_id' => $this->cat('ضيافة')->id, 'amount' => '50', 'description' => 'ضيافة', 'method' => 'cash']);
        $ded = $this->expenses->create($this->admin, ['category_id' => $this->cat('أخرى')->id, 'amount' => '70', 'description' => 'س', 'method' => 'cash', 'employee_id' => $emp->id, 'deduct_from_salary' => true]);

        $this->expenses->void($this->admin, $plain, 'خطأ');
        $this->expenses->void($this->admin, $ded, 'خطأ ثان');

        $this->assertSame(Expense::VOIDED, $plain->fresh()->status);
        $this->assertSame(0, $this->bal('5720'));
        $this->assertSame(0, $this->bal('1250'));
        $this->assertSame('cancelled', EmployeeDeduction::findOrFail($ded->deduction_id)->status);
        $this->assertSame(500000, $this->cashbox->balanceMinor());

        $this->expectException(BusinessRuleException::class);
        $this->expenses->void($this->admin, $plain->fresh(), 'مرة ثانية');
    }

    public function test_cannot_void_expense_already_deducted_in_approved_payroll(): void
    {
        $this->openCash();
        $emp = app(EmployeeService::class)->create($this->admin, ['full_name' => 'نبيل', 'base_salary' => '1000', 'pay_method' => 'cash', 'hire_date' => now()->subMonth()->toDateString()]);
        $e = $this->expenses->create($this->admin, ['category_id' => $this->cat('أخرى')->id, 'amount' => '100', 'description' => 'س', 'method' => 'cash', 'employee_id' => $emp->id, 'deduct_from_salary' => true]);
        $payroll = app(PayrollService::class);
        $payroll->approve($this->admin, $payroll->generate($this->admin, now()->format('Y-m')));

        $this->expectException(BusinessRuleException::class);
        $this->expenses->void($this->admin, $e, 'متأخر');
    }

    public function test_expense_entries_cannot_be_reversed_from_accounting(): void
    {
        $this->openCash();
        $e = $this->expenses->create($this->admin, ['category_id' => $this->cat('أخرى')->id, 'amount' => '10', 'description' => 'س', 'method' => 'cash']);

        $this->expectException(BusinessRuleException::class);
        app(JournalService::class)->reverse(\App\Models\JournalEntry::findOrFail($e->journal_entry_id), 'محاولة', $this->admin);
    }

    public function test_category_rules(): void
    {
        $revenue = FinancialAccount::where('system_key', 'sales_revenue')->firstOrFail();

        try {
            $this->expenses->saveCategory($this->admin, null, 'تصنيف خاطئ', $revenue->id);
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertTrue(true);
        }

        $used = $this->cat('أخرى');
        $this->openCash();
        $this->expenses->create($this->admin, ['category_id' => $used->id, 'amount' => '10', 'description' => 'س', 'method' => 'cash']);

        $this->expectException(BusinessRuleException::class);
        $this->expenses->deleteCategory($this->admin, $used);
    }

    public function test_visibility_scope(): void
    {
        $this->openCash();
        $clerk = User::factory()->create();
        $clerk->givePermissionTo(['expenses.view', 'expenses.create']);

        $this->expenses->create($clerk, ['category_id' => $this->cat('أخرى')->id, 'amount' => '10', 'description' => 'س', 'method' => 'cash']);
        $this->expenses->create($this->admin, ['category_id' => $this->cat('أخرى')->id, 'amount' => '10', 'description' => 'ص', 'method' => 'cash']);

        $this->assertSame(1, Expense::visibleTo($clerk)->count());
        $this->assertSame(2, Expense::visibleTo($this->admin)->count());
    }
}

<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeBonus;
use App\Models\EmployeeDeduction;
use App\Models\FinancialAccount;
use App\Models\Payroll;
use App\Models\User;
use App\Services\AdjustmentService;
use App\Services\CashboxService;
use App\Services\EmployeeService;
use App\Services\JournalService;
use App\Services\LedgerService;
use App\Services\PayrollService;
use App\Support\PermissionRegistry;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollServiceTest extends TestCase
{
    use RefreshDatabase;

    private EmployeeService $employees;

    private AdjustmentService $adjustments;

    private PayrollService $payroll;

    private LedgerService $ledger;

    private CashboxService $cashbox;

    private User $admin;

    private string $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);

        $this->employees = app(EmployeeService::class);
        $this->adjustments = app(AdjustmentService::class);
        $this->payroll = app(PayrollService::class);
        $this->ledger = app(LedgerService::class);
        $this->cashbox = app(CashboxService::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole(PermissionRegistry::SUPER_ADMIN);
        $this->period = now()->format('Y-m');
    }

    private function acc(string $key): FinancialAccount
    {
        return FinancialAccount::where('system_key', $key)->firstOrFail();
    }

    private function bal(string $key): int
    {
        return $this->ledger->signedBalanceMinor($this->acc($key));
    }

    private function openCash(string $fund = '10000'): void
    {
        $this->cashbox->open($this->admin);
        $this->cashbox->record($this->admin, 'funding', $fund, now()->toDateString(), null, null);
    }

    private function employee(string $name = 'خالد', string $salary = '1000', array $override = []): Employee
    {
        return $this->employees->create($this->admin, array_merge([
            'full_name' => $name, 'base_salary' => $salary, 'pay_method' => 'cash',
            'hire_date' => now()->subMonths(3)->toDateString(), 'status' => 'active', 'employment_type' => 'full_time',
        ], $override));
    }

    /** موظف: راتب 1000 + بدل 200 + مكافأة 100 − خصم 50 − قسط سلفة 100 = صافي 1150. */
    private function scenario(): Employee
    {
        $this->openCash();
        $e = $this->employee();
        $this->employees->addAllowance($this->admin, $e, 'سكن', '200');
        $this->adjustments->addBonus($this->admin, $e, ['amount' => '100', 'reason' => 'أداء']);
        $this->adjustments->addDeduction($this->admin, $e, ['amount' => '50', 'type' => 'absence', 'reason' => 'غياب يوم']);
        $this->adjustments->issueAdvance($this->admin, $e, ['amount' => '500', 'installment' => '100', 'method' => 'cash']);

        return $e;
    }

    public function test_employee_create_numbers_and_salary_permission(): void
    {
        $e = $this->employee();
        $this->assertSame('EMP-0001', $e->employee_number);
        $this->assertSame('1000.00', $e->base_salary);

        $hr = User::factory()->create();
        $hr->givePermissionTo(['employees.create', 'employees.edit']);

        try {
            $this->employees->create($hr, ['full_name' => 'سامي', 'base_salary' => '500', 'pay_method' => 'cash']);
            $this->fail('expected exception');
        } catch (BusinessRuleException $ex) {
            $this->assertTrue(true);
        }

        $noSalary = $this->employees->create($hr, ['full_name' => 'سامي']);
        $this->assertSame('0.00', $noSalary->base_salary);

        $this->expectException(BusinessRuleException::class);
        $this->employees->update($hr, $e, ['full_name' => 'خالد', 'base_salary' => '2000', 'pay_method' => 'cash']);
    }

    public function test_user_can_be_linked_to_one_employee_only(): void
    {
        $u = User::factory()->create();
        $this->employee('أ', '100', ['user_id' => $u->id]);

        $this->expectException(BusinessRuleException::class);
        $this->employee('ب', '100', ['user_id' => $u->id]);
    }

    public function test_generate_draft_computes_components(): void
    {
        $e = $this->scenario();

        $p = $this->payroll->generate($this->admin, $this->period);
        $item = $p->items()->firstOrFail();

        $this->assertSame(Payroll::DRAFT, $p->status);
        $this->assertSame('1000.00', $item->base_salary);
        $this->assertSame('200.00', $item->allowances_total);
        $this->assertSame('100.00', $item->bonuses_total);
        $this->assertSame('1300.00', $item->gross);
        $this->assertSame('50.00', $item->deductions_expense);
        $this->assertSame('100.00', $item->advances_total);
        $this->assertSame('1150.00', $item->net);
        $this->assertSame('1150.00', $p->total_net);

        // المسودة لا تقفل شيئاً ولا تسجل قيوداً
        $this->assertSame(0, $this->bal('payroll_payable'));
        $this->assertSame('pending', EmployeeDeduction::firstOrFail()->status);
        $this->assertSame('0.00', EmployeeAdvance::firstOrFail()->repaid_amount);
        $this->assertNotNull($e->id);
    }

    public function test_approve_posts_accrual_and_applies_adjustments_once(): void
    {
        $this->scenario();
        $p = $this->payroll->generate($this->admin, $this->period);

        $p = $this->payroll->approve($this->admin, $p);

        $this->assertSame(Payroll::APPROVED, $p->status);
        $this->assertSame(125000, $this->bal('salaries'));
        $this->assertSame(115000, $this->bal('payroll_payable'));
        $this->assertSame(40000, $this->bal('employee_advances'));
        $this->assertSame('applied', EmployeeDeduction::firstOrFail()->status);
        $this->assertSame('applied', EmployeeBonus::firstOrFail()->status);
        $this->assertSame('100.00', EmployeeAdvance::firstOrFail()->repaid_amount);
        $this->assertTrue($this->ledger->trialBalance()['balanced']);

        $this->expectException(BusinessRuleException::class);
        $this->payroll->generate($this->admin, $this->period);
    }

    public function test_reopen_restores_adjustments_and_reapproval_does_not_double_count(): void
    {
        $this->scenario();
        $p = $this->payroll->approve($this->admin, $this->payroll->generate($this->admin, $this->period));

        $this->payroll->reopen($this->admin, $p);

        $this->assertSame(Payroll::DRAFT, $p->fresh()->status);
        $this->assertSame(0, $this->bal('salaries'));
        $this->assertSame(0, $this->bal('payroll_payable'));
        $this->assertSame(50000, $this->bal('employee_advances'));
        $this->assertSame('pending', EmployeeDeduction::firstOrFail()->status);
        $this->assertSame('0.00', EmployeeAdvance::firstOrFail()->repaid_amount);

        $this->payroll->approve($this->admin, $this->payroll->generate($this->admin, $this->period));

        $this->assertSame(125000, $this->bal('salaries'));
        $this->assertSame('100.00', EmployeeAdvance::firstOrFail()->repaid_amount);
        $this->assertSame(1, EmployeeDeduction::where('status', 'applied')->count());
        $this->assertTrue($this->ledger->trialBalance()['balanced']);
    }

    public function test_salary_payments_partial_and_full(): void
    {
        $this->scenario();
        $p = $this->payroll->approve($this->admin, $this->payroll->generate($this->admin, $this->period));
        $item = $p->items()->firstOrFail();
        $cashBefore = $this->cashbox->balanceMinor();

        $this->payroll->pay($this->admin, $item, ['amount' => '600', 'method' => 'cash']);
        $this->assertSame(55000, $item->fresh()->remainingMinor());

        try {
            $this->payroll->pay($this->admin, $item->fresh(), ['amount' => '550.01', 'method' => 'cash']);
            $this->fail('expected exception');
        } catch (BusinessRuleException $ex) {
            $this->assertTrue(true);
        }

        $this->payroll->pay($this->admin, $item->fresh(), ['amount' => '550', 'method' => 'cash']);

        $this->assertSame(0, $item->fresh()->remainingMinor());
        $this->assertSame(0, $this->bal('payroll_payable'));
        $this->assertSame($cashBefore - 115000, $this->cashbox->balanceMinor());
        $this->assertTrue($this->ledger->trialBalance()['balanced']);
    }

    public function test_cannot_reopen_after_payment_or_pay_before_approval(): void
    {
        $this->scenario();
        $draft = $this->payroll->generate($this->admin, $this->period);
        $item = $draft->items()->firstOrFail();

        try {
            $this->payroll->pay($this->admin, $item, ['amount' => '10', 'method' => 'cash']);
            $this->fail('expected exception');
        } catch (BusinessRuleException $ex) {
            $this->assertTrue(true);
        }

        $approved = $this->payroll->approve($this->admin, $draft);
        $this->payroll->pay($this->admin, $approved->items()->firstOrFail(), ['amount' => '100', 'method' => 'cash']);

        $this->expectException(BusinessRuleException::class);
        $this->payroll->reopen($this->admin, $approved);
    }

    public function test_pay_by_bank_requires_balance(): void
    {
        $this->scenario();
        $approved = $this->payroll->approve($this->admin, $this->payroll->generate($this->admin, $this->period));

        $this->expectException(BusinessRuleException::class);
        $this->payroll->pay($this->admin, $approved->items()->firstOrFail(), ['amount' => '100', 'method' => 'bank']);
    }

    public function test_negative_net_blocks_approval_and_changes_nothing(): void
    {
        $e = $this->employee();
        $this->adjustments->addDeduction($this->admin, $e, ['amount' => '5000', 'type' => 'penalty', 'reason' => 'جزاء كبير']);
        $draft = $this->payroll->generate($this->admin, $this->period);

        try {
            $this->payroll->approve($this->admin, $draft);
            $this->fail('expected exception');
        } catch (BusinessRuleException $ex) {
            $this->assertSame(Payroll::DRAFT, $draft->fresh()->status);
            $this->assertSame('pending', EmployeeDeduction::firstOrFail()->status);
            $this->assertSame(0, $this->bal('salaries'));
        }
        $this->assertTrue(true);
    }

    public function test_receivable_deduction_credits_employee_account(): void
    {
        $e = $this->employee();
        $this->adjustments->addDeduction($this->admin, $e, [
            'amount' => '200', 'type' => 'damage', 'reason' => 'استرداد مصروف', 'credit_to' => 'employee_receivable',
        ]);

        $this->payroll->approve($this->admin, $this->payroll->generate($this->admin, $this->period));

        $this->assertSame(100000, $this->bal('salaries'));
        $this->assertSame(80000, $this->bal('payroll_payable'));
        $this->assertSame(-20000, $this->bal('employee_advances'));
        $this->assertTrue($this->ledger->trialBalance()['balanced']);
    }

    public function test_excluded_employees_and_future_period(): void
    {
        $this->employee('يعمل');
        $terminated = $this->employee('منتهي');
        $this->employees->terminate($this->admin, $terminated, now()->toDateString());
        $this->employee('جديد', '700', ['hire_date' => now()->addMonth()->toDateString()]);

        $p = $this->payroll->generate($this->admin, $this->period);

        $this->assertSame(1, $p->items()->count());

        $this->expectException(BusinessRuleException::class);
        $this->payroll->generate($this->admin, now()->addMonth()->format('Y-m'));
    }

    public function test_invalid_period_is_rejected(): void
    {
        $this->employee();

        $this->expectException(BusinessRuleException::class);
        $this->payroll->generate($this->admin, '2026-13');
    }

    public function test_deduction_rules(): void
    {
        $e = $this->employee();
        $d = $this->adjustments->addDeduction($this->admin, $e, ['amount' => '10', 'type' => 'absence', 'reason' => 'س', 'source_type' => 'expense', 'source_id' => 5]);

        try {
            $this->adjustments->addDeduction($this->admin, $e, ['amount' => '10', 'type' => 'absence', 'reason' => 'س', 'source_type' => 'expense', 'source_id' => 5]);
            $this->fail('expected exception');
        } catch (BusinessRuleException $ex) {
            $this->assertTrue(true);
        }

        $this->adjustments->cancelDeduction($this->admin, $d);
        $this->assertSame('cancelled', $d->fresh()->status);

        $applied = $this->adjustments->addDeduction($this->admin, $e, ['amount' => '10', 'type' => 'absence', 'reason' => 'ص']);
        $this->payroll->approve($this->admin, $this->payroll->generate($this->admin, $this->period));

        $this->expectException(BusinessRuleException::class);
        $this->adjustments->cancelDeduction($this->admin, $applied->fresh());
    }

    public function test_advance_cancel_and_settlement(): void
    {
        $this->openCash();
        $e = $this->employee();
        $cash = $this->cashbox->balanceMinor();

        $a = $this->adjustments->issueAdvance($this->admin, $e, ['amount' => '300', 'installment' => '0', 'method' => 'cash']);
        $this->assertSame($cash - 30000, $this->cashbox->balanceMinor());

        $this->adjustments->cancelAdvance($this->admin, $a, 'خطأ إدخال');
        $this->assertSame('cancelled', $a->fresh()->status);
        $this->assertSame($cash, $this->cashbox->balanceMinor());
        $this->assertSame(0, $this->bal('employee_advances'));

        $b = $this->adjustments->issueAdvance($this->admin, $e, ['amount' => '100', 'installment' => '100', 'method' => 'cash']);
        $this->payroll->approve($this->admin, $this->payroll->generate($this->admin, $this->period));

        $this->assertSame('settled', $b->fresh()->status);

        $this->expectException(BusinessRuleException::class);
        $this->adjustments->cancelAdvance($this->admin, $b->fresh(), 'متأخر');
    }

    public function test_advance_requires_open_cash_session(): void
    {
        $e = $this->employee();

        $this->expectException(BusinessRuleException::class);
        $this->adjustments->issueAdvance($this->admin, $e, ['amount' => '100', 'installment' => '10', 'method' => 'cash']);
    }

    public function test_payroll_entries_cannot_be_reversed_from_accounting(): void
    {
        $this->employee();
        $p = $this->payroll->approve($this->admin, $this->payroll->generate($this->admin, $this->period));

        $this->expectException(BusinessRuleException::class);
        app(JournalService::class)->reverse(\App\Models\JournalEntry::findOrFail($p->journal_entry_id), 'محاولة', $this->admin);
    }

    public function test_archive_only_employees_without_history(): void
    {
        $clean = $this->employee('نظيف');
        $this->employees->archive($this->admin, $clean);
        $this->assertSoftDeleted('employees', ['id' => $clean->id]);

        $used = $this->employee('له سجل');
        $this->adjustments->addBonus($this->admin, $used, ['amount' => '10', 'reason' => 'س']);

        $this->expectException(BusinessRuleException::class);
        $this->employees->archive($this->admin, $used);
    }

    public function test_terminated_employee_cannot_receive_adjustments(): void
    {
        $e = $this->employee();
        $this->employees->terminate($this->admin, $e, now()->toDateString());

        $this->expectException(BusinessRuleException::class);
        $this->adjustments->addBonus($this->admin, $e->fresh(), ['amount' => '10', 'reason' => 'س']);
    }
}

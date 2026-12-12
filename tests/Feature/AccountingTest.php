<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Models\ActivityLog;
use App\Models\FinancialAccount;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\JournalService;
use App\Services\LedgerService;
use App\Support\PermissionRegistry;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use RefreshDatabase;

    private JournalService $journal;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);
        $this->journal = app(JournalService::class);
        $this->user = User::factory()->create();
        $this->user->assignRole(PermissionRegistry::SUPER_ADMIN);
    }

    private function acc(string $key): FinancialAccount
    {
        return FinancialAccount::where('system_key', $key)->firstOrFail();
    }

    private function entry(string $debitKey, string $creditKey, string $amount, bool $manual = false): JournalEntry
    {
        return $this->journal->post([
            'date' => now()->toDateString(),
            'description' => 'test',
            'is_manual' => $manual,
            'lines' => [
                ['account_id' => $this->acc($debitKey)->id, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $this->acc($creditKey)->id, 'debit' => 0, 'credit' => $amount],
            ],
        ], $this->user);
    }

    public function test_chart_of_accounts_is_seeded_idempotently(): void
    {
        $count = FinancialAccount::count();
        $this->seed(ChartOfAccountsSeeder::class);

        $this->assertSame($count, FinancialAccount::count());
        $this->assertSame('1110', $this->acc('cash')->code);
    }

    public function test_balanced_entry_is_posted_with_number(): void
    {
        $e = $this->entry('bank', 'capital', '1000.50');

        $this->assertSame('JE-000001', $e->entry_number);
        $this->assertSame('1000.50', $e->total_amount);
        $this->assertCount(2, $e->lines);
        $this->assertSame('JE-000002', $this->entry('bank', 'capital', '5')->entry_number);
    }

    public function test_unbalanced_entry_is_rejected(): void
    {
        $this->expectException(BusinessRuleException::class);

        $this->journal->post([
            'date' => now()->toDateString(),
            'description' => 'bad',
            'lines' => [
                ['account_id' => $this->acc('bank')->id, 'debit' => 100, 'credit' => 0],
                ['account_id' => $this->acc('capital')->id, 'debit' => 0, 'credit' => 90],
            ],
        ], $this->user);
    }

    public function test_line_with_both_sides_is_rejected(): void
    {
        $this->expectException(BusinessRuleException::class);

        $this->journal->post([
            'date' => now()->toDateString(),
            'description' => 'bad',
            'lines' => [
                ['account_id' => $this->acc('bank')->id, 'debit' => 100, 'credit' => 100],
                ['account_id' => $this->acc('capital')->id, 'debit' => 0, 'credit' => 0],
            ],
        ], $this->user);
    }

    public function test_header_account_cannot_be_posted(): void
    {
        $header = FinancialAccount::where('code', '1000')->firstOrFail();

        $this->expectException(BusinessRuleException::class);

        $this->journal->post([
            'date' => now()->toDateString(),
            'description' => 'bad',
            'lines' => [
                ['account_id' => $header->id, 'debit' => 10, 'credit' => 0],
                ['account_id' => $this->acc('capital')->id, 'debit' => 0, 'credit' => 10],
            ],
        ], $this->user);
    }

    public function test_manual_entry_cannot_touch_cash_account(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->entry('cash', 'capital', '100', true);
    }

    public function test_entry_and_lines_are_immutable(): void
    {
        $e = $this->entry('bank', 'capital', '100');

        $e->description = 'changed';
        $this->assertFalse($e->save());
        $this->assertFalse($e->delete());

        $line = $e->lines->first();
        $line->debit = 999;
        $this->assertFalse($line->save());
        $this->assertFalse($line->delete());

        $this->assertSame('test', $e->fresh()->description);
        $this->assertSame('100.00', $e->fresh()->lines->first()->debit);
    }

    public function test_reversal_offsets_balance_and_marks_original(): void
    {
        $e = $this->entry('bank', 'capital', '700');
        $ledger = app(LedgerService::class);
        $this->assertSame(70000, $ledger->signedBalanceMinor($this->acc('bank')));

        $reversal = $this->journal->reverse($e, 'خطأ إدخال', $this->user);

        $this->assertSame(0, $ledger->signedBalanceMinor($this->acc('bank')));
        $this->assertSame(JournalEntry::STATUS_REVERSED, $e->fresh()->status);
        $this->assertSame($reversal->id, $e->fresh()->reversed_by_id);
        $this->assertSame($e->id, $reversal->reversal_of_id);
        $this->assertTrue(ActivityLog::where('action', 'reverse')->exists());
    }

    public function test_cannot_reverse_twice_or_reverse_a_reversal(): void
    {
        $e = $this->entry('bank', 'capital', '50');
        $reversal = $this->journal->reverse($e, 'سبب', $this->user);

        try {
            $this->journal->reverse($e, 'مرة ثانية', $this->user);
            $this->fail('expected exception');
        } catch (BusinessRuleException $ex) {
            $this->assertTrue(true);
        }

        $this->expectException(BusinessRuleException::class);
        $this->journal->reverse($reversal, 'عكس العكس', $this->user);
    }

    public function test_trial_balance_is_always_balanced(): void
    {
        $this->entry('bank', 'capital', '1000');
        $this->entry('salaries', 'bank', '250.25');
        $e = $this->entry('bank', 'other_income', '40');
        $this->journal->reverse($e, 'تصحيح', $this->user);

        $tb = app(LedgerService::class)->trialBalance();

        $this->assertTrue($tb['balanced']);
        $this->assertGreaterThan(0, $tb['total_debit']);
        $this->assertSame($tb['total_debit'], $tb['total_credit']);
    }

    public function test_liability_and_revenue_balances_use_credit_side(): void
    {
        $this->entry('bank', 'capital', '300');

        $this->assertSame(30000, app(LedgerService::class)->signedBalanceMinor($this->acc('capital')));
        $this->assertSame(30000, app(LedgerService::class)->signedBalanceMinor($this->acc('bank')));
    }
}

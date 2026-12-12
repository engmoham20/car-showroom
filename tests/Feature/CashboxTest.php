<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Models\CashboxSession;
use App\Models\FinancialAccount;
use App\Models\User;
use App\Services\CashboxService;
use App\Services\LedgerService;
use App\Support\PermissionRegistry;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashboxTest extends TestCase
{
    use RefreshDatabase;

    private CashboxService $cashbox;

    private LedgerService $ledger;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);
        $this->cashbox = app(CashboxService::class);
        $this->ledger = app(LedgerService::class);
        $this->user = User::factory()->create();
        $this->user->assignRole(PermissionRegistry::SUPER_ADMIN);
    }

    public function test_admin_can_open_cashbox_page(): void
    {
        $this->actingAs($this->user)
            ->get(route('cashbox.index'))
            ->assertOk();
    }

    private function acc(string $key): FinancialAccount
    {
        return FinancialAccount::where('system_key', $key)->firstOrFail();
    }

    private function today(): string
    {
        return now()->toDateString();
    }

    public function test_cannot_record_without_open_session(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->cashbox->record($this->user, 'funding', '100', $this->today(), null, null);
    }

    public function test_cannot_open_twice(): void
    {
        $this->cashbox->open($this->user);

        $this->expectException(BusinessRuleException::class);
        $this->cashbox->open($this->user);
    }

    public function test_funding_increases_cash_and_capital(): void
    {
        $this->cashbox->open($this->user);
        $this->cashbox->record($this->user, 'funding', '5000', $this->today(), null, 'رصيد مبدئي');

        $this->assertSame(500000, $this->cashbox->balanceMinor());
        $this->assertSame(500000, $this->ledger->signedBalanceMinor($this->acc('capital')));
    }

    public function test_opening_balance_comes_from_ledger(): void
    {
        $this->cashbox->open($this->user);
        $this->cashbox->record($this->user, 'funding', '1200.50', $this->today(), null, null);
        $this->cashbox->close($this->user, '1200.50');

        $session = $this->cashbox->open($this->user);

        $this->assertSame('1200.50', $session->opening_balance);
    }

    public function test_outflow_cannot_exceed_balance(): void
    {
        $this->cashbox->open($this->user);
        $this->cashbox->record($this->user, 'funding', '100', $this->today(), null, null);

        $this->expectException(BusinessRuleException::class);
        $this->cashbox->record($this->user, 'expense', '150', $this->today(), $this->acc('cogs')->id, null);
    }

    public function test_bank_transfer_is_not_income_or_expense(): void
    {
        $this->cashbox->open($this->user);
        $this->cashbox->record($this->user, 'funding', '1000', $this->today(), null, null);
        $this->cashbox->record($this->user, 'deposit_to_bank', '400', $this->today(), $this->acc('bank')->id, null);

        $this->assertSame(60000, $this->cashbox->balanceMinor());
        $this->assertSame(40000, $this->ledger->signedBalanceMinor($this->acc('bank')));

        $tb = $this->ledger->trialBalance();
        foreach ($tb['rows'] as $row) {
            $this->assertNotContains($row['account']->type->value, ['revenue', 'expense']);
        }
    }

    public function test_deposit_requires_valid_bank_account(): void
    {
        $this->cashbox->open($this->user);
        $this->cashbox->record($this->user, 'funding', '1000', $this->today(), null, null);

        $this->expectException(BusinessRuleException::class);
        $this->cashbox->record($this->user, 'deposit_to_bank', '100', $this->today(), $this->acc('capital')->id, null);
    }

    public function test_expense_requires_expense_account(): void
    {
        $this->cashbox->open($this->user);
        $this->cashbox->record($this->user, 'funding', '1000', $this->today(), null, null);

        $this->expectException(BusinessRuleException::class);
        $this->cashbox->record($this->user, 'expense', '100', $this->today(), $this->acc('bank')->id, null);
    }

    public function test_close_with_shortage_posts_to_shortage_account(): void
    {
        $this->cashbox->open($this->user);
        $this->cashbox->record($this->user, 'funding', '1000', $this->today(), null, null);

        $session = $this->cashbox->close($this->user, '950');

        $this->assertSame(CashboxSession::CLOSED, $session->status);
        $this->assertSame('1000.00', $session->expected_balance);
        $this->assertSame('950.00', $session->counted_balance);
        $this->assertSame('-50.00', $session->difference);
        $this->assertSame(95000, $this->cashbox->balanceMinor());
        $this->assertSame(5000, $this->ledger->signedBalanceMinor($this->acc('cash_shortage')));
    }

    public function test_close_with_surplus_posts_to_surplus_account(): void
    {
        $this->cashbox->open($this->user);
        $this->cashbox->record($this->user, 'funding', '1000', $this->today(), null, null);

        $session = $this->cashbox->close($this->user, '1030');

        $this->assertSame('30.00', $session->difference);
        $this->assertSame(103000, $this->cashbox->balanceMinor());
        $this->assertSame(3000, $this->ledger->signedBalanceMinor($this->acc('cash_surplus')));
    }

    public function test_close_without_difference_creates_no_adjustment(): void
    {
        $this->cashbox->open($this->user);
        $this->cashbox->record($this->user, 'funding', '1000', $this->today(), null, null);
        $this->cashbox->close($this->user, '1000');

        $this->assertSame(1, \App\Models\JournalEntry::count());
    }

    public function test_cannot_close_without_open_session(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->cashbox->close($this->user, '0');
    }

    public function test_trial_balance_stays_balanced_after_cashbox_operations(): void
    {
        $this->cashbox->open($this->user);
        $this->cashbox->record($this->user, 'funding', '2000', $this->today(), null, null);
        $this->cashbox->record($this->user, 'other_income', '150.75', $this->today(), null, null);
        $this->cashbox->record($this->user, 'expense', '80', $this->today(), $this->acc('cogs')->id, null);
        $this->cashbox->close($this->user, '2000');

        $this->assertTrue($this->ledger->trialBalance()['balanced']);
    }
}

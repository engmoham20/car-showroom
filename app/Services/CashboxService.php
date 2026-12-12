<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Exceptions\BusinessRuleException;
use App\Models\CashboxSession;
use App\Models\FinancialAccount;
use App\Models\JournalEntry;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * الصندوق هو الحساب النقدي (system_key = cash) في دفتر الأستاذ.
 * لا يوجد جدول حركات منفصل، فلا يمكن تكرار الحركة أو اختلاف الرصيد عن القيود.
 */
class CashboxService
{
    public const TYPES = [
        'funding' => ['label' => 'تمويل الصندوق (رأس مال)', 'direction' => 'in', 'counter' => 'capital'],
        'other_income' => ['label' => 'إيراد آخر', 'direction' => 'in', 'counter' => 'other_income'],
        'withdraw_from_bank' => ['label' => 'سحب من البنك/المحفظة', 'direction' => 'in', 'counter' => 'bank'],
        'deposit_to_bank' => ['label' => 'إيداع في البنك/المحفظة', 'direction' => 'out', 'counter' => 'bank'],
        'expense' => ['label' => 'مصروف نقدي', 'direction' => 'out', 'counter' => 'expense'],
    ];

    public function __construct(private LedgerService $ledger, private JournalService $journal)
    {
    }

    public function cashAccount(): FinancialAccount
    {
        return FinancialAccount::where('system_key', 'cash')->firstOrFail();
    }

    public function currentSession(): ?CashboxSession
    {
        return CashboxSession::where('status', CashboxSession::OPEN)->latest('id')->first();
    }

    public function assertOpen(): CashboxSession
    {
        return $this->currentSession()
            ?? throw new BusinessRuleException('لا توجد جلسة صندوق مفتوحة. افتح الصندوق أولاً.');
    }

    public function balanceMinor(): int
    {
        return $this->ledger->signedBalanceMinor($this->cashAccount());
    }

    /** @return Collection<int, FinancialAccount> */
    public function bankAccounts(): Collection
    {
        return FinancialAccount::whereIn('system_key', ['bank', 'wallet'])->where('is_active', true)->orderBy('code')->get();
    }

    /** @return Collection<int, FinancialAccount> */
    public function expenseAccounts(): Collection
    {
        return FinancialAccount::where('type', AccountType::Expense->value)
            ->where('is_postable', true)->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('system_key')->orWhere('system_key', '!=', 'cash_shortage');
            })
            ->orderBy('code')->get();
    }

    public function open(User $user, ?string $notes = null): CashboxSession
    {
        return DB::transaction(function () use ($user, $notes) {
            $cash = FinancialAccount::where('system_key', 'cash')->lockForUpdate()->firstOrFail();

            if (CashboxSession::where('status', CashboxSession::OPEN)->exists()) {
                throw new BusinessRuleException('الصندوق مفتوح بالفعل.');
            }

            $session = CashboxSession::create([
                'account_id' => $cash->id,
                'opened_by' => $user->id,
                'opened_at' => now(),
                'opening_balance' => Money::fromMinor($this->ledger->signedBalanceMinor($cash)),
                'status' => CashboxSession::OPEN,
                'notes' => $notes ? trim($notes) : null,
            ]);

            ActivityLogger::log('open', 'cashbox', $session, 'فتح الصندوق', null, ['opening_balance' => $session->opening_balance], $user->id);

            return $session;
        });
    }

    public function record(User $user, string $type, string $amount, string $date, ?int $counterId, ?string $description): JournalEntry
    {
        $def = self::TYPES[$type] ?? throw new BusinessRuleException('نوع الحركة غير معروف.');
        $minor = Money::toMinor($amount);

        if ($minor <= 0) {
            throw new BusinessRuleException('المبلغ يجب أن يكون أكبر من صفر.');
        }

        return DB::transaction(function () use ($user, $type, $def, $minor, $date, $counterId, $description) {
            // قفل حساب الصندوق يمنع سباق السحب المتزامن.
            $cash = FinancialAccount::where('system_key', 'cash')->lockForUpdate()->firstOrFail();
            $session = $this->assertOpen();
            $counter = $this->resolveCounter($def['counter'], $counterId);
            $inbound = $def['direction'] === 'in';

            if (! $inbound && $this->ledger->signedBalanceMinor($cash) < $minor) {
                throw new BusinessRuleException('رصيد الصندوق غير كافٍ لإتمام العملية.');
            }

            $amount = Money::fromMinor($minor);
            $lines = [
                ['account_id' => $cash->id, 'debit' => $inbound ? $amount : 0, 'credit' => $inbound ? 0 : $amount],
                ['account_id' => $counter->id, 'debit' => $inbound ? 0 : $amount, 'credit' => $inbound ? $amount : 0],
            ];

            $text = $def['label'].($description !== null && trim($description) !== '' ? ' - '.trim($description) : '');

            return $this->journal->post([
                'date' => $date,
                'description' => $text,
                'lines' => $lines,
                'cashbox_session_id' => $session->id,
                'source_type' => 'cashbox:'.$type,
            ], $user);
        });
    }

    /**
     * قبض نقدي في الصندوق مقابل حساب دائن (مثل ذمم العملاء). يشترط جلسة صندوق مفتوحة.
     */
    public function receiveToCash(
        User $user,
        FinancialAccount $creditAccount,
        string $amount,
        string $date,
        string $description,
        ?string $sourceType = null,
        ?int $sourceId = null,
    ): JournalEntry {
        $minor = Money::toMinor($amount);
        if ($minor <= 0) {
            throw new BusinessRuleException('المبلغ يجب أن يكون أكبر من صفر.');
        }

        return DB::transaction(function () use ($user, $creditAccount, $minor, $date, $description, $sourceType, $sourceId) {
            $cash = FinancialAccount::where('system_key', 'cash')->lockForUpdate()->firstOrFail();
            $session = $this->assertOpen();
            $value = Money::fromMinor($minor);

            return $this->journal->post([
                'date' => $date,
                'description' => $description,
                'lines' => [
                    ['account_id' => $cash->id, 'debit' => $value, 'credit' => 0],
                    ['account_id' => $creditAccount->id, 'debit' => 0, 'credit' => $value],
                ],
                'cashbox_session_id' => $session->id,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
            ], $user);
        });
    }

    /**
     * دفع نقدي من الصندوق مقابل حساب مدين (مثل المخزون). يشترط جلسة مفتوحة ورصيداً كافياً.
     * تستخدمه الوحدات الأخرى (المشتريات، الصيانة...) لضمان مرور كل صرف نقدي من الصندوق.
     */
    public function payFromCash(
        User $user,
        FinancialAccount $debitAccount,
        string $amount,
        string $date,
        string $description,
        ?string $sourceType = null,
        ?int $sourceId = null,
    ): JournalEntry {
        $minor = Money::toMinor($amount);
        if ($minor <= 0) {
            throw new BusinessRuleException('المبلغ يجب أن يكون أكبر من صفر.');
        }

        return DB::transaction(function () use ($user, $debitAccount, $minor, $date, $description, $sourceType, $sourceId) {
            $cash = FinancialAccount::where('system_key', 'cash')->lockForUpdate()->firstOrFail();
            $session = $this->assertOpen();

            if ($this->ledger->signedBalanceMinor($cash) < $minor) {
                throw new BusinessRuleException('رصيد الصندوق غير كافٍ لإتمام العملية.');
            }

            $value = Money::fromMinor($minor);

            return $this->journal->post([
                'date' => $date,
                'description' => $description,
                'lines' => [
                    ['account_id' => $debitAccount->id, 'debit' => $value, 'credit' => 0],
                    ['account_id' => $cash->id, 'debit' => 0, 'credit' => $value],
                ],
                'cashbox_session_id' => $session->id,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
            ], $user);
        });
    }

    public function close(User $user, string $counted, ?string $notes = null): CashboxSession
    {
        $countedMinor = Money::toMinor($counted);
        if ($countedMinor < 0) {
            throw new BusinessRuleException('المبلغ المعدود غير صالح.');
        }

        return DB::transaction(function () use ($user, $countedMinor, $notes) {
            $cash = FinancialAccount::where('system_key', 'cash')->lockForUpdate()->firstOrFail();
            $session = CashboxSession::where('status', CashboxSession::OPEN)->lockForUpdate()->first()
                ?? throw new BusinessRuleException('لا توجد جلسة صندوق مفتوحة.');

            $expected = $this->ledger->signedBalanceMinor($cash);
            $difference = $countedMinor - $expected;

            if ($difference !== 0) {
                $other = FinancialAccount::where('system_key', $difference < 0 ? 'cash_shortage' : 'cash_surplus')->firstOrFail();
                $amount = Money::fromMinor(abs($difference));
                $shortage = $difference < 0;

                $this->journal->post([
                    'date' => now()->toDateString(),
                    'description' => ($shortage ? 'عجز' : 'زيادة').' في الصندوق عند الإغلاق',
                    'lines' => [
                        ['account_id' => $cash->id, 'debit' => $shortage ? 0 : $amount, 'credit' => $shortage ? $amount : 0],
                        ['account_id' => $other->id, 'debit' => $shortage ? $amount : 0, 'credit' => $shortage ? 0 : $amount],
                    ],
                    'cashbox_session_id' => $session->id,
                    'source_type' => 'cashbox:close_difference',
                ], $user);
            }

            $session->update([
                'closed_by' => $user->id,
                'closed_at' => now(),
                'expected_balance' => Money::fromMinor($expected),
                'counted_balance' => Money::fromMinor($countedMinor),
                'difference' => Money::fromMinor($difference),
                'status' => CashboxSession::CLOSED,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : $session->notes,
            ]);

            ActivityLogger::log(
                'close',
                'cashbox',
                $session,
                'إغلاق الصندوق',
                null,
                ['expected' => $session->expected_balance, 'counted' => $session->counted_balance, 'difference' => $session->difference],
                $user->id,
            );

            return $session;
        });
    }

    private function resolveCounter(string $kind, ?int $counterId): FinancialAccount
    {
        if ($kind === 'bank') {
            $account = $counterId ? FinancialAccount::find($counterId) : null;
            if (! $account || ! in_array($account->system_key, ['bank', 'wallet'], true) || ! $account->is_active) {
                throw new BusinessRuleException('اختر حساباً بنكياً أو محفظة صالحة.');
            }

            return $account;
        }

        if ($kind === 'expense') {
            $account = $counterId ? FinancialAccount::find($counterId) : null;
            $valid = $account && $account->type === AccountType::Expense && $account->is_postable && $account->is_active
                && $account->system_key !== 'cash_shortage';
            if (! $valid) {
                throw new BusinessRuleException('اختر حساب مصروف صالحاً.');
            }

            return $account;
        }

        return FinancialAccount::where('system_key', $kind)->firstOrFail();
    }
}

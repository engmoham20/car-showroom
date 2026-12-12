<?php

namespace App\Services;

use App\Models\FinancialAccount;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class LedgerService
{
    /**
     * مجاميع المدين والدائن (بأصغر وحدة) لكل حساب.
     *
     * @return array<int, array{debit:int, credit:int}>
     */
    public function totals(?string $asOf = null): array
    {
        $rows = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->when($asOf, fn ($q) => $q->whereDate('e.entry_date', '<=', $asOf))
            ->groupBy('l.account_id')
            ->selectRaw('l.account_id as account_id, SUM(l.debit) as d, SUM(l.credit) as c')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->account_id] = [
                'debit' => Money::toMinor($row->d),
                'credit' => Money::toMinor($row->c),
            ];
        }

        return $result;
    }

    /** رصيد الحساب بإشارته الطبيعية (مدين للأصول والمصروفات، دائن لغيرها). */
    public function signedBalanceMinor(FinancialAccount $account, ?string $asOf = null): int
    {
        $row = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.account_id', $account->id)
            ->when($asOf, fn ($q) => $q->whereDate('e.entry_date', '<=', $asOf))
            ->selectRaw('COALESCE(SUM(l.debit), 0) as d, COALESCE(SUM(l.credit), 0) as c')
            ->first();

        $debit = Money::toMinor($row->d);
        $credit = Money::toMinor($row->c);

        return $account->type->isDebitNormal() ? $debit - $credit : $credit - $debit;
    }

    /** إجمالي الداخل والخارج على حساب خلال فترة. */
    public function flow(FinancialAccount $account, ?string $from = null, ?string $to = null): array
    {
        $row = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.account_id', $account->id)
            ->when($from, fn ($q) => $q->whereDate('e.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('e.entry_date', '<=', $to))
            ->selectRaw('COALESCE(SUM(l.debit), 0) as d, COALESCE(SUM(l.credit), 0) as c')
            ->first();

        return ['in' => Money::toMinor($row->d), 'out' => Money::toMinor($row->c)];
    }

    /** ميزان المراجعة: صفوف الحسابات ذات الحركة مع المجاميع. */
    public function trialBalance(?string $asOf = null): array
    {
        $totals = $this->totals($asOf);
        $accounts = FinancialAccount::whereIn('id', array_keys($totals))->orderBy('code')->get();

        $rows = [];
        $sumDebit = 0;
        $sumCredit = 0;

        foreach ($accounts as $account) {
            $debit = $totals[$account->id]['debit'];
            $credit = $totals[$account->id]['credit'];
            $net = $debit - $credit;

            $debitBalance = $net > 0 ? $net : 0;
            $creditBalance = $net < 0 ? -$net : 0;

            $sumDebit += $debitBalance;
            $sumCredit += $creditBalance;

            $rows[] = [
                'account' => $account,
                'debit' => $debit,
                'credit' => $credit,
                'debit_balance' => $debitBalance,
                'credit_balance' => $creditBalance,
            ];
        }

        return [
            'rows' => $rows,
            'total_debit' => $sumDebit,
            'total_credit' => $sumCredit,
            'balanced' => $sumDebit === $sumCredit,
        ];
    }
}

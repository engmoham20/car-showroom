<?php

namespace App\Reports;

use App\Models\CashboxSession;
use App\Models\FinancialAccount;
use App\Models\JournalEntry;
use App\Models\RentalContract;
use App\Models\Sale;
use App\Models\MaintenanceRecord;
use App\Models\Purchase;
use App\Models\User;
use App\Services\LedgerService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class FinanceReports extends ReportGroup
{
    private const SOURCES = [
        'sale' => 'مبيعات', 'sale_payment' => 'دفعة بيع', 'rental' => 'تأجير', 'rental_payment' => 'دفعة تأجير', 'rental_deposit' => 'تأمين',
        'rental_charge' => 'رسوم تأجير', 'car' => 'شراء سيارة', 'expense' => 'مصروف', 'purchase' => 'مشتريات', 'purchase_payment' => 'دفعة مورد',
        'maintenance' => 'صيانة', 'maintenance_payment' => 'دفعة صيانة', 'payroll' => 'رواتب', 'payroll_payment' => 'صرف راتب', 'employee_advance' => 'سلفة',
    ];

    public function definitions(): array
    {
        return [
            'cashbox_statement' => [
                'title' => 'كشف حساب الصندوق', 'group' => 'المالية والصندوق', 'permission' => 'cashbox.view',
                'description' => 'حركة الصندوق النقدي بالرصيد الجاري، تفصيلياً أو مجمعاً يومياً أو شهرياً.',
                'filters' => ['range', 'group_by' => ['detail' => 'تفصيلي', 'day' => 'يومي', 'month' => 'شهري']],
                'defaults' => ['range' => 'this_month', 'group_by' => 'detail'], 'handler' => 'cashStatement',
            ],
            'cashbox_sessions' => [
                'title' => 'جلسات الصندوق', 'group' => 'المالية والصندوق', 'permission' => 'cashbox.view',
                'description' => 'فتح وإغلاق الصندوق والعجز والزيادة لكل جلسة.',
                'filters' => ['range', 'status' => ['open' => 'مفتوحة', 'closed' => 'مغلقة']], 'defaults' => ['range' => 'this_month'], 'handler' => 'sessions',
            ],
            'accounts_movement' => [
                'title' => 'حركة الحسابات المالية', 'group' => 'المالية والصندوق', 'permission' => 'accounting.view',
                'description' => 'رصيد أول المدة والحركة ورصيد آخر المدة لكل حساب.',
                'filters' => ['range'], 'defaults' => ['range' => 'this_month'], 'handler' => 'accountsMovement',
            ],
            'trial_balance' => [
                'title' => 'ميزان المراجعة', 'group' => 'المالية والصندوق', 'permission' => 'accounting.view',
                'description' => 'أرصدة الحسابات المدينة والدائنة حتى تاريخ محدد.',
                'filters' => ['as_of'], 'defaults' => [], 'handler' => 'trialBalance',
            ],
            'income_statement' => [
                'title' => 'الأرباح والخسائر', 'group' => 'المالية والصندوق', 'permission' => 'accounting.view',
                'description' => 'الإيرادات وتكلفة المبيعات والمصروفات وصافي الربح للفترة.',
                'filters' => ['range'], 'defaults' => ['range' => 'this_month'], 'handler' => 'incomeStatement',
            ],
            'balance_sheet' => [
                'title' => 'المركز المالي (الميزانية)', 'group' => 'المالية والصندوق', 'permission' => 'accounting.view',
                'description' => 'الأصول والالتزامات وحقوق الملكية حتى تاريخ محدد.',
                'filters' => ['as_of'], 'defaults' => [], 'handler' => 'balanceSheet',
            ],
            'account_ledger' => [
                'title' => 'دفتر أستاذ حساب', 'group' => 'المالية والصندوق', 'permission' => 'accounting.view',
                'description' => 'حركات حساب محدد بالرصيد الجاري.',
                'filters' => ['account_id', 'range'], 'defaults' => ['range' => 'this_month'], 'required' => ['account_id'], 'handler' => 'ledger',
            ],
            'journal_register' => [
                'title' => 'سجل القيود اليومية', 'group' => 'المالية والصندوق', 'permission' => 'accounting.view',
                'description' => 'القيود المرحلة ومصدرها ومنشئها.',
                'filters' => ['range', 'status' => ['posted' => 'مرحّل', 'reversed' => 'معكوس'], 'user_id', 'search'], 'defaults' => ['range' => 'this_month'], 'handler' => 'journal',
            ],
            'receivables' => [
                'title' => 'الذمم المدينة (مستحقات العملاء)', 'group' => 'المالية والصندوق', 'permission' => 'accounting.view',
                'description' => 'المتبقي على المشترين والمستأجرين.',
                'filters' => ['range', 'search'], 'defaults' => ['range' => 'all'], 'handler' => 'receivables',
            ],
            'payables' => [
                'title' => 'الذمم الدائنة (مستحقات الموردين)', 'group' => 'المالية والصندوق', 'permission' => 'accounting.view',
                'description' => 'المتبقي للموردين والورش على فواتير الشراء والصيانة.',
                'filters' => ['range', 'supplier_id'], 'defaults' => ['range' => 'all'], 'handler' => 'payables',
            ],
        ];
    }

    protected function cashStatement(FilterSet $f): ReportResult
    {
        $ledger = app(LedgerService::class);
        $cash = FinancialAccount::where('system_key', 'cash')->first();
        $group = $f->get('group_by', 'detail');

        if (! $cash) {
            return new ReportResult('كشف حساب الصندوق', [$this->col('note', 'ملاحظة')], [['note' => 'حساب الصندوق غير موجود.']]);
        }

        $opening = $f->from ? $ledger->signedBalanceMinor($cash, $f->from->copy()->subDay()->toDateString()) : 0;

        $lines = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->leftJoin('users as u', 'u.id', '=', 'e.created_by')
            ->where('l.account_id', $cash->id)
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('e.entry_date', '>=', $d))
            ->when($f->toDate(), fn ($q, $d) => $q->whereDate('e.entry_date', '<=', $d))
            ->orderBy('e.entry_date')->orderBy('l.id')
            ->select('l.debit', 'l.credit', 'e.entry_date', 'e.entry_number', 'e.description', 'u.name as user_name')->get();

        $balance = $opening;
        $in = 0;
        $out = 0;
        $rows = [];

        if ($group === 'detail') {
            $rows[] = ['date' => $f->fromDate() ?? '', 'number' => '', 'description' => 'رصيد أول المدة', 'receipt' => 0.0, 'payment' => 0.0, 'balance' => $opening / 100, 'user' => '', '_row' => 'section'];
            foreach ($lines as $l) {
                $d = Money::toMinor($l->debit);
                $c = Money::toMinor($l->credit);
                $balance += $d - $c;
                $in += $d;
                $out += $c;
                $rows[] = ['date' => substr((string) $l->entry_date, 0, 10), 'number' => $l->entry_number, 'description' => $l->description, 'receipt' => $d / 100, 'payment' => $c / 100, 'balance' => $balance / 100, 'user' => (string) $l->user_name];
            }
            $columns = [$this->col('date', 'التاريخ'), $this->col('number', 'رقم القيد'), $this->col('description', 'البيان'), $this->col('receipt', 'مقبوضات', 'money'), $this->col('payment', 'مدفوعات', 'money'), $this->col('balance', 'الرصيد', 'money'), $this->col('user', 'المستخدم')];
            $totals = ['description' => 'الإجمالي', 'receipt' => $in / 100, 'payment' => $out / 100, 'balance' => $balance / 100];
            $chart = null;
        } else {
            $grouped = $lines->groupBy(fn ($l) => $group === 'month' ? substr((string) $l->entry_date, 0, 7) : substr((string) $l->entry_date, 0, 10))->sortKeys();
            foreach ($grouped as $label => $items) {
                $d = $items->sum(fn ($l) => Money::toMinor($l->debit));
                $c = $items->sum(fn ($l) => Money::toMinor($l->credit));
                $open = $balance;
                $balance += $d - $c;
                $in += $d;
                $out += $c;
                $rows[] = ['label' => (string) $label, 'opening' => $open / 100, 'receipt' => $d / 100, 'payment' => $c / 100, 'closing' => $balance / 100];
            }
            $columns = [$this->col('label', $group === 'month' ? 'الشهر' : 'اليوم'), $this->col('opening', 'رصيد أول', 'money'), $this->col('receipt', 'مقبوضات', 'money'), $this->col('payment', 'مدفوعات', 'money'), $this->col('closing', 'رصيد آخر', 'money')];
            $totals = ['label' => 'الإجمالي', 'receipt' => $in / 100, 'payment' => $out / 100, 'closing' => $balance / 100];
            $chart = $this->chartFrom($rows, 'label', [['name' => 'مقبوضات', 'key' => 'receipt'], ['name' => 'مدفوعات', 'key' => 'payment']]);
        }

        return new ReportResult('كشف حساب الصندوق', $columns, $rows, $totals, [
            ['label' => 'رصيد أول المدة', 'value' => $opening / 100, 'type' => 'money'], ['label' => 'المقبوضات', 'value' => $in / 100, 'type' => 'money'],
            ['label' => 'المدفوعات', 'value' => $out / 100, 'type' => 'money'], ['label' => 'رصيد آخر المدة', 'value' => $balance / 100, 'type' => 'money'],
        ], $chart);
    }

    protected function sessions(FilterSet $f): ReportResult
    {
        $sessions = CashboxSession::with(['opener', 'closer'])
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('opened_at', '>=', $d))
            ->when($f->toDate(), fn ($q, $d) => $q->whereDate('opened_at', '<=', $d))
            ->when($f->has('status'), fn ($q) => $q->where('status', $f->get('status')))->orderBy('id')->get();

        $rows = $sessions->map(fn ($s) => [
            'opened' => $this->date($s->opened_at, 'Y-m-d H:i'), 'opener' => (string) $s->opener?->name, 'closed' => $this->date($s->closed_at, 'Y-m-d H:i'),
            'closer' => (string) $s->closer?->name, 'opening' => $this->num($s->opening_balance), 'expected' => $s->expected_balance !== null ? $this->num($s->expected_balance) : 0.0,
            'counted' => $s->counted_balance !== null ? $this->num($s->counted_balance) : 0.0, 'difference' => $s->difference !== null ? $this->num($s->difference) : 0.0,
            'status' => $s->status === 'open' ? 'مفتوحة' : 'مغلقة',
        ])->all();

        return new ReportResult(
            'جلسات الصندوق',
            [$this->col('opened', 'الفتح'), $this->col('opener', 'فتحها'), $this->col('closed', 'الإغلاق'), $this->col('closer', 'أغلقها'), $this->col('opening', 'افتتاحي', 'money'), $this->col('expected', 'المتوقع', 'money'), $this->col('counted', 'المعدود', 'money'), $this->col('difference', 'الفرق (عجز/زيادة)', 'money'), $this->col('status', 'الحالة')],
            $rows, $this->totalsFor($rows, ['difference'], 'closer'),
        );
    }

    protected function accountsMovement(FilterSet $f): ReportResult
    {
        $ledger = app(LedgerService::class);
        $before = $f->from ? $ledger->totals($f->from->copy()->subDay()->toDateString()) : [];
        $after = $ledger->totals($f->to ? $f->to->toDateString() : null);

        $rows = [];
        foreach (FinancialAccount::where('is_postable', true)->orderBy('code')->get() as $a) {
            $b = $before[$a->id] ?? ['debit' => 0, 'credit' => 0];
            $t = $after[$a->id] ?? ['debit' => 0, 'credit' => 0];
            $debit = $t['debit'] - $b['debit'];
            $credit = $t['credit'] - $b['credit'];
            $sign = $a->type->isDebitNormal() ? 1 : -1;
            $opening = $sign * ($b['debit'] - $b['credit']);
            $closing = $sign * ($t['debit'] - $t['credit']);

            if ($debit === 0 && $credit === 0 && $opening === 0 && $closing === 0) {
                continue;
            }
            $rows[] = ['code' => $a->code, 'name' => $a->name, 'type' => $a->type->label(), 'opening' => $opening / 100, 'debit' => $debit / 100, 'credit' => $credit / 100, 'closing' => $closing / 100];
        }

        return new ReportResult(
            'حركة الحسابات المالية',
            [$this->col('code', 'الكود'), $this->col('name', 'الحساب'), $this->col('type', 'النوع'), $this->col('opening', 'رصيد أول المدة', 'money'), $this->col('debit', 'مدين', 'money'), $this->col('credit', 'دائن', 'money'), $this->col('closing', 'رصيد آخر المدة', 'money')],
            $rows, $this->totalsFor($rows, ['debit', 'credit'], 'name'), [], null,
            ['الرصيد بالإشارة الطبيعية للحساب (مدين للأصول والمصروفات، دائن لغيرها).'],
        );
    }

    protected function trialBalance(FilterSet $f): ReportResult
    {
        $data = app(LedgerService::class)->trialBalance($f->asOf->toDateString());
        $rows = [];

        foreach ($data['rows'] as $r) {
            $rows[] = [
                'code' => $r['account']->code, 'name' => $r['account']->name, 'debit' => $r['debit'] / 100, 'credit' => $r['credit'] / 100,
                'debit_balance' => $r['debit_balance'] / 100, 'credit_balance' => $r['credit_balance'] / 100,
            ];
        }

        return new ReportResult(
            'ميزان المراجعة حتى '.$f->asOf->format('Y-m-d'),
            [$this->col('code', 'الكود'), $this->col('name', 'الحساب'), $this->col('debit', 'إجمالي المدين', 'money'), $this->col('credit', 'إجمالي الدائن', 'money'), $this->col('debit_balance', 'رصيد مدين', 'money'), $this->col('credit_balance', 'رصيد دائن', 'money')],
            $rows, $this->totalsFor($rows, ['debit', 'credit', 'debit_balance', 'credit_balance'], 'name'),
            [['label' => 'حالة الميزان', 'value' => $data['balanced'] ? 'متوازن' : 'غير متوازن', 'type' => 'text']],
        );
    }

    protected function incomeStatement(FilterSet $f): ReportResult
    {
        $data = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('financial_accounts as a', 'a.id', '=', 'l.account_id')
            ->whereIn('a.type', ['revenue', 'expense'])
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('e.entry_date', '>=', $d))
            ->when($f->toDate(), fn ($q, $d) => $q->whereDate('e.entry_date', '<=', $d))
            ->groupBy('a.id', 'a.code', 'a.name', 'a.type', 'a.system_key')
            ->selectRaw('a.code, a.name, a.type, a.system_key, SUM(l.debit) as d, SUM(l.credit) as c')->orderBy('a.code')->get();

        $revenue = [];
        $cogs = [];
        $expenses = [];
        foreach ($data as $r) {
            $d = Money::toMinor($r->d);
            $c = Money::toMinor($r->c);
            if ($r->type === 'revenue') {
                $revenue[] = [$r->code, $r->name, $c - $d];
            } elseif ($r->system_key === 'cogs') {
                $cogs[] = [$r->code, $r->name, $d - $c];
            } else {
                $expenses[] = [$r->code, $r->name, $d - $c];
            }
        }

        $rows = [];
        $section = function (string $title, array $items) use (&$rows): int {
            $rows[] = ['code' => '', 'name' => $title, 'amount' => 0.0, '_row' => 'section'];
            $sum = 0;
            foreach ($items as [$code, $name, $amount]) {
                $rows[] = ['code' => $code, 'name' => $name, 'amount' => $amount / 100];
                $sum += $amount;
            }

            return $sum;
        };

        $rev = $section('الإيرادات', $revenue);
        $rows[] = ['code' => '', 'name' => 'إجمالي الإيرادات', 'amount' => $rev / 100, '_row' => 'total'];
        $cost = $section('تكلفة المبيعات', $cogs);
        $rows[] = ['code' => '', 'name' => 'إجمالي تكلفة المبيعات', 'amount' => $cost / 100, '_row' => 'total'];
        $gross = $rev - $cost;
        $rows[] = ['code' => '', 'name' => 'مجمل الربح', 'amount' => $gross / 100, '_row' => 'total'];
        $exp = $section('المصروفات التشغيلية', $expenses);
        $rows[] = ['code' => '', 'name' => 'إجمالي المصروفات التشغيلية', 'amount' => $exp / 100, '_row' => 'total'];
        $net = $gross - $exp;
        $rows[] = ['code' => '', 'name' => $net >= 0 ? 'صافي الربح' : 'صافي الخسارة', 'amount' => $net / 100, '_row' => 'total'];

        return new ReportResult(
            'الأرباح والخسائر - '.$f->rangeLabel,
            [$this->col('code', 'الكود'), $this->col('name', 'البند'), $this->col('amount', 'المبلغ', 'money')],
            $rows, [],
            [['label' => 'الإيرادات', 'value' => $rev / 100, 'type' => 'money'], ['label' => 'مجمل الربح', 'value' => $gross / 100, 'type' => 'money'], ['label' => 'المصروفات', 'value' => $exp / 100, 'type' => 'money'], ['label' => 'صافي الربح', 'value' => $net / 100, 'type' => 'money']],
            null,
            ['التأمين المسترد والسلف وتحويلات الأموال بين الصناديق والحسابات ليست إيراداً ولا مصروفاً.'],
        );
    }

    protected function balanceSheet(FilterSet $f): ReportResult
    {
        $asOf = $f->asOf->toDateString();
        $totals = app(LedgerService::class)->totals($asOf);

        $sections = ['asset' => [], 'liability' => [], 'equity' => []];
        $profit = 0;

        foreach (FinancialAccount::where('is_postable', true)->orderBy('code')->get() as $a) {
            $t = $totals[$a->id] ?? ['debit' => 0, 'credit' => 0];
            $net = $t['debit'] - $t['credit'];
            $type = $a->type->value;

            if ($type === 'revenue') {
                $profit += -$net;
            } elseif ($type === 'expense') {
                $profit += -$net;
            } elseif ($net !== 0) {
                $sections[$type][] = [$a->code, $a->name, $type === 'asset' ? $net : -$net];
            }
        }

        $rows = [];
        $put = function (string $title, array $items, ?array $extra = null) use (&$rows): int {
            $rows[] = ['code' => '', 'name' => $title, 'amount' => 0.0, '_row' => 'section'];
            $sum = 0;
            foreach ($items as [$code, $name, $amount]) {
                $rows[] = ['code' => $code, 'name' => $name, 'amount' => $amount / 100];
                $sum += $amount;
            }
            if ($extra) {
                $rows[] = ['code' => '', 'name' => $extra[0], 'amount' => $extra[1] / 100];
                $sum += $extra[1];
            }

            return $sum;
        };

        $assets = $put('الأصول', $sections['asset']);
        $rows[] = ['code' => '', 'name' => 'إجمالي الأصول', 'amount' => $assets / 100, '_row' => 'total'];
        $liab = $put('الالتزامات', $sections['liability']);
        $rows[] = ['code' => '', 'name' => 'إجمالي الالتزامات', 'amount' => $liab / 100, '_row' => 'total'];
        $equity = $put('حقوق الملكية', $sections['equity'], ['أرباح (خسائر) التشغيل حتى التاريخ', $profit]);
        $rows[] = ['code' => '', 'name' => 'إجمالي حقوق الملكية', 'amount' => $equity / 100, '_row' => 'total'];
        $rows[] = ['code' => '', 'name' => 'إجمالي الالتزامات وحقوق الملكية', 'amount' => ($liab + $equity) / 100, '_row' => 'total'];

        return new ReportResult(
            'المركز المالي حتى '.$f->asOf->format('Y-m-d'),
            [$this->col('code', 'الكود'), $this->col('name', 'البند'), $this->col('amount', 'المبلغ', 'money')],
            $rows, [],
            [['label' => 'الأصول', 'value' => $assets / 100, 'type' => 'money'], ['label' => 'الالتزامات', 'value' => $liab / 100, 'type' => 'money'], ['label' => 'حقوق الملكية', 'value' => $equity / 100, 'type' => 'money'], ['label' => 'التوازن', 'value' => $assets === $liab + $equity ? 'متوازنة' : 'غير متوازنة', 'type' => 'text']],
        );
    }

    protected function ledger(FilterSet $f): ReportResult
    {
        $account = FinancialAccount::find((int) $f->get('account_id'));
        if (! $account) {
            return new ReportResult('دفتر أستاذ حساب', [$this->col('note', 'ملاحظة')], [['note' => 'اختر الحساب لعرض دفتر الأستاذ.']]);
        }

        $sign = $account->type->isDebitNormal() ? 1 : -1;
        $opening = $f->from ? app(LedgerService::class)->signedBalanceMinor($account, $f->from->copy()->subDay()->toDateString()) : 0;

        $lines = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.account_id', $account->id)
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('e.entry_date', '>=', $d))
            ->when($f->toDate(), fn ($q, $d) => $q->whereDate('e.entry_date', '<=', $d))
            ->orderBy('e.entry_date')->orderBy('l.id')
            ->select('l.debit', 'l.credit', 'l.description as line_desc', 'e.entry_date', 'e.entry_number', 'e.description')->get();

        $balance = $opening;
        $rows = [['date' => $f->fromDate() ?? '', 'number' => '', 'description' => 'رصيد أول المدة', 'debit' => 0.0, 'credit' => 0.0, 'balance' => $opening / 100, '_row' => 'section']];
        $dSum = 0;
        $cSum = 0;
        foreach ($lines as $l) {
            $d = Money::toMinor($l->debit);
            $c = Money::toMinor($l->credit);
            $balance += $sign * ($d - $c);
            $dSum += $d;
            $cSum += $c;
            $rows[] = ['date' => substr((string) $l->entry_date, 0, 10), 'number' => $l->entry_number, 'description' => trim($l->description.' '.($l->line_desc ? '- '.$l->line_desc : '')), 'debit' => $d / 100, 'credit' => $c / 100, 'balance' => $balance / 100];
        }

        return new ReportResult(
            'دفتر أستاذ: '.$account->code.' - '.$account->name,
            [$this->col('date', 'التاريخ'), $this->col('number', 'رقم القيد'), $this->col('description', 'البيان'), $this->col('debit', 'مدين', 'money'), $this->col('credit', 'دائن', 'money'), $this->col('balance', 'الرصيد', 'money')],
            $rows, ['description' => 'الإجمالي', 'debit' => $dSum / 100, 'credit' => $cSum / 100, 'balance' => $balance / 100],
            [['label' => 'رصيد أول المدة', 'value' => $opening / 100, 'type' => 'money'], ['label' => 'رصيد آخر المدة', 'value' => $balance / 100, 'type' => 'money']],
        );
    }

    protected function journal(FilterSet $f): ReportResult
    {
        $term = trim((string) $f->get('search', ''));
        $entries = JournalEntry::with('creator')
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('entry_date', '>=', $d))
            ->when($f->toDate(), fn ($q, $d) => $q->whereDate('entry_date', '<=', $d))
            ->when($f->has('status'), fn ($q) => $q->where('status', $f->get('status')))
            ->when($f->has('user_id'), fn ($q) => $q->where('created_by', (int) $f->get('user_id')))
            ->when($term !== '', fn ($q) => $q->where(function ($q) use ($term) {
                $q->where('entry_number', 'like', "%{$term}%")->orWhere('description', 'like', "%{$term}%");
            }))->orderBy('entry_date')->orderBy('id')->get();

        $rows = $entries->map(fn ($e) => [
            'date' => $this->date($e->entry_date), 'number' => $e->entry_number, 'description' => $e->description, 'amount' => $this->num($e->total_amount),
            'source' => $e->is_manual ? 'قيد يدوي' : (self::SOURCES[explode(':', (string) $e->source_type)[0]] ?? (string) $e->source_type), 'status' => $e->status === 'posted' ? 'مرحّل' : 'معكوس',
            'user' => (string) $e->creator?->name,
        ])->all();

        return new ReportResult(
            'سجل القيود اليومية',
            [$this->col('date', 'التاريخ'), $this->col('number', 'الرقم'), $this->col('description', 'البيان'), $this->col('amount', 'المبلغ', 'money'), $this->col('source', 'المصدر'), $this->col('status', 'الحالة'), $this->col('user', 'المستخدم')],
            $rows, $this->totalsFor($rows, ['amount'], 'description'),
        );
    }

    protected function receivables(FilterSet $f): ReportResult
    {
        $term = trim((string) $f->get('search', ''));
        $rows = [];

        $sales = Sale::where('status', Sale::COMPLETED)->with('car')
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('sale_date', '>=', $d))->when($f->toDate(), fn ($q, $d) => $q->whereDate('sale_date', '<=', $d))
            ->when($term !== '', fn ($q) => $q->where(function ($q) use ($term) {
                $q->where('invoice_number', 'like', "%{$term}%")->orWhere('buyer_name', 'like', "%{$term}%");
            }))->get();
        foreach ($sales as $s) {
            if ($s->remainingMinor() > 0) {
                $rows[] = ['type' => 'بيع سيارة', 'ref' => $s->invoice_number, 'party' => $s->buyer_name, 'phone' => (string) $s->buyer_phone, 'date' => $this->date($s->sale_date),
                    'total' => $this->num($s->final_amount), 'paid' => $this->num($s->paid_amount), 'due' => $s->remainingMinor() / 100, 'age' => (int) $s->sale_date->diffInDays(now())];
            }
        }

        $rentals = RentalContract::whereIn('status', ['active', 'completed'])
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('start_at', '>=', $d))->when($f->toDate(), fn ($q, $d) => $q->whereDate('start_at', '<=', $d))
            ->when($term !== '', fn ($q) => $q->where(function ($q) use ($term) {
                $q->where('contract_number', 'like', "%{$term}%")->orWhere('renter_name', 'like', "%{$term}%");
            }))->get();
        foreach ($rentals as $c) {
            if ($c->balanceDueMinor() > 0) {
                $rows[] = ['type' => 'تأجير', 'ref' => $c->contract_number, 'party' => $c->renter_name, 'phone' => $c->renter_phone, 'date' => $this->date($c->start_at),
                    'total' => $this->num($c->total_amount) + $this->num($c->charges_total), 'paid' => $this->num($c->paid_amount) + $this->num($c->deposit_applied), 'due' => $c->balanceDueMinor() / 100, 'age' => (int) $c->start_at->diffInDays(now())];
            }
        }
        usort($rows, fn ($a, $b) => $b['due'] <=> $a['due']);

        return new ReportResult(
            'الذمم المدينة (مستحقات العملاء)',
            [$this->col('type', 'النوع'), $this->col('ref', 'المرجع'), $this->col('party', 'العميل'), $this->col('phone', 'الهاتف'), $this->col('date', 'التاريخ'), $this->col('total', 'الإجمالي', 'money'), $this->col('paid', 'المسدد', 'money'), $this->col('due', 'المتبقي', 'money'), $this->col('age', 'عمر الدين (يوم)', 'int')],
            $rows, $this->totalsFor($rows, ['total', 'paid', 'due'], 'party'),
            [['label' => 'إجمالي المستحق على العملاء', 'value' => $this->totalsFor($rows, ['due'], 'party')['due'], 'type' => 'money']],
        );
    }

    protected function payables(FilterSet $f): ReportResult
    {
        $rows = [];

        $purchases = Purchase::with('supplier')->where('status', 'open')
            ->when($f->has('supplier_id'), fn ($q) => $q->where('supplier_id', (int) $f->get('supplier_id')))
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('purchase_date', '>=', $d))->when($f->toDate(), fn ($q, $d) => $q->whereDate('purchase_date', '<=', $d))->get();
        foreach ($purchases as $p) {
            if ($p->remainingMinor() > 0) {
                $rows[] = ['supplier' => $p->supplier->name, 'type' => $p->type === 'car' ? 'شراء سيارة' : 'فاتورة شراء', 'ref' => $p->purchase_number, 'date' => $this->date($p->purchase_date),
                    'total' => $this->num($p->total_amount), 'paid' => $this->num($p->paid_amount), 'due' => $p->remainingMinor() / 100];
            }
        }

        $records = MaintenanceRecord::with('supplier')->where('status', 'completed')
            ->when($f->has('supplier_id'), fn ($q) => $q->where('supplier_id', (int) $f->get('supplier_id')))
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('maintenance_date', '>=', $d))->when($f->toDate(), fn ($q, $d) => $q->whereDate('maintenance_date', '<=', $d))->get();
        foreach ($records as $m) {
            if ($m->remainingMinor() > 0) {
                $rows[] = ['supplier' => (string) ($m->supplier?->name ?? $m->workshop_name), 'type' => 'صيانة', 'ref' => $m->record_number, 'date' => $this->date($m->maintenance_date),
                    'total' => $this->num($m->cost), 'paid' => $this->num($m->paid_amount), 'due' => $m->remainingMinor() / 100];
            }
        }
        usort($rows, fn ($a, $b) => strcmp($a['supplier'], $b['supplier']));

        return new ReportResult(
            'الذمم الدائنة (مستحقات الموردين)',
            [$this->col('supplier', 'المورد/الورشة'), $this->col('type', 'النوع'), $this->col('ref', 'المرجع'), $this->col('date', 'التاريخ'), $this->col('total', 'الإجمالي', 'money'), $this->col('paid', 'المسدد', 'money'), $this->col('due', 'المتبقي', 'money')],
            $rows, $this->totalsFor($rows, ['total', 'paid', 'due'], 'supplier'),
        );
    }
}

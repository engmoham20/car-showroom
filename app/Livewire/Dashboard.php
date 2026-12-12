<?php

namespace App\Livewire;

use App\Enums\CarStatus;
use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\FinancialAccount;
use App\Models\JournalEntryLine;
use App\Models\MaintenanceRecord;
use App\Models\PayrollItem;
use App\Models\RentalContract;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Reports\FilterSet;
use App\Services\CashboxService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('لوحة التحكم')]
class Dashboard extends Component
{
    public string $range = 'this_month';

    public string $from = '';

    public string $to = '';

    private function months(): array
    {
        return collect(range(11, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i)->format('Y-m'))->all();
    }

    private function m(mixed $value): int
    {
        return Money::toMinor($value);
    }

    public function render()
    {
        $u = auth()->user();
        $f = FilterSet::make(['range' => $this->range, 'from' => $this->from, 'to' => $this->to], ['range' => 'this_month']);
        $months = $this->months();
        $startMonth = now()->startOfMonth()->subMonths(11)->toDateString();
        $d = ['rangeLabel' => $f->rangeLabel, 'months' => $months];

        $inRange = function ($q, string $col) use ($f) {
            return $q->when($f->fromDate(), fn ($q, $x) => $q->whereDate($col, '>=', $x))->when($f->toDate(), fn ($q, $x) => $q->whereDate($col, '<=', $x));
        };

        // السيارات
        if ($u->can('cars.view')) {
            $d['cars'] = [
                'total' => Car::count(),
                'sale' => Car::where('status', CarStatus::Available->value)->where('is_for_sale', true)->count(),
                'rent' => Car::where('status', CarStatus::Available->value)->where('is_for_rent', true)->count(),
                'rented' => Car::where('status', CarStatus::Rented->value)->count(),
                'maintenance' => Car::where('status', CarStatus::Maintenance->value)->count(),
                'sold_total' => Car::where('status', CarStatus::Sold->value)->count(),
            ];
            $byStatus = Car::query()->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');
            $d['carsChart'] = [
                'labels' => $byStatus->keys()->map(fn ($s) => CarStatus::tryFrom($s)?->label() ?? $s)->values()->all(),
                'series' => [['name' => 'عدد السيارات', 'values' => $byStatus->values()->map(fn ($v) => (float) $v)->all()]],
            ];
        }

        // المبيعات
        if ($u->can('sales.view')) {
            $sales = $inRange(Sale::visibleTo($u)->where('status', Sale::COMPLETED), 'sale_date')->with('car.brand')->get();
            $d['sales'] = [
                'count' => $sales->count(),
                'total' => $sales->sum(fn ($s) => $this->m($s->final_amount)) / 100,
                'receivable' => Sale::visibleTo($u)->where('status', Sale::COMPLETED)->get(['final_amount', 'paid_amount'])
                    ->sum(fn ($s) => $this->m($s->final_amount) - $this->m($s->paid_amount)) / 100,
            ];

            $monthly = Sale::visibleTo($u)->where('status', Sale::COMPLETED)->whereDate('sale_date', '>=', $startMonth)->get(['sale_date', 'final_amount'])
                ->groupBy(fn ($s) => $s->sale_date->format('Y-m'));
            $d['salesChart'] = ['labels' => $months, 'series' => [['name' => 'المبيعات', 'values' => array_map(fn ($mo) => ($monthly[$mo] ?? collect())->sum(fn ($s) => $this->m($s->final_amount)) / 100, $months)]]];

            $byBrand = $sales->groupBy(fn ($s) => $s->car->brand->name)->map(fn ($g) => $g->sum(fn ($s) => $this->m($s->final_amount)) / 100)->sortDesc()->take(8);
            $d['brandChart'] = ['labels' => $byBrand->keys()->all(), 'series' => [['name' => 'المبيعات', 'values' => $byBrand->values()->all()]]];

            $d['latestSales'] = Sale::visibleTo($u)->with('car')->latest('id')->limit(5)->get();
            $d['latestPayments'] = SalePayment::with('sale')->whereHas('sale', fn ($q) => $q->visibleTo($u))->latest('id')->limit(5)->get();
        }

        // التأجير
        if ($u->can('rentals.view')) {
            $contracts = $inRange(RentalContract::visibleTo($u)->whereIn('status', ['active', 'completed'])->whereNotNull('pickup_at'), 'pickup_at')->get();
            $all = RentalContract::visibleTo($u)->whereIn('status', ['active', 'completed'])->get();
            $d['rentals'] = [
                'revenue' => $contracts->sum(fn ($c) => $this->m($c->total_amount) + $this->m($c->charges_total)) / 100,
                'active' => RentalContract::visibleTo($u)->where('status', 'active')->count(),
                'overdue' => RentalContract::visibleTo($u)->where('status', 'active')->where('end_at', '<', now())->count(),
                'receivable' => $all->sum(fn ($c) => max($c->balanceDueMinor(), 0)) / 100,
            ];

            $rm = RentalContract::visibleTo($u)->whereIn('status', ['active', 'completed'])->whereNotNull('pickup_at')->whereDate('pickup_at', '>=', $startMonth)->get()
                ->groupBy(fn ($c) => $c->pickup_at->format('Y-m'));
            $d['rentalsChart'] = ['labels' => $months, 'series' => [['name' => 'إيراد التأجير', 'values' => array_map(fn ($mo) => ($rm[$mo] ?? collect())->sum(fn ($c) => $this->m($c->total_amount) + $this->m($c->charges_total)) / 100, $months)]]];

            $d['latestRentals'] = RentalContract::visibleTo($u)->with('car')->latest('id')->limit(5)->get();
            $d['endingSoon'] = RentalContract::visibleTo($u)->with('car')->where('status', 'active')->where('end_at', '<=', now()->addDays(3))->orderBy('end_at')->limit(5)->get();
        }

        // المصروفات
        if ($u->can('expenses.view')) {
            $d['expenses'] = ['total' => $inRange(Expense::visibleTo($u)->where('status', 'posted'), 'expense_date')->get(['amount'])->sum(fn ($e) => $this->m($e->amount)) / 100];
            $d['latestExpenses'] = Expense::visibleTo($u)->with('category')->latest('id')->limit(5)->get();
        }

        // الأرباح
        if ($u->can('accounting.view')) {
            $range = DB::table('journal_entry_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->join('financial_accounts as a', 'a.id', '=', 'l.account_id')
                ->whereIn('a.type', ['revenue', 'expense'])->whereDate('e.entry_date', '>=', $startMonth)
                ->select('a.type', 'e.entry_date', 'l.debit', 'l.credit')->get();

            $rev = array_fill_keys($months, 0);
            $exp = array_fill_keys($months, 0);
            $revRange = 0;
            $expRange = 0;
            foreach ($range as $r) {
                $mo = substr((string) $r->entry_date, 0, 7);
                $day = substr((string) $r->entry_date, 0, 10);
                $val = $r->type === 'revenue' ? $this->m($r->credit) - $this->m($r->debit) : $this->m($r->debit) - $this->m($r->credit);
                if (isset($rev[$mo])) {
                    if ($r->type === 'revenue') {
                        $rev[$mo] += $val;
                    } else {
                        $exp[$mo] += $val;
                    }
                }
                $inside = (! $f->fromDate() || $day >= $f->fromDate()) && (! $f->toDate() || $day <= $f->toDate());
                if ($inside) {
                    if ($r->type === 'revenue') {
                        $revRange += $val;
                    } else {
                        $expRange += $val;
                    }
                }
            }
            $d['profit'] = ['revenue' => $revRange / 100, 'expenses' => $expRange / 100, 'net' => ($revRange - $expRange) / 100];
            $d['profitChart'] = ['labels' => $months, 'series' => [
                ['name' => 'الإيرادات', 'values' => array_map(fn ($mo) => $rev[$mo] / 100, $months)],
                ['name' => 'المصروفات', 'values' => array_map(fn ($mo) => $exp[$mo] / 100, $months)],
            ]];
        }

        // الصندوق
        if ($u->can('cashbox.view')) {
            $cashbox = app(CashboxService::class);
            $cash = FinancialAccount::where('system_key', 'cash')->first();
            $d['cash'] = ['balance' => $cash ? $cashbox->balanceMinor() / 100 : 0.0, 'open' => $cash ? (bool) $cashbox->currentSession() : false];
            $d['latestCash'] = $cash ? JournalEntryLine::with('entry')->where('account_id', $cash->id)->latest('id')->limit(5)->get() : collect();
        }

        // الموظفون والرواتب
        if ($u->can('employees.view')) {
            $d['employees'] = Employee::whereIn('status', ['active', 'on_leave'])->count();
        }
        if ($u->can('payroll.view')) {
            $due = PayrollItem::whereHas('payroll', fn ($q) => $q->where('status', 'approved'))->with('employee')->get()->filter(fn ($i) => $i->remainingMinor() > 0);
            $d['payrollDue'] = $due->sum(fn ($i) => $i->remainingMinor()) / 100;
            $d['payrollItems'] = $due->take(5);
        }

        if ($u->can('maintenance.view')) {
            $d['openMaintenance'] = MaintenanceRecord::with('car')->where('status', 'open')->orderBy('maintenance_date')->limit(5)->get();
        }
        if ($u->can('activity_logs.view')) {
            $d['activity'] = ActivityLog::with('user')->latest('id')->limit(8)->get();
        }

        return view('livewire.dashboard.index', ['d' => $d, 'ranges' => FilterSet::RANGES]);
    }
}

<?php

namespace App\Reports;

use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use App\Services\SaleService;

class SalesReports extends ReportGroup
{
    public function definitions(): array
    {
        $saleStatus = ['completed' => 'سارية', 'cancelled' => 'ملغاة'];

        return [
            'sales_detail' => [
                'title' => 'تفصيل المبيعات', 'group' => 'المبيعات', 'permission' => 'sales.view',
                'description' => 'كل فواتير البيع مع المشتري والمبالغ والمدفوع والمتبقي وطريقة الدفع.',
                'filters' => ['range', 'user_id', 'brand_id', 'pay_status', 'method', 'status' => $saleStatus, 'search'],
                'defaults' => ['range' => 'this_month'], 'handler' => 'detail',
            ],
            'sales_summary' => [
                'title' => 'ملخص المبيعات', 'group' => 'المبيعات', 'permission' => 'sales.view',
                'description' => 'إجماليات المبيعات مجمعة يومياً أو شهرياً أو حسب الموظف أو الماركة أو طريقة الدفع.',
                'filters' => ['range', 'group_by' => ['day' => 'يومي', 'month' => 'شهري', 'employee' => 'حسب الموظف', 'brand' => 'حسب الماركة', 'method' => 'حسب طريقة الدفع'], 'user_id', 'brand_id'],
                'defaults' => ['range' => 'this_month', 'group_by' => 'day'], 'handler' => 'summary',
            ],
            'sales_profit' => [
                'title' => 'أرباح المبيعات', 'group' => 'المبيعات', 'permission' => 'sales.approve',
                'description' => 'الربح الفعلي لكل عملية بيع = المبلغ النهائي − تكلفة السيارة.',
                'filters' => ['range', 'user_id', 'brand_id', 'search'], 'defaults' => ['range' => 'this_month'], 'handler' => 'profit',
            ],
            'sales_payments' => [
                'title' => 'مقبوضات المبيعات', 'group' => 'المبيعات', 'permission' => 'sales.view',
                'description' => 'الدفعات المستلمة على الفواتير حسب التاريخ وطريقة الدفع.',
                'filters' => ['range', 'method', 'user_id'], 'defaults' => ['range' => 'this_month'], 'handler' => 'payments',
            ],
        ];
    }

    private function salesQuery(FilterSet $f, User $u, bool $activeOnly = false)
    {
        $term = trim((string) $f->get('search', ''));

        return Sale::visibleTo($u)->with(['car.brand', 'car.carModel', 'employee', 'payments'])
            ->when($activeOnly, fn ($q) => $q->where('status', Sale::COMPLETED))
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('sale_date', '>=', $d))
            ->when($f->toDate(), fn ($q, $d) => $q->whereDate('sale_date', '<=', $d))
            ->when($f->has('user_id') && $u->can('sales.view_all'), fn ($q) => $q->where('employee_id', (int) $f->get('user_id')))
            ->when($f->has('brand_id'), fn ($q) => $q->whereHas('car', fn ($c) => $c->where('brand_id', (int) $f->get('brand_id'))))
            ->when(! $activeOnly && $f->has('status'), fn ($q) => $q->where('status', $f->get('status')))
            ->when($f->has('method'), fn ($q) => $q->whereHas('payments', fn ($p) => $p->where('method', $f->get('method'))))
            ->when($f->get('pay_status') === 'unpaid', fn ($q) => $q->where('paid_amount', '<=', 0))
            ->when($f->get('pay_status') === 'partial', fn ($q) => $q->where('paid_amount', '>', 0)->whereColumn('paid_amount', '<', 'final_amount'))
            ->when($f->get('pay_status') === 'paid', fn ($q) => $q->whereColumn('paid_amount', '>=', 'final_amount'))
            ->when($term !== '', fn ($q) => $q->where(function ($q) use ($term) {
                $q->where('invoice_number', 'like', "%{$term}%")->orWhere('buyer_name', 'like', "%{$term}%")->orWhere('buyer_phone', 'like', "%{$term}%")
                    ->orWhereHas('car', fn ($c) => $c->where('internal_number', 'like', "%{$term}%")->orWhere('vin', 'like', "%{$term}%"));
            }))
            ->orderBy('sale_date')->orderBy('id');
    }

    protected function detail(FilterSet $f, User $u): ReportResult
    {
        $sales = $this->salesQuery($f, $u)->get();
        $rows = [];

        foreach ($sales as $s) {
            $rows[] = [
                'date' => $this->date($s->sale_date), 'invoice' => $s->invoice_number,
                'car' => $s->car->internal_number.' - '.$s->car->displayName(), 'buyer' => $s->buyer_name, 'phone' => (string) $s->buyer_phone,
                'list' => $this->num($s->list_price), 'discount' => $this->num($s->discount), 'final' => $this->num($s->final_amount),
                'paid' => $this->num($s->paid_amount), 'remaining' => $s->status === Sale::COMPLETED ? $s->remainingMinor() / 100 : 0.0,
                'methods' => $s->payments->pluck('method')->unique()->map(fn ($m) => SaleService::METHODS[$m] ?? $m)->implode('، '),
                'employee' => (string) $s->employee?->name, 'status' => $s->status === Sale::COMPLETED ? 'سارية' : 'ملغاة',
            ];
        }

        $active = array_values(array_filter($rows, fn ($r) => $r['status'] === 'سارية'));
        $totals = $this->totalsFor($active, ['list', 'discount', 'final', 'paid', 'remaining'], 'car');

        return new ReportResult(
            'تفصيل المبيعات',
            [
                $this->col('date', 'التاريخ'), $this->col('invoice', 'الفاتورة'), $this->col('car', 'السيارة'), $this->col('buyer', 'المشتري'),
                $this->col('phone', 'الهاتف'), $this->col('list', 'السعر', 'money'), $this->col('discount', 'الخصم', 'money'),
                $this->col('final', 'النهائي', 'money'), $this->col('paid', 'المدفوع', 'money'), $this->col('remaining', 'المتبقي', 'money'),
                $this->col('methods', 'طريقة الدفع'), $this->col('employee', 'الموظف'), $this->col('status', 'الحالة'),
            ],
            $rows,
            $totals,
            [
                ['label' => 'عدد الفواتير السارية', 'value' => count($active), 'type' => 'int'],
                ['label' => 'إجمالي المبيعات', 'value' => $totals['final'], 'type' => 'money'],
                ['label' => 'المدفوع', 'value' => $totals['paid'], 'type' => 'money'],
                ['label' => 'المتبقي', 'value' => $totals['remaining'], 'type' => 'money'],
            ],
            null,
            ['الإجماليات تشمل الفواتير السارية فقط؛ الملغاة تظهر للمراجعة.'],
        );
    }

    protected function summary(FilterSet $f, User $u): ReportResult
    {
        $group = $f->get('group_by', 'day');
        $showProfit = $u->can('sales.approve');

        if ($group === 'method') {
            return $this->summaryByMethod($f, $u);
        }

        $sales = $this->salesQuery($f, $u, true)->get();

        $grouped = $sales->groupBy(function ($s) use ($group) {
            return match ($group) {
                'month' => $s->sale_date->format('Y-m'),
                'employee' => (string) ($s->employee?->name ?? '—'),
                'brand' => (string) $s->car->brand->name,
                default => $s->sale_date->format('Y-m-d'),
            };
        })->sortKeys();

        $rows = [];
        foreach ($grouped as $label => $items) {
            $final = $items->sum(fn ($s) => $this->minor($s->final_amount));
            $paid = $items->sum(fn ($s) => $this->minor($s->paid_amount));
            $cost = $items->sum(fn ($s) => $this->minor($s->cost_at_sale));
            $row = [
                'label' => (string) $label, 'count' => $items->count(), 'list' => $items->sum(fn ($s) => $this->minor($s->list_price)) / 100,
                'discount' => $items->sum(fn ($s) => $this->minor($s->discount)) / 100, 'final' => $final / 100,
                'paid' => $paid / 100, 'remaining' => ($final - $paid) / 100,
            ];
            if ($showProfit) {
                $row['cost'] = $cost / 100;
                $row['profit'] = ($final - $cost) / 100;
            }
            $rows[] = $row;
        }

        $labels = ['day' => 'اليوم', 'month' => 'الشهر', 'employee' => 'الموظف', 'brand' => 'الماركة'];
        $money = ['list', 'discount', 'final', 'paid', 'remaining'];
        $columns = [
            $this->col('label', $labels[$group] ?? 'المجموعة'), $this->col('count', 'عدد الفواتير', 'int'), $this->col('list', 'إجمالي الأسعار', 'money'),
            $this->col('discount', 'الخصومات', 'money'), $this->col('final', 'صافي المبيعات', 'money'), $this->col('paid', 'المدفوع', 'money'), $this->col('remaining', 'المتبقي', 'money'),
        ];
        if ($showProfit) {
            $columns[] = $this->col('cost', 'تكلفة السيارات المباعة', 'money');
            $columns[] = $this->col('profit', 'الربح', 'money');
            $money = array_merge($money, ['cost', 'profit']);
        }

        $totals = $this->totalsFor($rows, array_merge(['count'], $money), 'label');

        return new ReportResult(
            'ملخص المبيعات - '.($labels[$group] ?? ''), $columns, $rows, $totals,
            [['label' => 'عدد الفواتير', 'value' => (int) $totals['count'], 'type' => 'int'], ['label' => 'صافي المبيعات', 'value' => $totals['final'], 'type' => 'money'], ['label' => 'المدفوع', 'value' => $totals['paid'], 'type' => 'money']],
            $this->chartFrom($rows, 'label', [['name' => 'صافي المبيعات', 'key' => 'final'], ['name' => 'المدفوع', 'key' => 'paid']]),
        );
    }

    private function summaryByMethod(FilterSet $f, User $u): ReportResult
    {
        $payments = SalePayment::whereHas('sale', fn ($q) => $q->visibleTo($u)->where('status', Sale::COMPLETED))
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('payment_date', '>=', $d))
            ->when($f->toDate(), fn ($q, $d) => $q->whereDate('payment_date', '<=', $d))->get();

        $rows = [];
        foreach ($payments->groupBy('method') as $method => $items) {
            $rows[] = ['label' => SaleService::METHODS[$method] ?? $method, 'count' => $items->count(), 'amount' => $items->sum(fn ($p) => $this->minor($p->amount)) / 100];
        }

        return new ReportResult(
            'ملخص المبيعات - حسب طريقة الدفع',
            [$this->col('label', 'طريقة الدفع'), $this->col('count', 'عدد الدفعات', 'int'), $this->col('amount', 'المبلغ المقبوض', 'money')],
            $rows, $this->totalsFor($rows, ['count', 'amount'], 'label'), [], $this->chartFrom($rows, 'label', [['name' => 'المبلغ', 'key' => 'amount']]),
        );
    }

    protected function profit(FilterSet $f, User $u): ReportResult
    {
        $sales = $this->salesQuery($f, $u, true)->get();
        $rows = [];

        foreach ($sales as $s) {
            $final = $this->minor($s->final_amount);
            $cost = $this->minor($s->cost_at_sale);
            $rows[] = [
                'date' => $this->date($s->sale_date), 'invoice' => $s->invoice_number, 'car' => $s->car->internal_number.' - '.$s->car->displayName(),
                'final' => $final / 100, 'cost' => $cost / 100, 'profit' => ($final - $cost) / 100,
                'margin' => $final > 0 ? round(($final - $cost) / $final * 100, 1) : 0.0, 'employee' => (string) $s->employee?->name,
            ];
        }

        $totals = $this->totalsFor($rows, ['final', 'cost', 'profit'], 'car');
        $totals['margin'] = $totals['final'] > 0 ? round($totals['profit'] / $totals['final'] * 100, 1) : 0.0;

        return new ReportResult(
            'أرباح المبيعات',
            [
                $this->col('date', 'التاريخ'), $this->col('invoice', 'الفاتورة'), $this->col('car', 'السيارة'), $this->col('final', 'المبلغ النهائي', 'money'),
                $this->col('cost', 'تكلفة السيارة', 'money'), $this->col('profit', 'الربح', 'money'), $this->col('margin', 'هامش الربح %', 'percent'), $this->col('employee', 'الموظف'),
            ],
            $rows, $totals,
            [['label' => 'إجمالي الربح', 'value' => $totals['profit'], 'type' => 'money'], ['label' => 'هامش الربح', 'value' => $totals['margin'], 'type' => 'percent']],
            null,
            ['الربح قبل المصروفات العامة. المبلغ المقبوض لا يُعدّ ربحاً: الربح = المبلغ النهائي − تكلفة السيارة.'],
        );
    }

    protected function payments(FilterSet $f, User $u): ReportResult
    {
        $payments = SalePayment::with(['sale.car', 'receiver'])
            ->whereHas('sale', fn ($q) => $q->visibleTo($u)->where('status', Sale::COMPLETED))
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('payment_date', '>=', $d))
            ->when($f->toDate(), fn ($q, $d) => $q->whereDate('payment_date', '<=', $d))
            ->when($f->has('method'), fn ($q) => $q->where('method', $f->get('method')))
            ->when($f->has('user_id') && $u->can('sales.view_all'), fn ($q) => $q->where('received_by', (int) $f->get('user_id')))
            ->orderBy('payment_date')->orderBy('id')->get();

        $rows = $payments->map(fn ($p) => [
            'date' => $this->date($p->payment_date), 'invoice' => $p->sale->invoice_number, 'buyer' => $p->sale->buyer_name,
            'car' => $p->sale->car->internal_number, 'amount' => $this->num($p->amount),
            'method' => SaleService::METHODS[$p->method] ?? $p->method, 'receiver' => (string) $p->receiver?->name, 'notes' => (string) $p->notes,
        ])->all();

        return new ReportResult(
            'مقبوضات المبيعات',
            [
                $this->col('date', 'التاريخ'), $this->col('invoice', 'الفاتورة'), $this->col('buyer', 'المشتري'), $this->col('car', 'السيارة'),
                $this->col('amount', 'المبلغ', 'money'), $this->col('method', 'الطريقة'), $this->col('receiver', 'المستلم'), $this->col('notes', 'ملاحظات'),
            ],
            $rows, $this->totalsFor($rows, ['amount'], 'buyer'),
        );
    }
}

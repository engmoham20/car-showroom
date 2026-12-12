<?php

namespace App\Reports;

use App\Models\Expense;
use App\Models\MaintenanceRecord;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\MoneyMovement;

class PurchaseReports extends ReportGroup
{
    public function definitions(): array
    {
        $expStatus = ['posted' => 'مسجل', 'voided' => 'ملغى'];

        return [
            'purchases_detail' => [
                'title' => 'تفصيل المشتريات', 'group' => 'المشتريات والموردون', 'permission' => 'purchases.view',
                'description' => 'فواتير الشراء بالمورد والإجمالي والمدفوع والمتبقي.',
                'filters' => ['range', 'supplier_id', 'status' => ['open' => 'سارية', 'cancelled' => 'ملغاة'], 'pay_status', 'search'],
                'defaults' => ['range' => 'this_month'], 'handler' => 'purchases',
            ],
            'purchases_by_supplier' => [
                'title' => 'المشتريات حسب المورد', 'group' => 'المشتريات والموردون', 'permission' => 'purchases.view',
                'description' => 'إجمالي مشتريات كل مورد والمدفوع والمتبقي.',
                'filters' => ['range', 'supplier_id'], 'defaults' => ['range' => 'this_year'], 'handler' => 'bySupplier',
            ],
            'suppliers_balances' => [
                'title' => 'أرصدة الموردين', 'group' => 'المشتريات والموردون', 'permission' => 'suppliers.view',
                'description' => 'المستحق لكل مورد (مشتريات وصيانة).', 'filters' => ['supplier_id'], 'defaults' => [], 'handler' => 'balances',
            ],
            'supplier_statement' => [
                'title' => 'كشف حساب مورد', 'group' => 'المشتريات والموردون', 'permission' => 'suppliers.view',
                'description' => 'حركات مورد محدد (فواتير وصيانة ودفعات) بالرصيد الجاري.',
                'filters' => ['supplier_id', 'range'], 'defaults' => ['range' => 'all'], 'required' => ['supplier_id'], 'handler' => 'statement',
            ],
            'maintenance_detail' => [
                'title' => 'تفصيل الصيانة', 'group' => 'الصيانة', 'permission' => 'maintenance.view',
                'description' => 'سجلات الصيانة بالسيارة والورشة والتكلفة والحالة.',
                'filters' => ['range', 'car_id', 'brand_id', 'supplier_id', 'type' => MaintenanceRecord::TYPES, 'status' => ['open' => 'مفتوح', 'completed' => 'منجز', 'cancelled' => 'ملغى']],
                'defaults' => ['range' => 'this_year'], 'handler' => 'maintenance',
            ],
            'maintenance_by_car' => [
                'title' => 'تكاليف الصيانة حسب السيارة', 'group' => 'الصيانة', 'permission' => 'maintenance.view',
                'description' => 'مجموع تكلفة الصيانة المنجزة لكل سيارة ومعالجتها المحاسبية.',
                'filters' => ['range', 'brand_id'], 'defaults' => ['range' => 'this_year'], 'handler' => 'maintenanceByCar',
            ],
            'expenses_detail' => [
                'title' => 'تفصيل المصروفات', 'group' => 'المصروفات', 'permission' => 'expenses.view',
                'description' => 'كل المصروفات بالتصنيف والموظف والسيارة وطريقة الدفع.',
                'filters' => ['range', 'category_id', 'method', 'hr_employee_id', 'car_id', 'status' => $expStatus, 'search'],
                'defaults' => ['range' => 'this_month'], 'handler' => 'expenses',
            ],
            'expenses_summary' => [
                'title' => 'ملخص المصروفات', 'group' => 'المصروفات', 'permission' => 'expenses.view',
                'description' => 'إجمالي المصروفات يومياً أو شهرياً أو حسب التصنيف أو طريقة الدفع.',
                'filters' => ['range', 'group_by' => ['category' => 'حسب التصنيف', 'day' => 'يومي', 'month' => 'شهري', 'method' => 'حسب طريقة الدفع'], 'category_id'],
                'defaults' => ['range' => 'this_month', 'group_by' => 'category'], 'handler' => 'expensesSummary',
            ],
            'employee_expenses' => [
                'title' => 'مصروفات الموظفين', 'group' => 'المصروفات', 'permission' => 'expenses.view',
                'description' => 'المصروفات المرتبطة بموظفين ومنها الخصومات من الرواتب.',
                'filters' => ['range', 'hr_employee_id', 'category_id'], 'defaults' => ['range' => 'this_month'], 'handler' => 'expenses',
            ],
        ];
    }

    private function payStatus($q, FilterSet $f, string $paid, string $total)
    {
        return $q->when($f->get('pay_status') === 'unpaid', fn ($q) => $q->where($paid, '<=', 0))
            ->when($f->get('pay_status') === 'partial', fn ($q) => $q->where($paid, '>', 0)->whereColumn($paid, '<', $total))
            ->when($f->get('pay_status') === 'paid', fn ($q) => $q->whereColumn($paid, '>=', $total));
    }

    protected function purchases(FilterSet $f): ReportResult
    {
        $term = trim((string) $f->get('search', ''));
        $q = Purchase::with(['supplier', 'car', 'category'])
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('purchase_date', '>=', $d))
            ->when($f->toDate(), fn ($q, $d) => $q->whereDate('purchase_date', '<=', $d))
            ->when($f->has('supplier_id'), fn ($q) => $q->where('supplier_id', (int) $f->get('supplier_id')))
            ->when($f->has('status'), fn ($q) => $q->where('status', $f->get('status')))
            ->when($term !== '', fn ($q) => $q->where('purchase_number', 'like', "%{$term}%"));
        $purchases = $this->payStatus($q, $f, 'paid_amount', 'total_amount')->orderBy('purchase_date')->orderBy('id')->get();

        $rows = $purchases->map(fn ($p) => [
            'date' => $this->date($p->purchase_date), 'number' => $p->purchase_number, 'supplier' => $p->supplier->name,
            'type' => $p->type === 'car' ? 'سيارة '.$p->car?->internal_number : ($p->category?->name ?? 'مستلزمات'),
            'total' => $this->num($p->total_amount), 'paid' => $this->num($p->paid_amount),
            'remaining' => $p->status === 'open' ? $p->remainingMinor() / 100 : 0.0, 'status' => $p->status === 'open' ? 'سارية' : 'ملغاة',
        ])->all();

        $valid = array_values(array_filter($rows, fn ($r) => $r['status'] === 'سارية'));
        $totals = $this->totalsFor($valid, ['total', 'paid', 'remaining'], 'supplier');

        return new ReportResult(
            'تفصيل المشتريات',
            [$this->col('date', 'التاريخ'), $this->col('number', 'الفاتورة'), $this->col('supplier', 'المورد'), $this->col('type', 'النوع'), $this->col('total', 'الإجمالي', 'money'), $this->col('paid', 'المدفوع', 'money'), $this->col('remaining', 'المتبقي', 'money'), $this->col('status', 'الحالة')],
            $rows, $totals,
            [['label' => 'عدد الفواتير', 'value' => count($valid), 'type' => 'int'], ['label' => 'إجمالي المشتريات', 'value' => $totals['total'], 'type' => 'money'], ['label' => 'المتبقي للموردين', 'value' => $totals['remaining'], 'type' => 'money']],
            null, ['الإجماليات تشمل الفواتير السارية فقط.'],
        );
    }

    protected function bySupplier(FilterSet $f): ReportResult
    {
        $purchases = Purchase::with('supplier')->where('status', 'open')
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('purchase_date', '>=', $d))
            ->when($f->toDate(), fn ($q, $d) => $q->whereDate('purchase_date', '<=', $d))
            ->when($f->has('supplier_id'), fn ($q) => $q->where('supplier_id', (int) $f->get('supplier_id')))->get();

        $rows = [];
        foreach ($purchases->groupBy('supplier_id') as $items) {
            $total = $items->sum(fn ($p) => $this->minor($p->total_amount));
            $paid = $items->sum(fn ($p) => $this->minor($p->paid_amount));
            $rows[] = ['supplier' => $items->first()->supplier->name, 'count' => $items->count(), 'total' => $total / 100, 'paid' => $paid / 100, 'remaining' => ($total - $paid) / 100];
        }
        usort($rows, fn ($a, $b) => $b['total'] <=> $a['total']);

        return new ReportResult(
            'المشتريات حسب المورد',
            [$this->col('supplier', 'المورد'), $this->col('count', 'عدد الفواتير', 'int'), $this->col('total', 'الإجمالي', 'money'), $this->col('paid', 'المدفوع', 'money'), $this->col('remaining', 'المتبقي', 'money')],
            $rows, $this->totalsFor($rows, ['count', 'total', 'paid', 'remaining'], 'supplier'), [],
            $this->chartFrom($rows, 'supplier', [['name' => 'الإجمالي', 'key' => 'total'], ['name' => 'المدفوع', 'key' => 'paid']]),
        );
    }

    protected function balances(FilterSet $f): ReportResult
    {
        $suppliers = Supplier::when($f->has('supplier_id'), fn ($q) => $q->where('id', (int) $f->get('supplier_id')))->orderBy('name')->get();
        $rows = [];

        foreach ($suppliers as $s) {
            $p = $s->purchases()->where('status', 'open')->get()->sum(fn ($x) => $this->minor($x->total_amount) - $this->minor($x->paid_amount));
            $m = $s->maintenanceRecords()->where('status', 'completed')->get()->sum(fn ($x) => $this->minor($x->cost) - $this->minor($x->paid_amount));
            $rows[] = ['supplier' => $s->name, 'phone' => (string) $s->phone, 'purchases' => $p / 100, 'maintenance' => $m / 100, 'balance' => ($p + $m) / 100, 'status' => $s->is_active ? 'فعّال' : 'معطل'];
        }

        return new ReportResult(
            'أرصدة الموردين',
            [$this->col('supplier', 'المورد'), $this->col('phone', 'الهاتف'), $this->col('purchases', 'مستحق مشتريات', 'money'), $this->col('maintenance', 'مستحق صيانة', 'money'), $this->col('balance', 'الرصيد المستحق', 'money'), $this->col('status', 'الحالة')],
            $rows, $this->totalsFor($rows, ['purchases', 'maintenance', 'balance'], 'supplier'),
        );
    }

    protected function statement(FilterSet $f): ReportResult
    {
        $supplier = Supplier::find((int) $f->get('supplier_id'));
        if (! $supplier) {
            return new ReportResult('كشف حساب مورد', [$this->col('note', 'ملاحظة')], [['note' => 'اختر المورد لعرض الكشف.']]);
        }

        $events = [];
        foreach ($supplier->purchases()->where('status', 'open')->get() as $p) {
            $events[] = ['date' => $this->date($p->purchase_date), 'type' => $p->type === 'car' ? 'شراء سيارة' : 'فاتورة شراء', 'ref' => $p->purchase_number, 'due' => $this->num($p->total_amount), 'paid' => 0.0];
        }
        foreach ($supplier->maintenanceRecords()->where('status', 'completed')->get() as $m) {
            $events[] = ['date' => $this->date($m->completed_at), 'type' => 'صيانة', 'ref' => $m->record_number, 'due' => $this->num($m->cost), 'paid' => 0.0];
        }
        foreach (SupplierPayment::where('supplier_id', $supplier->id)->get() as $pay) {
            $events[] = ['date' => $this->date($pay->payment_date), 'type' => 'دفعة', 'ref' => (MoneyMovement::METHODS[$pay->method] ?? $pay->method), 'due' => 0.0, 'paid' => $this->num($pay->amount)];
        }
        usort($events, fn ($a, $b) => strcmp($a['date'], $b['date']));

        $opening = 0;
        $rows = [];
        $balance = 0;
        foreach ($events as $e) {
            $delta = $this->minor($e['due']) - $this->minor($e['paid']);
            if (($f->fromDate() && $e['date'] < $f->fromDate()) ) {
                $opening += $delta;
                $balance += $delta;
                continue;
            }
            if ($f->toDate() && $e['date'] > $f->toDate()) {
                continue;
            }
            $balance += $delta;
            $rows[] = $e + ['balance' => $balance / 100];
        }
        if ($opening !== 0) {
            array_unshift($rows, ['date' => $f->fromDate() ?? '', 'type' => 'رصيد افتتاحي', 'ref' => '', 'due' => 0.0, 'paid' => 0.0, 'balance' => $opening / 100, '_row' => 'section']);
        }

        return new ReportResult(
            'كشف حساب المورد: '.$supplier->name,
            [$this->col('date', 'التاريخ'), $this->col('type', 'النوع'), $this->col('ref', 'المرجع'), $this->col('due', 'مستحق للمورد', 'money'), $this->col('paid', 'مدفوع', 'money'), $this->col('balance', 'الرصيد', 'money')],
            $rows, $this->totalsFor($rows, ['due', 'paid'], 'type') + ['balance' => $balance / 100],
            [['label' => 'الرصيد المستحق', 'value' => $balance / 100, 'type' => 'money']],
        );
    }

    protected function maintenance(FilterSet $f): ReportResult
    {
        $records = MaintenanceRecord::with(['car.brand', 'car.carModel', 'supplier'])
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('maintenance_date', '>=', $d))
            ->when($f->toDate(), fn ($q, $d) => $q->whereDate('maintenance_date', '<=', $d))
            ->when($f->has('car_id'), fn ($q) => $q->where('car_id', (int) $f->get('car_id')))
            ->when($f->has('brand_id'), fn ($q) => $q->whereHas('car', fn ($c) => $c->where('brand_id', (int) $f->get('brand_id'))))
            ->when($f->has('supplier_id'), fn ($q) => $q->where('supplier_id', (int) $f->get('supplier_id')))
            ->when($f->has('type'), fn ($q) => $q->where('type', $f->get('type')))
            ->when($f->has('status'), fn ($q) => $q->where('status', $f->get('status')))
            ->orderBy('maintenance_date')->orderBy('id')->get();

        $labels = ['open' => 'مفتوح', 'completed' => 'منجز', 'cancelled' => 'ملغى'];
        $rows = $records->map(fn ($r) => [
            'date' => $this->date($r->maintenance_date), 'number' => $r->record_number, 'car' => $r->car->internal_number.' - '.$r->car->displayName(),
            'type' => MaintenanceRecord::TYPES[$r->type] ?? $r->type, 'description' => $r->description, 'workshop' => (string) ($r->supplier?->name ?? $r->workshop_name),
            'cost' => $r->status === 'completed' ? $this->num($r->cost) : 0.0, 'paid' => $this->num($r->paid_amount),
            'remaining' => $r->status === 'completed' ? $r->remainingMinor() / 100 : 0.0,
            'treatment' => $r->status === 'completed' ? ($r->capitalize ? 'مرسملة' : 'مصروف') : '', 'status' => $labels[$r->status] ?? $r->status,
        ])->all();

        return new ReportResult(
            'تفصيل الصيانة',
            [
                $this->col('date', 'التاريخ'), $this->col('number', 'السجل'), $this->col('car', 'السيارة'), $this->col('type', 'النوع'), $this->col('description', 'الوصف'),
                $this->col('workshop', 'الورشة'), $this->col('cost', 'التكلفة', 'money'), $this->col('paid', 'المدفوع', 'money'), $this->col('remaining', 'المتبقي', 'money'),
                $this->col('treatment', 'المعالجة'), $this->col('status', 'الحالة'),
            ],
            $rows, $this->totalsFor($rows, ['cost', 'paid', 'remaining'], 'description'),
        );
    }

    protected function maintenanceByCar(FilterSet $f): ReportResult
    {
        $records = MaintenanceRecord::with(['car.brand', 'car.carModel'])->where('status', 'completed')
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('maintenance_date', '>=', $d))
            ->when($f->toDate(), fn ($q, $d) => $q->whereDate('maintenance_date', '<=', $d))
            ->when($f->has('brand_id'), fn ($q) => $q->whereHas('car', fn ($c) => $c->where('brand_id', (int) $f->get('brand_id'))))->get();

        $rows = [];
        foreach ($records->groupBy('car_id') as $items) {
            $car = $items->first()->car;
            $cost = $items->sum(fn ($r) => $this->minor($r->cost));
            $cap = $items->where('capitalize', true)->sum(fn ($r) => $this->minor($r->cost));
            $rows[] = [
                'car' => $car->internal_number.' - '.$car->displayName(), 'count' => $items->count(), 'cost' => $cost / 100,
                'capitalized' => $cap / 100, 'expensed' => ($cost - $cap) / 100, 'paid' => $items->sum(fn ($r) => $this->minor($r->paid_amount)) / 100,
            ];
        }
        usort($rows, fn ($a, $b) => $b['cost'] <=> $a['cost']);

        return new ReportResult(
            'تكاليف الصيانة حسب السيارة',
            [$this->col('car', 'السيارة'), $this->col('count', 'عدد السجلات', 'int'), $this->col('cost', 'إجمالي التكلفة', 'money'), $this->col('capitalized', 'مرسملة', 'money'), $this->col('expensed', 'مصروف صيانة', 'money'), $this->col('paid', 'المدفوع للورش', 'money')],
            $rows, $this->totalsFor($rows, ['count', 'cost', 'capitalized', 'expensed', 'paid'], 'car'), [],
            $this->chartFrom($rows, 'car', [['name' => 'التكلفة', 'key' => 'cost']]),
        );
    }

    private function expenseQuery(FilterSet $f, User $u, bool $employeeOnly = false)
    {
        $term = trim((string) $f->get('search', ''));

        return Expense::visibleTo($u)->with(['category', 'employee', 'car', 'creator'])
            ->when($employeeOnly, fn ($q) => $q->whereNotNull('employee_id'))
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('expense_date', '>=', $d))
            ->when($f->toDate(), fn ($q, $d) => $q->whereDate('expense_date', '<=', $d))
            ->when($f->has('category_id'), fn ($q) => $q->where('category_id', (int) $f->get('category_id')))
            ->when($f->has('method'), fn ($q) => $q->where('method', $f->get('method')))
            ->when($f->has('hr_employee_id'), fn ($q) => $q->where('employee_id', (int) $f->get('hr_employee_id')))
            ->when($f->has('car_id'), fn ($q) => $q->where('car_id', (int) $f->get('car_id')))
            ->when($f->has('status'), fn ($q) => $q->where('status', $f->get('status')))
            ->when($term !== '', fn ($q) => $q->where(function ($q) use ($term) {
                $q->where('expense_number', 'like', "%{$term}%")->orWhere('description', 'like', "%{$term}%");
            }))
            ->orderBy('expense_date')->orderBy('id');
    }

    protected function expenses(FilterSet $f, User $u, string $key): ReportResult
    {
        $items = $this->expenseQuery($f, $u, $key === 'employee_expenses')->get();

        $rows = $items->map(fn ($e) => [
            'date' => $this->date($e->expense_date), 'number' => $e->expense_number, 'category' => $e->category?->name, 'description' => $e->description,
            'amount' => $this->num($e->amount), 'method' => MoneyMovement::METHODS[$e->method] ?? $e->method, 'employee' => (string) $e->employee?->full_name,
            'deduct' => $e->deduct_from_salary ? 'نعم' : 'لا', 'car' => (string) $e->car?->internal_number, 'user' => (string) $e->creator?->name,
            'status' => $e->status === 'posted' ? 'مسجل' : 'ملغى',
        ])->all();

        $valid = array_values(array_filter($rows, fn ($r) => $r['status'] === 'مسجل'));
        $totals = $this->totalsFor($valid, ['amount'], 'description');

        return new ReportResult(
            $key === 'employee_expenses' ? 'مصروفات الموظفين' : 'تفصيل المصروفات',
            [
                $this->col('date', 'التاريخ'), $this->col('number', 'الرقم'), $this->col('category', 'التصنيف'), $this->col('description', 'الوصف'),
                $this->col('amount', 'المبلغ', 'money'), $this->col('method', 'الدفع'), $this->col('employee', 'الموظف'), $this->col('deduct', 'خصم من الراتب'),
                $this->col('car', 'السيارة'), $this->col('user', 'سجله'), $this->col('status', 'الحالة'),
            ],
            $rows, $totals,
            [['label' => 'عدد المصروفات', 'value' => count($valid), 'type' => 'int'], ['label' => 'إجمالي المصروفات', 'value' => $totals['amount'], 'type' => 'money']],
            null, ['الإجمالي يستثني المصروفات الملغاة. المصروف المخصوم من راتب موظف يُسجَّل ذمة عليه وليس مصروف تشغيل.'],
        );
    }

    protected function expensesSummary(FilterSet $f, User $u): ReportResult
    {
        $group = $f->get('group_by', 'category');
        $items = $this->expenseQuery($f, $u)->where('status', 'posted')->get();

        $grouped = $items->groupBy(fn ($e) => match ($group) {
            'day' => $e->expense_date->format('Y-m-d'),
            'month' => $e->expense_date->format('Y-m'),
            'method' => MoneyMovement::METHODS[$e->method] ?? $e->method,
            default => (string) $e->category?->name,
        })->sortKeys();

        $rows = [];
        foreach ($grouped as $label => $list) {
            $rows[] = ['label' => (string) $label, 'count' => $list->count(), 'amount' => $list->sum(fn ($e) => $this->minor($e->amount)) / 100];
        }
        $total = array_sum(array_column($rows, 'amount'));
        foreach ($rows as &$r) {
            $r['share'] = $total > 0 ? round($r['amount'] / $total * 100, 1) : 0.0;
        }
        unset($r);

        $labels = ['category' => 'التصنيف', 'day' => 'اليوم', 'month' => 'الشهر', 'method' => 'طريقة الدفع'];

        return new ReportResult(
            'ملخص المصروفات',
            [$this->col('label', $labels[$group] ?? 'المجموعة'), $this->col('count', 'العدد', 'int'), $this->col('amount', 'المبلغ', 'money'), $this->col('share', 'النسبة %', 'percent')],
            $rows, $this->totalsFor($rows, ['count', 'amount'], 'label') + ['share' => $total > 0 ? 100.0 : 0.0],
            [['label' => 'إجمالي المصروفات', 'value' => round($total, 2), 'type' => 'money']],
            $this->chartFrom($rows, 'label', [['name' => 'المبلغ', 'key' => 'amount']]),
        );
    }
}

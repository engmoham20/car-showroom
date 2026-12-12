<?php

namespace App\Reports;

use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeBonus;
use App\Models\EmployeeDeduction;
use App\Models\PayrollItem;
use App\Models\PayrollPayment;
use App\Models\User;
use App\Services\MoneyMovement;

class EmployeeReports extends ReportGroup
{
    public function definitions(): array
    {
        return [
            'employees_list' => [
                'title' => 'قائمة الموظفين وبياناتهم', 'group' => 'الموظفون والرواتب', 'permission' => 'employees.view',
                'description' => 'بيانات الموظفين الشخصية والوظيفية، والرواتب والبدلات لمن يملك صلاحية الرواتب.',
                'filters' => ['department_id', 'job_title_id', 'status' => Employee::STATUSES, 'employment_type', 'search'], 'defaults' => [], 'handler' => 'employees',
            ],
            'payroll_report' => [
                'title' => 'كشف الرواتب', 'group' => 'الموظفون والرواتب', 'permission' => 'payroll.view',
                'description' => 'رواتب الموظفين لكل شهر: الأساسي والبدلات والمكافآت والخصومات والسلف والصافي والمصروف.',
                'filters' => ['range', 'hr_employee_id', 'department_id', 'group_by' => ['employee' => 'تفصيل الموظفين', 'month' => 'ملخص شهري']],
                'defaults' => ['range' => 'this_month', 'group_by' => 'employee'], 'handler' => 'payroll',
            ],
            'deductions_report' => [
                'title' => 'الخصومات', 'group' => 'الموظفون والرواتب', 'permission' => 'payroll.view',
                'description' => 'الخصومات المسجلة على الموظفين وحالتها.',
                'filters' => ['range', 'hr_employee_id', 'type' => \App\Models\EmployeeDeduction::TYPES, 'status' => ['pending' => 'معلق', 'applied' => 'مطبق', 'cancelled' => 'ملغى']],
                'defaults' => ['range' => 'this_month'], 'handler' => 'deductions',
            ],
            'advances_report' => [
                'title' => 'السلف', 'group' => 'الموظفون والرواتب', 'permission' => 'payroll.view',
                'description' => 'السلف المصروفة والمسدد والمتبقي منها.',
                'filters' => ['range', 'hr_employee_id', 'status' => ['active' => 'قائمة', 'settled' => 'مسددة', 'cancelled' => 'ملغاة']],
                'defaults' => ['range' => 'all'], 'handler' => 'advances',
            ],
            'bonuses_report' => [
                'title' => 'المكافآت', 'group' => 'الموظفون والرواتب', 'permission' => 'payroll.view',
                'description' => 'المكافآت المسجلة وحالتها.',
                'filters' => ['range', 'hr_employee_id', 'status' => ['pending' => 'معلقة', 'applied' => 'مطبقة', 'cancelled' => 'ملغاة']],
                'defaults' => ['range' => 'this_year'], 'handler' => 'bonuses',
            ],
            'salary_payments' => [
                'title' => 'مدفوعات الرواتب', 'group' => 'الموظفون والرواتب', 'permission' => 'payroll.view',
                'description' => 'دفعات الرواتب المصروفة حسب التاريخ وطريقة الدفع.',
                'filters' => ['range', 'hr_employee_id', 'method'], 'defaults' => ['range' => 'this_month'], 'handler' => 'salaryPayments',
            ],
            'employee_statement' => [
                'title' => 'كشف حساب موظف', 'group' => 'الموظفون والرواتب', 'permission' => 'payroll.view',
                'description' => 'الرواتب والمكافآت والخصومات والسلف لموظف محدد.',
                'filters' => ['hr_employee_id', 'range'], 'defaults' => ['range' => 'all'], 'required' => ['hr_employee_id'], 'handler' => 'statement',
            ],
        ];
    }

    protected function employees(FilterSet $f, User $u): ReportResult
    {
        $term = trim((string) $f->get('search', ''));
        $showSalary = $u->can('payroll.view');

        $employees = Employee::with(['department', 'jobTitle', 'user', 'allowances'])
            ->when($f->has('department_id'), fn ($q) => $q->where('department_id', (int) $f->get('department_id')))
            ->when($f->has('job_title_id'), fn ($q) => $q->where('job_title_id', (int) $f->get('job_title_id')))
            ->when($f->has('status'), fn ($q) => $q->where('status', $f->get('status')))
            ->when($f->has('employment_type'), fn ($q) => $q->where('employment_type', $f->get('employment_type')))
            ->when($term !== '', fn ($q) => $q->where(function ($q) use ($term) {
                $q->where('full_name', 'like', "%{$term}%")->orWhere('employee_number', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%");
            }))->orderBy('employee_number')->get();

        $rows = [];
        foreach ($employees as $e) {
            $row = [
                'number' => $e->employee_number, 'name' => $e->full_name, 'gender' => Employee::GENDERS[$e->gender] ?? '', 'phone' => (string) $e->phone,
                'email' => (string) $e->email, 'national_id' => (string) $e->national_id, 'department' => (string) $e->department?->name,
                'title' => (string) $e->jobTitle?->name, 'hire' => $this->date($e->hire_date), 'type' => Employee::TYPES[$e->employment_type] ?? '',
                'status' => Employee::STATUSES[$e->status] ?? $e->status, 'username' => (string) $e->user?->username, 'last_login' => $this->date($e->user?->last_login_at, 'Y-m-d H:i'),
            ];
            if ($showSalary) {
                $allow = $e->allowances->where('is_active', true)->sum(fn ($a) => $this->minor($a->amount));
                $row['base'] = $this->num($e->base_salary);
                $row['allowances'] = $allow / 100;
                $row['gross'] = ($this->minor($e->base_salary) + $allow) / 100;
                $row['pay_method'] = MoneyMovement::METHODS[$e->pay_method] ?? $e->pay_method;
            }
            $rows[] = $row;
        }

        $columns = [
            $this->col('number', 'الرقم الوظيفي'), $this->col('name', 'الاسم'), $this->col('gender', 'الجنس'), $this->col('phone', 'الهاتف'), $this->col('email', 'البريد'),
            $this->col('national_id', 'رقم الهوية'), $this->col('department', 'القسم'), $this->col('title', 'الوظيفة'), $this->col('hire', 'تاريخ التعيين'),
            $this->col('type', 'نوع التوظيف'), $this->col('status', 'الحالة'), $this->col('username', 'اسم المستخدم'), $this->col('last_login', 'آخر دخول'),
        ];
        $totals = [];
        if ($showSalary) {
            array_push($columns, $this->col('base', 'الراتب الأساسي', 'money'), $this->col('allowances', 'البدلات', 'money'), $this->col('gross', 'الإجمالي الشهري', 'money'), $this->col('pay_method', 'طريقة الصرف'));
            $totals = $this->totalsFor($rows, ['base', 'allowances', 'gross'], 'name');
        } else {
            $totals = ['name' => 'الإجمالي'];
        }
        $totals['number'] = count($rows).' موظف';

        return new ReportResult('قائمة الموظفين وبياناتهم', $columns, $rows, $totals, [['label' => 'عدد الموظفين', 'value' => count($rows), 'type' => 'int']]);
    }

    protected function payroll(FilterSet $f): ReportResult
    {
        $fromP = $f->from?->format('Y-m');
        $toP = $f->to?->format('Y-m');

        $items = PayrollItem::with(['employee.department', 'payroll'])
            ->whereHas('payroll', fn ($q) => $q->when($fromP, fn ($q, $p) => $q->where('period', '>=', $p))->when($toP, fn ($q, $p) => $q->where('period', '<=', $p)))
            ->when($f->has('hr_employee_id'), fn ($q) => $q->where('employee_id', (int) $f->get('hr_employee_id')))
            ->when($f->has('department_id'), fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('department_id', (int) $f->get('department_id'))))
            ->get()->sortBy([fn ($a, $b) => strcmp($a->payroll->period, $b->payroll->period), fn ($a, $b) => strcmp($a->employee->full_name, $b->employee->full_name)])->values();

        if ($f->get('group_by') === 'month') {
            $rows = [];
            foreach ($items->groupBy(fn ($i) => $i->payroll->period) as $period => $list) {
                $rows[] = [
                    'period' => (string) $period, 'count' => $list->count(), 'gross' => $list->sum(fn ($i) => $this->minor($i->gross)) / 100,
                    'deductions' => $list->sum(fn ($i) => $i->deductionsTotalMinor()) / 100, 'advances' => $list->sum(fn ($i) => $this->minor($i->advances_total)) / 100,
                    'net' => $list->sum(fn ($i) => $this->minor($i->net)) / 100, 'paid' => $list->sum(fn ($i) => $this->minor($i->paid_amount)) / 100,
                    'remaining' => $list->sum(fn ($i) => $i->remainingMinor()) / 100,
                ];
            }

            return new ReportResult(
                'كشف الرواتب - ملخص شهري',
                [$this->col('period', 'الشهر'), $this->col('count', 'الموظفون', 'int'), $this->col('gross', 'الإجمالي', 'money'), $this->col('deductions', 'الخصومات', 'money'), $this->col('advances', 'أقساط السلف', 'money'), $this->col('net', 'الصافي', 'money'), $this->col('paid', 'المصروف', 'money'), $this->col('remaining', 'المتبقي', 'money')],
                $rows, $this->totalsFor($rows, ['gross', 'deductions', 'advances', 'net', 'paid', 'remaining'], 'period'), [],
                $this->chartFrom($rows, 'period', [['name' => 'الصافي', 'key' => 'net'], ['name' => 'المصروف', 'key' => 'paid']]),
            );
        }

        $rows = $items->map(fn ($i) => [
            'period' => $i->payroll->period, 'employee' => $i->employee->full_name, 'department' => (string) $i->employee->department?->name,
            'base' => $this->num($i->base_salary), 'allowances' => $this->num($i->allowances_total), 'bonuses' => $this->num($i->bonuses_total),
            'deductions' => $i->deductionsTotalMinor() / 100, 'advances' => $this->num($i->advances_total), 'net' => $this->num($i->net),
            'paid' => $this->num($i->paid_amount), 'remaining' => $i->remainingMinor() / 100, 'state' => $i->payroll->status === 'approved' ? 'معتمد' : 'مسودة',
        ])->all();

        return new ReportResult(
            'كشف الرواتب',
            [
                $this->col('period', 'الشهر'), $this->col('employee', 'الموظف'), $this->col('department', 'القسم'), $this->col('base', 'الأساسي', 'money'), $this->col('allowances', 'البدلات', 'money'),
                $this->col('bonuses', 'المكافآت', 'money'), $this->col('deductions', 'الخصومات', 'money'), $this->col('advances', 'أقساط السلف', 'money'), $this->col('net', 'الصافي', 'money'),
                $this->col('paid', 'المصروف', 'money'), $this->col('remaining', 'المتبقي', 'money'), $this->col('state', 'حالة المسير'),
            ],
            $rows, $this->totalsFor($rows, ['base', 'allowances', 'bonuses', 'deductions', 'advances', 'net', 'paid', 'remaining'], 'employee'),
            [['label' => 'صافي الرواتب', 'value' => $this->totalsFor($rows, ['net'], 'employee')['net'], 'type' => 'money'], ['label' => 'المتبقي للصرف', 'value' => $this->totalsFor($rows, ['remaining'], 'employee')['remaining'], 'type' => 'money']],
        );
    }

    protected function deductions(FilterSet $f): ReportResult
    {
        $list = EmployeeDeduction::with('employee')
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('deduction_date', '>=', $d))->when($f->toDate(), fn ($q, $d) => $q->whereDate('deduction_date', '<=', $d))
            ->when($f->has('hr_employee_id'), fn ($q) => $q->where('employee_id', (int) $f->get('hr_employee_id')))
            ->when($f->has('type'), fn ($q) => $q->where('type', $f->get('type')))
            ->when($f->has('status'), fn ($q) => $q->where('status', $f->get('status')))->orderBy('deduction_date')->orderBy('id')->get();

        $rows = $list->map(fn ($d) => [
            'date' => $this->date($d->deduction_date), 'employee' => (string) $d->employee?->full_name, 'type' => EmployeeDeduction::TYPES[$d->type] ?? $d->type,
            'amount' => $this->num($d->amount), 'reason' => $d->reason, 'credit' => $d->credit_to === 'employee_receivable' ? 'استرداد من الراتب' : 'تخفيض مصروف الرواتب',
            'source' => $d->source_type ? $d->source_type.' #'.$d->source_id : '', 'status' => ['pending' => 'معلق', 'applied' => 'مطبق', 'cancelled' => 'ملغى'][$d->status] ?? $d->status,
        ])->all();
        $valid = array_values(array_filter($rows, fn ($r) => $r['status'] !== 'ملغى'));

        return new ReportResult(
            'الخصومات',
            [$this->col('date', 'التاريخ'), $this->col('employee', 'الموظف'), $this->col('type', 'النوع'), $this->col('amount', 'المبلغ', 'money'), $this->col('reason', 'السبب'), $this->col('credit', 'المعالجة'), $this->col('source', 'المصدر'), $this->col('status', 'الحالة')],
            $rows, $this->totalsFor($valid, ['amount'], 'employee'), [], null, ['الإجمالي يستثني الخصومات الملغاة.'],
        );
    }

    protected function advances(FilterSet $f): ReportResult
    {
        $list = EmployeeAdvance::with('employee')
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('advance_date', '>=', $d))->when($f->toDate(), fn ($q, $d) => $q->whereDate('advance_date', '<=', $d))
            ->when($f->has('hr_employee_id'), fn ($q) => $q->where('employee_id', (int) $f->get('hr_employee_id')))
            ->when($f->has('status'), fn ($q) => $q->where('status', $f->get('status')))->orderBy('advance_date')->orderBy('id')->get();

        $rows = $list->map(fn ($a) => [
            'date' => $this->date($a->advance_date), 'employee' => (string) $a->employee?->full_name, 'amount' => $this->num($a->amount), 'installment' => $this->num($a->installment),
            'repaid' => $this->num($a->repaid_amount), 'remaining' => $a->status === 'cancelled' ? 0.0 : $a->remainingMinor() / 100, 'method' => MoneyMovement::METHODS[$a->method] ?? $a->method,
            'status' => ['active' => 'قائمة', 'settled' => 'مسددة', 'cancelled' => 'ملغاة'][$a->status] ?? $a->status,
        ])->all();
        $valid = array_values(array_filter($rows, fn ($r) => $r['status'] !== 'ملغاة'));

        return new ReportResult(
            'السلف',
            [$this->col('date', 'التاريخ'), $this->col('employee', 'الموظف'), $this->col('amount', 'المبلغ', 'money'), $this->col('installment', 'القسط الشهري', 'money'), $this->col('repaid', 'المسدد', 'money'), $this->col('remaining', 'المتبقي', 'money'), $this->col('method', 'طريقة الصرف'), $this->col('status', 'الحالة')],
            $rows, $this->totalsFor($valid, ['amount', 'repaid', 'remaining'], 'employee'),
            [['label' => 'إجمالي المتبقي على الموظفين', 'value' => $this->totalsFor($valid, ['remaining'], 'employee')['remaining'], 'type' => 'money']],
        );
    }

    protected function bonuses(FilterSet $f): ReportResult
    {
        $list = EmployeeBonus::with('employee')
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('bonus_date', '>=', $d))->when($f->toDate(), fn ($q, $d) => $q->whereDate('bonus_date', '<=', $d))
            ->when($f->has('hr_employee_id'), fn ($q) => $q->where('employee_id', (int) $f->get('hr_employee_id')))
            ->when($f->has('status'), fn ($q) => $q->where('status', $f->get('status')))->orderBy('bonus_date')->orderBy('id')->get();

        $rows = $list->map(fn ($b) => [
            'date' => $this->date($b->bonus_date), 'employee' => (string) $b->employee?->full_name, 'amount' => $this->num($b->amount), 'reason' => $b->reason,
            'status' => ['pending' => 'معلقة', 'applied' => 'مطبقة', 'cancelled' => 'ملغاة'][$b->status] ?? $b->status,
        ])->all();
        $valid = array_values(array_filter($rows, fn ($r) => $r['status'] !== 'ملغاة'));

        return new ReportResult(
            'المكافآت',
            [$this->col('date', 'التاريخ'), $this->col('employee', 'الموظف'), $this->col('amount', 'المبلغ', 'money'), $this->col('reason', 'السبب'), $this->col('status', 'الحالة')],
            $rows, $this->totalsFor($valid, ['amount'], 'employee'),
        );
    }

    protected function salaryPayments(FilterSet $f): ReportResult
    {
        $list = PayrollPayment::with(['item.employee', 'item.payroll', 'payer'])
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('payment_date', '>=', $d))->when($f->toDate(), fn ($q, $d) => $q->whereDate('payment_date', '<=', $d))
            ->when($f->has('method'), fn ($q) => $q->where('method', $f->get('method')))
            ->when($f->has('hr_employee_id'), fn ($q) => $q->whereHas('item', fn ($i) => $i->where('employee_id', (int) $f->get('hr_employee_id'))))
            ->orderBy('payment_date')->orderBy('id')->get();

        $rows = $list->map(fn ($p) => [
            'date' => $this->date($p->payment_date), 'period' => $p->item->payroll->period, 'employee' => $p->item->employee->full_name, 'amount' => $this->num($p->amount),
            'method' => MoneyMovement::METHODS[$p->method] ?? $p->method, 'payer' => (string) $p->payer?->name, 'notes' => (string) $p->notes,
        ])->all();

        return new ReportResult(
            'مدفوعات الرواتب',
            [$this->col('date', 'التاريخ'), $this->col('period', 'عن شهر'), $this->col('employee', 'الموظف'), $this->col('amount', 'المبلغ', 'money'), $this->col('method', 'الطريقة'), $this->col('payer', 'صرفه'), $this->col('notes', 'ملاحظات')],
            $rows, $this->totalsFor($rows, ['amount'], 'employee'),
        );
    }

    protected function statement(FilterSet $f): ReportResult
    {
        $employee = Employee::withTrashed()->find((int) $f->get('hr_employee_id'));
        if (! $employee) {
            return new ReportResult('كشف حساب موظف', [$this->col('note', 'ملاحظة')], [['note' => 'اختر الموظف لعرض الكشف.']]);
        }

        $events = [];
        foreach ($employee->payrollItems()->with('payroll')->get() as $i) {
            $events[] = ['date' => $i->payroll->period.'-01', 'type' => 'راتب مستحق '.$i->payroll->period, 'amount' => $this->num($i->net), 'detail' => 'الإجمالي '.number_format($this->num($i->gross), 2).($i->payroll->status === 'draft' ? ' (مسودة)' : '')];
            foreach ($i->payments as $p) {
                $events[] = ['date' => $this->date($p->payment_date), 'type' => 'صرف راتب', 'amount' => -$this->num($p->amount), 'detail' => MoneyMovement::METHODS[$p->method] ?? $p->method];
            }
        }
        foreach ($employee->bonuses as $b) {
            $events[] = ['date' => $this->date($b->bonus_date), 'type' => 'مكافأة', 'amount' => $this->num($b->amount), 'detail' => $b->reason.' ('.['pending' => 'معلقة', 'applied' => 'مطبقة', 'cancelled' => 'ملغاة'][$b->status].')'];
        }
        foreach ($employee->deductions as $d) {
            $events[] = ['date' => $this->date($d->deduction_date), 'type' => 'خصم', 'amount' => -$this->num($d->amount), 'detail' => $d->reason.' ('.['pending' => 'معلق', 'applied' => 'مطبق', 'cancelled' => 'ملغى'][$d->status].')'];
        }
        foreach ($employee->advances as $a) {
            $events[] = ['date' => $this->date($a->advance_date), 'type' => 'سلفة', 'amount' => $this->num($a->amount), 'detail' => 'المتبقي '.number_format($a->remainingMinor() / 100, 2).' ('.['active' => 'قائمة', 'settled' => 'مسددة', 'cancelled' => 'ملغاة'][$a->status].')'];
        }

        $events = array_values(array_filter($events, fn ($e) => (! $f->fromDate() || $e['date'] >= $f->fromDate()) && (! $f->toDate() || $e['date'] <= $f->toDate())));
        usort($events, fn ($a, $b) => strcmp($a['date'], $b['date']));

        return new ReportResult(
            'كشف حساب الموظف: '.$employee->full_name.' ('.$employee->employee_number.')',
            [$this->col('date', 'التاريخ'), $this->col('type', 'البند'), $this->col('amount', 'المبلغ', 'money'), $this->col('detail', 'التفاصيل')],
            $events, [], [], null,
            ['إشارة المبلغ: موجب = استحقاق/زيادة للموظف أو سلفة له، سالب = صرف أو خصم.'],
        );
    }
}

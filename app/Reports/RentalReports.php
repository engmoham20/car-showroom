<?php

namespace App\Reports;

use App\Models\RentalContract;
use App\Models\User;
use App\Services\RentalService;

class RentalReports extends ReportGroup
{
    private const STATUS = ['reserved' => 'محجوز', 'active' => 'نشط', 'completed' => 'منتهي', 'cancelled' => 'ملغى'];

    public function definitions(): array
    {
        return [
            'rentals_detail' => [
                'title' => 'تفصيل التأجير', 'group' => 'التأجير', 'permission' => 'rentals.view',
                'description' => 'عقود التأجير بالمستأجر والفترة والمبالغ والتأمين والحالة.',
                'filters' => ['range', 'status' => self::STATUS, 'user_id', 'brand_id', 'car_id', 'search'],
                'defaults' => ['range' => 'this_month'], 'handler' => 'detail',
            ],
            'rentals_active' => [
                'title' => 'التأجيرات النشطة', 'group' => 'التأجير', 'permission' => 'rentals.view',
                'description' => 'العقود المسلَّمة حالياً مع أيام التأخير.',
                'filters' => ['user_id', 'brand_id', 'search'], 'defaults' => [], 'handler' => 'active',
            ],
            'rentals_completed' => [
                'title' => 'العقود المنتهية', 'group' => 'التأجير', 'permission' => 'rentals.view',
                'description' => 'العقود التي استُلمت سياراتها وأُغلقت.',
                'filters' => ['range', 'user_id', 'brand_id', 'search'], 'defaults' => ['range' => 'this_month'], 'handler' => 'detail',
            ],
            'rentals_revenue' => [
                'title' => 'إيرادات التأجير', 'group' => 'التأجير', 'permission' => 'rentals.view',
                'description' => 'إيرادات التأجير (من تاريخ التسليم) مجمعة يومياً أو شهرياً أو حسب السيارة أو الموظف.',
                'filters' => ['range', 'group_by' => ['day' => 'يومي', 'month' => 'شهري', 'car' => 'حسب السيارة', 'employee' => 'حسب الموظف'], 'user_id', 'brand_id'],
                'defaults' => ['range' => 'this_month', 'group_by' => 'day'], 'handler' => 'revenue',
            ],
            'rentals_deposits' => [
                'title' => 'التأمينات المستلمة والمستردة', 'group' => 'التأجير', 'permission' => 'rentals.view',
                'description' => 'التأمين المطلوب والمستلم والمخصوم والمسترد والمحتجز لكل عقد.',
                'filters' => ['range', 'status' => self::STATUS, 'user_id'], 'defaults' => ['range' => 'this_month'], 'handler' => 'deposits',
            ],
            'rentals_charges' => [
                'title' => 'التأخيرات والرسوم الإضافية', 'group' => 'التأجير', 'permission' => 'rentals.view',
                'description' => 'غرامات التأخير والأضرار والوقود والرسوم الأخرى المسجلة على العقود.',
                'filters' => ['range', 'type' => RentalService::CHARGE_TYPES, 'user_id'], 'defaults' => ['range' => 'this_month'], 'handler' => 'charges',
            ],
        ];
    }

    private function query(FilterSet $f, User $u, ?string $forceStatus = null)
    {
        $term = trim((string) $f->get('search', ''));
        $status = $forceStatus ?? $f->get('status');

        return RentalContract::visibleTo($u)->with(['car.brand', 'car.carModel', 'employee'])
            ->when($status, fn ($q, $s) => $q->where('status', $s))
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('end_at', '>=', $d))
            ->when($f->toDate(), fn ($q, $d) => $q->whereDate('start_at', '<=', $d))
            ->when($f->has('user_id') && $u->can('rentals.view_all'), fn ($q) => $q->where('employee_id', (int) $f->get('user_id')))
            ->when($f->has('brand_id'), fn ($q) => $q->whereHas('car', fn ($c) => $c->where('brand_id', (int) $f->get('brand_id'))))
            ->when($f->has('car_id'), fn ($q) => $q->where('car_id', (int) $f->get('car_id')))
            ->when($term !== '', fn ($q) => $q->where(function ($q) use ($term) {
                $q->where('contract_number', 'like', "%{$term}%")->orWhere('renter_name', 'like', "%{$term}%")->orWhere('renter_phone', 'like', "%{$term}%")
                    ->orWhereHas('car', fn ($c) => $c->where('internal_number', 'like', "%{$term}%")->orWhere('vin', 'like', "%{$term}%"));
            }))
            ->orderBy('start_at')->orderBy('id');
    }

    protected function detail(FilterSet $f, User $u, string $key): ReportResult
    {
        $contracts = $this->query($f, $u, $key === 'rentals_completed' ? 'completed' : null)->get();
        $rows = [];

        foreach ($contracts as $c) {
            $running = in_array($c->status, ['active', 'completed'], true);
            $rows[] = [
                'number' => $c->contract_number, 'car' => $c->car->internal_number.' - '.$c->car->displayName(), 'renter' => $c->renter_name,
                'phone' => $c->renter_phone, 'start' => $this->date($c->start_at, 'Y-m-d H:i'), 'end' => $this->date($c->end_at, 'Y-m-d H:i'),
                'days' => (int) $c->days, 'total' => $this->num($c->total_amount) + $this->num($c->charges_total), 'paid' => $this->num($c->paid_amount),
                'due' => $running ? max($c->balanceDueMinor(), 0) / 100 : 0.0, 'deposit_held' => $c->depositHeldMinor() / 100,
                'employee' => (string) $c->employee?->name, 'status' => self::STATUS[$c->status] ?? $c->status,
            ];
        }

        $valid = array_values(array_filter($rows, fn ($r) => $r['status'] !== 'ملغى'));
        $totals = $this->totalsFor($valid, ['days', 'total', 'paid', 'due', 'deposit_held'], 'car');

        return new ReportResult(
            $key === 'rentals_completed' ? 'العقود المنتهية' : 'تفصيل التأجير',
            [
                $this->col('number', 'العقد'), $this->col('car', 'السيارة'), $this->col('renter', 'المستأجر'), $this->col('phone', 'الهاتف'),
                $this->col('start', 'من'), $this->col('end', 'إلى'), $this->col('days', 'الأيام', 'int'), $this->col('total', 'الإجمالي', 'money'),
                $this->col('paid', 'المدفوع', 'money'), $this->col('due', 'المتبقي', 'money'), $this->col('deposit_held', 'تأمين محتجز', 'money'),
                $this->col('employee', 'الموظف'), $this->col('status', 'الحالة'),
            ],
            $rows, $totals,
            [['label' => 'عدد العقود', 'value' => count($valid), 'type' => 'int'], ['label' => 'إجمالي الإيجار والرسوم', 'value' => $totals['total'], 'type' => 'money'], ['label' => 'المتبقي', 'value' => $totals['due'], 'type' => 'money']],
            null, ['الإجماليات تستثني العقود الملغاة.'],
        );
    }

    protected function active(FilterSet $f, User $u): ReportResult
    {
        $contracts = $this->query($f, $u, 'active')->get();
        $rows = [];

        foreach ($contracts as $c) {
            $late = $c->isOverdue() ? (int) ceil($c->end_at->diffInSeconds(now()) / 86400) : 0;
            $rows[] = [
                'number' => $c->contract_number, 'car' => $c->car->internal_number.' - '.$c->car->displayName(), 'renter' => $c->renter_name, 'phone' => $c->renter_phone,
                'pickup' => $this->date($c->pickup_at, 'Y-m-d H:i'), 'end' => $this->date($c->end_at, 'Y-m-d H:i'), 'late_days' => $late,
                'due' => max($c->balanceDueMinor(), 0) / 100, 'deposit_held' => $c->depositHeldMinor() / 100, 'employee' => (string) $c->employee?->name,
                'status' => $late > 0 ? 'متأخر' : 'نشط',
            ];
        }

        return new ReportResult(
            'التأجيرات النشطة',
            [
                $this->col('number', 'العقد'), $this->col('car', 'السيارة'), $this->col('renter', 'المستأجر'), $this->col('phone', 'الهاتف'),
                $this->col('pickup', 'وقت التسليم'), $this->col('end', 'الموعد المتوقع'), $this->col('late_days', 'أيام التأخير', 'int'),
                $this->col('due', 'المتبقي', 'money'), $this->col('deposit_held', 'تأمين محتجز', 'money'), $this->col('employee', 'الموظف'), $this->col('status', 'الحالة'),
            ],
            $rows, $this->totalsFor($rows, ['due', 'deposit_held'], 'car'),
            [['label' => 'سيارات خارج المعرض', 'value' => count($rows), 'type' => 'int'], ['label' => 'عقود متأخرة', 'value' => count(array_filter($rows, fn ($r) => $r['late_days'] > 0)), 'type' => 'int']],
        );
    }

    protected function revenue(FilterSet $f, User $u): ReportResult
    {
        $group = $f->get('group_by', 'day');

        $contracts = RentalContract::visibleTo($u)->with(['car.brand', 'car.carModel', 'employee'])
            ->whereIn('status', ['active', 'completed'])->whereNotNull('pickup_at')
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('pickup_at', '>=', $d))
            ->when($f->toDate(), fn ($q, $d) => $q->whereDate('pickup_at', '<=', $d))
            ->when($f->has('user_id') && $u->can('rentals.view_all'), fn ($q) => $q->where('employee_id', (int) $f->get('user_id')))
            ->when($f->has('brand_id'), fn ($q) => $q->whereHas('car', fn ($c) => $c->where('brand_id', (int) $f->get('brand_id'))))
            ->get();

        $grouped = $contracts->groupBy(fn ($c) => match ($group) {
            'month' => $c->pickup_at->format('Y-m'),
            'car' => $c->car->internal_number.' - '.$c->car->displayName(),
            'employee' => (string) ($c->employee?->name ?? '—'),
            default => $c->pickup_at->format('Y-m-d'),
        })->sortKeys();

        $rows = [];
        foreach ($grouped as $label => $items) {
            $rent = $items->sum(fn ($c) => $this->minor($c->total_amount));
            $charges = $items->sum(fn ($c) => $this->minor($c->charges_total));
            $rows[] = [
                'label' => (string) $label, 'count' => $items->count(), 'days' => $items->sum('days'), 'rent' => $rent / 100,
                'charges' => $charges / 100, 'total' => ($rent + $charges) / 100, 'paid' => $items->sum(fn ($c) => $this->minor($c->paid_amount)) / 100,
            ];
        }

        $labels = ['day' => 'اليوم', 'month' => 'الشهر', 'car' => 'السيارة', 'employee' => 'الموظف'];
        $totals = $this->totalsFor($rows, ['count', 'days', 'rent', 'charges', 'total', 'paid'], 'label');

        return new ReportResult(
            'إيرادات التأجير', [
                $this->col('label', $labels[$group] ?? 'المجموعة'), $this->col('count', 'عدد العقود', 'int'), $this->col('days', 'أيام التأجير', 'int'),
                $this->col('rent', 'الإيجار', 'money'), $this->col('charges', 'رسوم إضافية', 'money'), $this->col('total', 'إجمالي الإيراد', 'money'), $this->col('paid', 'المدفوع', 'money'),
            ], $rows, $totals,
            [['label' => 'إجمالي الإيراد', 'value' => $totals['total'], 'type' => 'money'], ['label' => 'عدد العقود', 'value' => (int) $totals['count'], 'type' => 'int']],
            $this->chartFrom($rows, 'label', [['name' => 'إجمالي الإيراد', 'key' => 'total'], ['name' => 'المدفوع', 'key' => 'paid']]),
            ['الإيراد يُحتسب عند تسليم السيارة، ولا يشمل التأمين لأنه التزام مسترد.'],
        );
    }

    protected function deposits(FilterSet $f, User $u): ReportResult
    {
        $contracts = $this->query($f, $u)->get();
        $rows = [];

        foreach ($contracts as $c) {
            $rows[] = [
                'number' => $c->contract_number, 'renter' => $c->renter_name, 'car' => $c->car->internal_number, 'required' => $this->num($c->deposit_amount),
                'received' => $this->num($c->deposit_received), 'applied' => $this->num($c->deposit_applied), 'refunded' => $this->num($c->deposit_refunded),
                'held' => $c->depositHeldMinor() / 100, 'status' => self::STATUS[$c->status] ?? $c->status,
            ];
        }

        return new ReportResult(
            'التأمينات المستلمة والمستردة',
            [
                $this->col('number', 'العقد'), $this->col('renter', 'المستأجر'), $this->col('car', 'السيارة'), $this->col('required', 'المطلوب', 'money'),
                $this->col('received', 'المستلم', 'money'), $this->col('applied', 'المخصوم للتسوية', 'money'), $this->col('refunded', 'المسترد', 'money'),
                $this->col('held', 'المحتجز', 'money'), $this->col('status', 'الحالة'),
            ],
            $rows, $this->totalsFor($rows, ['required', 'received', 'applied', 'refunded', 'held'], 'renter'),
            [], null, ['التأمين التزام مسترد وليس إيراداً أو ربحاً.'],
        );
    }

    protected function charges(FilterSet $f, User $u): ReportResult
    {
        $contracts = RentalContract::visibleTo($u)->with(['car', 'charges'])
            ->when($f->has('user_id') && $u->can('rentals.view_all'), fn ($q) => $q->where('employee_id', (int) $f->get('user_id')))->get();

        $rows = [];
        foreach ($contracts as $c) {
            foreach ($c->charges as $ch) {
                if (($f->from && $ch->created_at->lt($f->from)) || ($f->to && $ch->created_at->gt($f->to))) {
                    continue;
                }
                if ($f->has('type') && $ch->type !== $f->get('type')) {
                    continue;
                }
                $rows[] = [
                    'date' => $this->date($ch->created_at), 'number' => $c->contract_number, 'renter' => $c->renter_name, 'car' => $c->car->internal_number,
                    'type' => RentalService::CHARGE_TYPES[$ch->type] ?? $ch->type, 'amount' => $this->num($ch->amount), 'description' => (string) $ch->description,
                ];
            }
        }
        usort($rows, fn ($a, $b) => strcmp($a['date'], $b['date']));

        return new ReportResult(
            'التأخيرات والرسوم الإضافية',
            [$this->col('date', 'التاريخ'), $this->col('number', 'العقد'), $this->col('renter', 'المستأجر'), $this->col('car', 'السيارة'), $this->col('type', 'النوع'), $this->col('amount', 'المبلغ', 'money'), $this->col('description', 'الوصف')],
            $rows, $this->totalsFor($rows, ['amount'], 'renter'),
        );
    }
}

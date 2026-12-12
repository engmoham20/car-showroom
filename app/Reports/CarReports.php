<?php

namespace App\Reports;

use App\Enums\CarStatus;
use App\Models\Car;
use App\Models\MaintenanceRecord;
use App\Models\Sale;
use App\Models\User;

class CarReports extends ReportGroup
{
    public function definitions(): array
    {
        $common = ['range', 'brand_id', 'condition', 'fuel_type', 'offer', 'year', 'search'];

        return [
            'cars_all' => [
                'title' => 'جميع السيارات', 'group' => 'السيارات', 'permission' => 'cars.view',
                'description' => 'سجل السيارات بالمواصفات والتكلفة والأسعار والحالة.',
                'filters' => array_merge(['car_status'], $common), 'defaults' => ['range' => 'all'], 'handler' => 'carsList',
            ],
            'cars_available' => [
                'title' => 'السيارات المتاحة', 'group' => 'السيارات', 'permission' => 'cars.view',
                'description' => 'السيارات المتاحة حالياً للبيع أو التأجير.',
                'filters' => $common, 'defaults' => ['range' => 'all'], 'handler' => 'carsList',
            ],
            'cars_rented' => [
                'title' => 'السيارات المؤجرة حالياً', 'group' => 'السيارات', 'permission' => 'cars.view',
                'description' => 'السيارات الموجودة عند المستأجرين الآن.',
                'filters' => $common, 'defaults' => ['range' => 'all'], 'handler' => 'carsList',
            ],
            'cars_maintenance' => [
                'title' => 'السيارات تحت الصيانة', 'group' => 'السيارات', 'permission' => 'cars.view',
                'description' => 'السيارات التي عليها سجل صيانة مفتوح.',
                'filters' => $common, 'defaults' => ['range' => 'all'], 'handler' => 'carsList',
            ],
            'cars_sold' => [
                'title' => 'السيارات المباعة', 'group' => 'السيارات', 'permission' => 'sales.view',
                'description' => 'السيارات المباعة (فواتير سارية) مع المشتري والمبالغ.',
                'filters' => ['range', 'brand_id', 'user_id', 'search'], 'defaults' => ['range' => 'this_month'], 'handler' => 'carsSold',
            ],
            'cars_by_brand' => [
                'title' => 'السيارات حسب الماركة والموديل', 'group' => 'السيارات', 'permission' => 'cars.view',
                'description' => 'توزيع السيارات والحالات والمبيعات لكل ماركة أو موديل.',
                'filters' => ['brand_id', 'group_by' => ['brand' => 'حسب الماركة', 'model' => 'حسب الموديل']],
                'defaults' => ['group_by' => 'brand', 'range' => 'all'], 'handler' => 'carsByBrand',
            ],
            'cars_costs' => [
                'title' => 'تكاليف السيارات', 'group' => 'السيارات', 'permission' => 'cars.view',
                'description' => 'تكلفة كل سيارة: الشراء والإضافات والتجهيز والصيانة والإجمالي مقابل سعر البيع.',
                'filters' => ['brand_id', 'car_status', 'search'], 'defaults' => [], 'handler' => 'carsCosts',
            ],
        ];
    }

    private function carQuery(FilterSet $f, ?string $forceStatus)
    {
        $status = $forceStatus ?? $f->get('car_status');
        $q = $status === 'archived' ? Car::onlyTrashed() : Car::query();
        $term = trim((string) $f->get('search', ''));

        return $q->with(['brand', 'carModel'])
            ->when($status && $status !== 'archived', fn ($q) => $q->where('status', $status))
            ->when($f->has('brand_id'), fn ($q) => $q->where('brand_id', (int) $f->get('brand_id')))
            ->when($f->has('condition'), fn ($q) => $q->where('condition', $f->get('condition')))
            ->when($f->has('fuel_type'), fn ($q) => $q->where('fuel_type', $f->get('fuel_type')))
            ->when($f->get('offer') === 'sale', fn ($q) => $q->where('is_for_sale', true))
            ->when($f->get('offer') === 'rent', fn ($q) => $q->where('is_for_rent', true))
            ->when($f->has('year'), fn ($q) => $q->where('year', (int) $f->get('year')))
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($f->toDate(), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->when($term !== '', fn ($q) => $q->where(function ($q) use ($term) {
                $q->where('internal_number', 'like', "%{$term}%")->orWhere('vin', 'like', "%{$term}%")->orWhere('plate_number', 'like', "%{$term}%");
            }))
            ->orderBy('internal_number');
    }

    protected function carsList(FilterSet $f, User $u, string $key): ReportResult
    {
        $preset = ['cars_available' => 'available', 'cars_rented' => 'rented', 'cars_maintenance' => 'maintenance'][$key] ?? null;
        $cars = $this->carQuery($f, $preset)->get();

        $rows = [];
        foreach ($cars as $c) {
            $rows[] = [
                'number' => $c->internal_number, 'name' => $c->displayName(), 'color' => (string) $c->color,
                'vin' => (string) $c->vin, 'plate' => (string) $c->plate_number,
                'condition' => $c->condition?->label() ?? '', 'fuel' => $c->fuel_type?->label() ?? '',
                'mileage' => (int) $c->mileage, 'status' => $c->trashed() ? 'مؤرشفة' : $c->status->label(),
                'purchase' => $this->num($c->purchase_price), 'other_costs' => ($this->minor($c->extra_costs) + $this->minor($c->prep_costs)) / 100,
                'total_cost' => $c->totalCostMinor() / 100, 'sale_price' => $c->is_for_sale ? $this->num($c->sale_price) : 0.0,
                'rent_daily' => $c->is_for_rent ? $this->num($c->rent_daily) : 0.0, 'added' => $this->date($c->created_at),
            ];
        }

        $totals = $this->totalsFor($rows, ['purchase', 'other_costs', 'total_cost', 'sale_price'], 'name');
        $totals['number'] = count($rows).' سيارة';

        return new ReportResult(
            title: ['cars_available' => 'السيارات المتاحة', 'cars_rented' => 'السيارات المؤجرة حالياً', 'cars_maintenance' => 'السيارات تحت الصيانة'][$key] ?? 'جميع السيارات',
            columns: [
                $this->col('number', 'الرقم'), $this->col('name', 'السيارة'), $this->col('color', 'اللون'), $this->col('vin', 'رقم الهيكل'),
                $this->col('plate', 'اللوحة'), $this->col('condition', 'الحالة الفنية'), $this->col('fuel', 'الوقود'),
                $this->col('mileage', 'المسافة (كم)', 'int'), $this->col('status', 'الحالة'), $this->col('purchase', 'سعر الشراء', 'money'),
                $this->col('other_costs', 'إضافات وتجهيز', 'money'), $this->col('total_cost', 'إجمالي التكلفة', 'money'),
                $this->col('sale_price', 'سعر البيع', 'money'), $this->col('rent_daily', 'تأجير/يوم', 'money'), $this->col('added', 'تاريخ الإضافة'),
            ],
            rows: $rows,
            totals: $totals,
            summary: [['label' => 'عدد السيارات', 'value' => count($rows), 'type' => 'int'], ['label' => 'إجمالي التكلفة', 'value' => $totals['total_cost'], 'type' => 'money'], ['label' => 'إجمالي أسعار البيع', 'value' => $totals['sale_price'], 'type' => 'money']],
        );
    }

    protected function carsSold(FilterSet $f, User $u): ReportResult
    {
        $term = trim((string) $f->get('search', ''));

        $sales = Sale::visibleTo($u)->where('status', Sale::COMPLETED)->with(['car.brand', 'car.carModel', 'employee'])
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('sale_date', '>=', $d))
            ->when($f->toDate(), fn ($q, $d) => $q->whereDate('sale_date', '<=', $d))
            ->when($f->has('user_id') && $u->can('sales.view_all'), fn ($q) => $q->where('employee_id', (int) $f->get('user_id')))
            ->when($f->has('brand_id'), fn ($q) => $q->whereHas('car', fn ($c) => $c->where('brand_id', (int) $f->get('brand_id'))))
            ->when($term !== '', fn ($q) => $q->where(function ($q) use ($term) {
                $q->where('invoice_number', 'like', "%{$term}%")->orWhere('buyer_name', 'like', "%{$term}%")
                    ->orWhereHas('car', fn ($c) => $c->where('internal_number', 'like', "%{$term}%")->orWhere('vin', 'like', "%{$term}%"));
            }))
            ->orderBy('sale_date')->orderBy('id')->get();

        $showProfit = $u->can('sales.approve');
        $rows = [];
        foreach ($sales as $s) {
            $row = [
                'date' => $this->date($s->sale_date), 'invoice' => $s->invoice_number, 'car' => $s->car->internal_number.' - '.$s->car->displayName(),
                'vin' => (string) $s->car->vin, 'buyer' => $s->buyer_name, 'phone' => (string) $s->buyer_phone,
                'final' => $this->num($s->final_amount), 'paid' => $this->num($s->paid_amount), 'remaining' => $s->remainingMinor() / 100,
                'employee' => (string) $s->employee?->name,
            ];
            if ($showProfit) {
                $row['cost'] = $this->num($s->cost_at_sale);
                $row['profit'] = (float) (($this->minor($s->final_amount) - $this->minor($s->cost_at_sale)) / 100);
            }
            $rows[] = $row;
        }

        $money = ['final', 'paid', 'remaining'];
        $columns = [
            $this->col('date', 'تاريخ البيع'), $this->col('invoice', 'الفاتورة'), $this->col('car', 'السيارة'), $this->col('vin', 'رقم الهيكل'),
            $this->col('buyer', 'المشتري'), $this->col('phone', 'الهاتف'), $this->col('final', 'سعر البيع النهائي', 'money'),
            $this->col('paid', 'المدفوع', 'money'), $this->col('remaining', 'المتبقي', 'money'), $this->col('employee', 'الموظف'),
        ];
        if ($showProfit) {
            $columns[] = $this->col('cost', 'تكلفة السيارة', 'money');
            $columns[] = $this->col('profit', 'الربح', 'money');
            $money = array_merge($money, ['cost', 'profit']);
        }

        return new ReportResult('السيارات المباعة', $columns, $rows, $this->totalsFor($rows, $money, 'car'), [
            ['label' => 'عدد السيارات المباعة', 'value' => count($rows), 'type' => 'int'],
            ['label' => 'إجمالي المبيعات', 'value' => $this->totalsFor($rows, ['final'], 'car')['final'], 'type' => 'money'],
        ]);
    }

    protected function carsByBrand(FilterSet $f): ReportResult
    {
        $byModel = $f->get('group_by') === 'model';
        $cars = Car::with(['brand', 'carModel'])
            ->when($f->has('brand_id'), fn ($q) => $q->where('brand_id', (int) $f->get('brand_id')))->get();

        $sales = Sale::where('status', Sale::COMPLETED)->with('car')->get()->groupBy(fn ($s) => $byModel ? $s->car->car_model_id : $s->car->brand_id);

        $groups = $cars->groupBy(fn ($c) => $byModel ? $c->car_model_id : $c->brand_id);

        $rows = [];
        foreach ($groups as $id => $items) {
            $first = $items->first();
            $label = $byModel ? $first->brand->name.' - '.$first->carModel->name : $first->brand->name;
            $soldSales = $sales->get($id, collect());
            $rows[] = [
                'name' => $label, 'total' => $items->count(),
                'available' => $items->where('status', CarStatus::Available)->count(),
                'rented' => $items->where('status', CarStatus::Rented)->count(),
                'maintenance' => $items->where('status', CarStatus::Maintenance)->count(),
                'sold' => $items->where('status', CarStatus::Sold)->count(),
                'stock_cost' => $items->filter(fn ($c) => $c->status !== CarStatus::Sold)->sum(fn ($c) => $c->totalCostMinor()) / 100,
                'sales_total' => $soldSales->sum(fn ($s) => $this->minor($s->final_amount)) / 100,
            ];
        }
        usort($rows, fn ($a, $b) => strcmp($a['name'], $b['name']));

        $ints = ['total', 'available', 'rented', 'maintenance', 'sold'];

        return new ReportResult(
            $byModel ? 'السيارات حسب الموديل' : 'السيارات حسب الماركة',
            [
                $this->col('name', $byModel ? 'الماركة - الموديل' : 'الماركة'), $this->col('total', 'الإجمالي', 'int'), $this->col('available', 'متاحة', 'int'),
                $this->col('rented', 'مؤجرة', 'int'), $this->col('maintenance', 'صيانة', 'int'), $this->col('sold', 'مباعة', 'int'),
                $this->col('stock_cost', 'تكلفة المخزون الحالي', 'money'), $this->col('sales_total', 'إجمالي المبيعات', 'money'),
            ],
            $rows,
            $this->totalsFor($rows, array_merge($ints, ['stock_cost', 'sales_total']), 'name'),
            [['label' => 'عدد '.($byModel ? 'الموديلات' : 'الماركات'), 'value' => count($rows), 'type' => 'int']],
            $this->chartFrom($rows, 'name', [['name' => 'الإجمالي', 'key' => 'total'], ['name' => 'مباعة', 'key' => 'sold']]),
        );
    }

    protected function carsCosts(FilterSet $f): ReportResult
    {
        $term = trim((string) $f->get('search', ''));
        $status = $f->get('car_status');
        $cars = ($status === 'archived' ? Car::onlyTrashed() : Car::query())->with(['brand', 'carModel'])
            ->when($status && $status !== 'archived', fn ($q) => $q->where('status', $status))
            ->when($f->has('brand_id'), fn ($q) => $q->where('brand_id', (int) $f->get('brand_id')))
            ->when($term !== '', fn ($q) => $q->where(function ($q) use ($term) {
                $q->where('internal_number', 'like', "%{$term}%")->orWhere('vin', 'like', "%{$term}%");
            }))
            ->orderBy('internal_number')->get();

        $spent = MaintenanceRecord::where('status', MaintenanceRecord::COMPLETED)->get()->groupBy('car_id')
            ->map(fn ($g) => $g->sum(fn ($m) => $this->minor($m->cost)));

        $rows = [];
        foreach ($cars as $c) {
            $maint = (int) ($spent[$c->id] ?? 0);
            $cost = $c->totalCostMinor();
            $rows[] = [
                'number' => $c->internal_number, 'name' => $c->displayName(), 'status' => $c->trashed() ? 'مؤرشفة' : $c->status->label(),
                'purchase' => $this->num($c->purchase_price), 'extra' => $this->num($c->extra_costs), 'prep' => $this->num($c->prep_costs),
                'maintenance' => $maint / 100, 'total_cost' => $cost / 100, 'sale_price' => $this->num($c->sale_price),
                'margin' => ($this->minor($c->sale_price) - $cost) / 100,
            ];
        }

        return new ReportResult(
            'تكاليف السيارات',
            [
                $this->col('number', 'الرقم'), $this->col('name', 'السيارة'), $this->col('status', 'الحالة'), $this->col('purchase', 'سعر الشراء', 'money'),
                $this->col('extra', 'تكاليف الشراء الإضافية', 'money'), $this->col('prep', 'تجهيز وصيانة مرسملة', 'money'),
                $this->col('maintenance', 'إجمالي الصيانة المنجزة', 'money'), $this->col('total_cost', 'التكلفة المرسملة', 'money'),
                $this->col('sale_price', 'سعر البيع', 'money'), $this->col('margin', 'هامش متوقع', 'money'),
            ],
            $rows,
            $this->totalsFor($rows, ['purchase', 'extra', 'prep', 'maintenance', 'total_cost', 'sale_price', 'margin'], 'name'),
            [],
            null,
            ['«إجمالي الصيانة المنجزة» يشمل الصيانة المحمّلة مصروفاً وغير المرسملة، بينما «التكلفة المرسملة» هي ما يدخل في تكلفة البيع.'],
        );
    }
}

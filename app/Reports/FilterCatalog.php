<?php

namespace App\Reports;

use App\Enums\CarCondition;
use App\Enums\CarStatus;
use App\Enums\FuelType;
use App\Models\Brand;
use App\Models\Car;
use App\Models\Department;
use App\Models\Employee;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Models\JobTitle;
use App\Models\Supplier;
use App\Models\User;
use App\Services\SaleService;

/** تعريف حقول الفلاتر المتاحة للتقارير وخياراتها. */
class FilterCatalog
{
    public static function build(string $key, ?array $options = null): array
    {
        $labels = [
            'range' => ['الفترة', 'range'], 'as_of' => ['حتى تاريخ', 'date'], 'month' => ['الشهر', 'month'],
            'group_by' => ['التجميع', 'select'], 'search' => ['بحث', 'text'], 'year' => ['سنة الصنع', 'text'],
            'brand_id' => ['الماركة', 'select'], 'car_status' => ['حالة السيارة', 'select'],
            'condition' => ['جديدة/مستعملة', 'select'], 'offer' => ['نوع العرض', 'select'], 'car_id' => ['السيارة', 'select'],
            'user_id' => ['الموظف المسؤول', 'select'], 'supplier_id' => ['المورد', 'select'],
            'category_id' => ['التصنيف', 'select'], 'method' => ['طريقة الدفع', 'select'],
            'pay_status' => ['حالة الدفع', 'select'], 'status' => ['الحالة', 'select'], 'type' => ['النوع', 'select'],
            'hr_employee_id' => ['الموظف', 'select'], 'department_id' => ['القسم', 'select'],
            'job_title_id' => ['المسمى الوظيفي', 'select'], 'employment_type' => ['نوع التوظيف', 'select'],
            'account_id' => ['الحساب', 'select'], 'module' => ['القسم (الوحدة)', 'text'], 'fuel_type' => ['الوقود', 'select'],
        ];

        [$label, $type] = $labels[$key] ?? [$key, 'text'];

        return [
            'key' => $key,
            'label' => $label,
            'type' => $type,
            'options' => $type === 'select' ? ($options ?? self::options($key)) : [],
        ];
    }

    private static function options(string $key): array
    {
        return match ($key) {
            'brand_id' => Brand::orderBy('name')->pluck('name', 'id')->all(),
            'car_status' => CarStatus::options() + ['archived' => 'مؤرشفة'],
            'condition' => CarCondition::options(),
            'fuel_type' => FuelType::options(),
            'offer' => ['sale' => 'معروضة للبيع', 'rent' => 'متاحة للتأجير'],
            'car_id' => Car::withTrashed()->with(['brand', 'carModel'])->orderBy('internal_number')->get()
                ->mapWithKeys(fn ($c) => [$c->id => $c->internal_number.' - '.$c->displayName()])->all(),
            'user_id' => User::withTrashed()->orderBy('name')->pluck('name', 'id')->all(),
            'supplier_id' => Supplier::orderBy('name')->pluck('name', 'id')->all(),
            'category_id' => ExpenseCategory::orderBy('name')->pluck('name', 'id')->all(),
            'method' => SaleService::METHODS,
            'pay_status' => ['unpaid' => 'غير مدفوع', 'partial' => 'مدفوع جزئياً', 'paid' => 'مدفوع بالكامل'],
            'hr_employee_id' => Employee::withTrashed()->orderBy('full_name')->pluck('full_name', 'id')->all(),
            'department_id' => Department::orderBy('name')->pluck('name', 'id')->all(),
            'job_title_id' => JobTitle::orderBy('name')->pluck('name', 'id')->all(),
            'employment_type' => Employee::TYPES,
            'account_id' => FinancialAccount::where('is_postable', true)->orderBy('code')->get()
                ->mapWithKeys(fn ($a) => [$a->id => $a->code.' - '.$a->name])->all(),
            default => [],
        };
    }
}

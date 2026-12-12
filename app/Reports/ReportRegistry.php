<?php

namespace App\Reports;

use App\Models\User;

/** سجل التقارير المتاحة وتشغيلها بصلاحياتها وفلاترها. */
class ReportRegistry
{
    /** @var class-string<ReportGroup>[] */
    private const GROUPS = [
        CarReports::class, SalesReports::class, RentalReports::class, PurchaseReports::class,
        FinanceReports::class, EmployeeReports::class, SystemReports::class,
    ];

    /** @return array<string, array> key => definition (+ 'key', 'class') */
    public static function all(): array
    {
        $all = [];
        foreach (self::GROUPS as $class) {
            foreach ((new $class)->definitions() as $key => $def) {
                $all[$key] = $def + ['key' => $key, 'class' => $class];
            }
        }

        return $all;
    }

    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function canView(User $user, array $def): bool
    {
        return $user->can('reports.view') && $user->can($def['permission']);
    }

    /** @return array<string, array<int, array>> مجمعة حسب القسم */
    public static function accessible(User $user): array
    {
        $groups = [];
        foreach (self::all() as $def) {
            if (self::canView($user, $def)) {
                $groups[$def['group']][] = $def;
            }
        }

        return $groups;
    }

    /** تعريف الفلاتر مع خياراتها للعرض. */
    public static function filterDefinitions(array $def): array
    {
        $out = [];
        foreach ($def['filters'] as $k => $v) {
            if (is_int($k)) {
                $out[] = FilterCatalog::build($v);
            } else {
                $out[] = FilterCatalog::build($k, $v);
            }
        }

        return $out;
    }

    public static function run(string $key, array $input, User $user): array
    {
        $def = self::find($key);
        abort_unless($def && self::canView($user, $def), 403);

        $filters = FilterSet::make($input, $def['defaults'] ?? []);
        $result = (new $def['class'])->run($key, $filters, $user);

        return [$result, $filters, $def];
    }

    /** حقول مطلوبة لم تُملأ بعد. */
    public static function missingRequired(array $def, array $input): array
    {
        $missing = [];
        foreach ($def['required'] ?? [] as $key) {
            if (empty($input[$key])) {
                $missing[] = $key;
            }
        }

        return $missing;
    }
}

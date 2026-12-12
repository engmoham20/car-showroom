<?php

namespace App\Support;

final class PermissionRegistry
{
    public const SUPER_ADMIN = 'super-admin';

    public const ACTIONS = [
        'view' => 'عرض',
        'view_all' => 'عرض جميع السجلات',
        'create' => 'إضافة',
        'edit' => 'تعديل',
        'delete' => 'حذف',
        'approve' => 'اعتماد',
        'print' => 'طباعة',
        'export' => 'تصدير',
        'manage' => 'إدارة',
    ];

    /**
     * الوحدات وصلاحياتها. الاسم الكامل للصلاحية: module.action
     */
    public static function modules(): array
    {
        return [
            'cars' => ['label' => 'السيارات', 'actions' => ['view', 'create', 'edit', 'delete', 'print', 'export']],
            'brands' => ['label' => 'الماركات والموديلات', 'actions' => ['view', 'create', 'edit', 'delete']],
            'sales' => ['label' => 'المبيعات', 'actions' => ['view', 'view_all', 'create', 'edit', 'delete', 'approve', 'print', 'export']],
            'rentals' => ['label' => 'التأجير', 'actions' => ['view', 'view_all', 'create', 'edit', 'delete', 'approve', 'print', 'export']],
            'cashbox' => ['label' => 'الصندوق', 'actions' => ['view', 'create', 'edit', 'approve', 'manage', 'print', 'export']],
            'accounting' => ['label' => 'الحسابات والقيود', 'actions' => ['view', 'create', 'approve', 'export']],
            'expenses' => ['label' => 'المصروفات', 'actions' => ['view', 'view_all', 'create', 'edit', 'delete', 'approve', 'print', 'export']],
            'employees' => ['label' => 'الموظفون', 'actions' => ['view', 'create', 'edit', 'delete', 'manage', 'export']],
            'payroll' => ['label' => 'الرواتب والخصومات', 'actions' => ['view', 'create', 'edit', 'approve', 'print', 'export']],
            'suppliers' => ['label' => 'الموردون', 'actions' => ['view', 'create', 'edit', 'delete']],
            'purchases' => ['label' => 'المشتريات', 'actions' => ['view', 'create', 'edit', 'delete', 'approve', 'print', 'export']],
            'maintenance' => ['label' => 'الصيانة', 'actions' => ['view', 'create', 'edit', 'delete', 'approve', 'print']],
            'reports' => ['label' => 'التقارير', 'actions' => ['view', 'print', 'export']],
            'users' => ['label' => 'المستخدمون', 'actions' => ['view', 'create', 'edit', 'delete']],
            'roles' => ['label' => 'الأدوار والصلاحيات', 'actions' => ['view', 'create', 'edit', 'delete']],
            'activity_logs' => ['label' => 'سجل النشاطات', 'actions' => ['view', 'export']],
            'settings' => ['label' => 'الإعدادات', 'actions' => ['view', 'manage']],
            'backups' => ['label' => 'النسخ الاحتياطي', 'actions' => ['view', 'create', 'manage']],
        ];
    }

    /** @return string[] */
    public static function moduleNames(string $module): array
    {
        $def = self::modules()[$module] ?? null;
        if (! $def) {
            return [];
        }

        return array_map(fn (string $action) => $module.'.'.$action, $def['actions']);
    }

    /** @return string[] */
    public static function all(): array
    {
        $names = [];
        foreach (array_keys(self::modules()) as $module) {
            $names = array_merge($names, self::moduleNames($module));
        }

        return $names;
    }

    public static function actionLabel(string $permission): string
    {
        $action = substr($permission, (int) strpos($permission, '.') + 1);

        return self::ACTIONS[$action] ?? $action;
    }

    public static function roleLabel(string $name): string
    {
        return $name === self::SUPER_ADMIN ? 'مدير النظام' : $name;
    }

    /** قوالب أدوار جاهزة تُنشأ مرة واحدة ويمكن للمدير تعديلها. */
    public static function templates(): array
    {
        return [
            'مبيعات' => ['cars.view', 'sales.view', 'sales.create', 'sales.print', 'rentals.view'],
            'تأجير' => ['cars.view', 'rentals.view', 'rentals.create', 'rentals.print'],
            'أمين الصندوق' => ['cashbox.view', 'cashbox.create', 'cashbox.manage', 'cashbox.print', 'expenses.view', 'expenses.create'],
            'محاسب' => [
                'accounting.view', 'cashbox.view', 'cashbox.print', 'cashbox.export',
                'sales.view', 'sales.view_all', 'rentals.view', 'rentals.view_all',
                'expenses.view', 'expenses.view_all', 'payroll.view',
                'reports.view', 'reports.print', 'reports.export',
            ],
        ];
    }
}

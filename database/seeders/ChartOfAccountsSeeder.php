<?php

namespace Database\Seeders;

use App\Models\FinancialAccount;
use Illuminate\Database\Seeder;

class ChartOfAccountsSeeder extends Seeder
{
    public function run(): void
    {
        // [code, name, type, parent code, postable, system key]
        $rows = [
            ['1000', 'الأصول', 'asset', null, false, null],
            ['1110', 'الصندوق النقدي', 'asset', '1000', true, 'cash'],
            ['1120', 'الحساب البنكي', 'asset', '1000', true, 'bank'],
            ['1130', 'المحفظة الإلكترونية', 'asset', '1000', true, 'wallet'],
            ['1200', 'ذمم العملاء', 'asset', '1000', true, 'receivables'],
            ['1250', 'سلف الموظفين', 'asset', '1000', true, 'employee_advances'],
            ['1300', 'مخزون السيارات', 'asset', '1000', true, 'inventory'],

            ['2000', 'الالتزامات', 'liability', null, false, null],
            ['2100', 'ذمم الموردين', 'liability', '2000', true, 'suppliers_payable'],
            ['2200', 'تأمينات التأجير المستلمة', 'liability', '2000', true, 'rental_deposits'],
            ['2300', 'رواتب مستحقة', 'liability', '2000', true, 'payroll_payable'],

            ['3000', 'حقوق الملكية', 'equity', null, false, null],
            ['3100', 'رأس المال', 'equity', '3000', true, 'capital'],
            ['3200', 'أرباح محتجزة', 'equity', '3000', true, 'retained_earnings'],

            ['4000', 'الإيرادات', 'revenue', null, false, null],
            ['4100', 'إيرادات مبيعات السيارات', 'revenue', '4000', true, 'sales_revenue'],
            ['4200', 'إيرادات التأجير', 'revenue', '4000', true, 'rental_revenue'],
            ['4900', 'إيرادات أخرى', 'revenue', '4000', true, 'other_income'],
            ['4950', 'زيادة الصندوق', 'revenue', '4000', true, 'cash_surplus'],

            ['5000', 'المصروفات', 'expense', null, false, null],
            ['5100', 'تكلفة السيارات المباعة', 'expense', '5000', true, 'cogs'],
            ['5200', 'الرواتب والأجور', 'expense', '5000', true, 'salaries'],
            ['5300', 'مصروفات الصيانة', 'expense', '5000', true, 'maintenance_expense'],
            ['5400', 'الإيجارات', 'expense', '5000', true, null],
            ['5500', 'الكهرباء والمياه', 'expense', '5000', true, null],
            ['5600', 'مصروفات إدارية', 'expense', '5000', true, null],
            ['5700', 'إنترنت واتصالات', 'expense', '5000', true, null],
            ['5710', 'وقود', 'expense', '5000', true, null],
            ['5720', 'ضيافة', 'expense', '5000', true, null],
            ['5730', 'مصروفات سيارات', 'expense', '5000', true, null],
            ['5740', 'مصروفات موظفين', 'expense', '5000', true, null],
            ['5750', 'مشتريات ومستلزمات', 'expense', '5000', true, null],
            ['5900', 'مصروفات أخرى', 'expense', '5000', true, null],
            ['5950', 'عجز الصندوق', 'expense', '5000', true, 'cash_shortage'],
        ];

        $ids = [];

        foreach ($rows as [$code, $name, $type, $parentCode, $postable, $key]) {
            $account = FinancialAccount::firstOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'type' => $type,
                    'parent_id' => $parentCode ? ($ids[$parentCode] ?? null) : null,
                    'is_postable' => $postable,
                    'is_system' => true,
                    'is_active' => true,
                    'system_key' => $key,
                ]
            );
            $ids[$code] = $account->id;
        }
    }
}

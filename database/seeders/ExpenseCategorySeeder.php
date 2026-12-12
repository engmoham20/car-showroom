<?php

namespace Database\Seeders;

use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use Illuminate\Database\Seeder;

class ExpenseCategorySeeder extends Seeder
{
    public function run(): void
    {
        $map = [
            'رواتب' => '5200', 'صيانة' => '5300', 'إيجارات' => '5400', 'كهرباء ومياه' => '5500',
            'إنترنت واتصالات' => '5700', 'مشتريات' => '5750', 'وقود' => '5710', 'ضيافة' => '5720',
            'مصروفات إدارية' => '5600', 'مصروفات سيارات' => '5730', 'مصروفات موظفين' => '5740', 'أخرى' => '5900',
        ];

        foreach ($map as $name => $code) {
            $account = FinancialAccount::where('code', $code)->first();
            if ($account) {
                ExpenseCategory::firstOrCreate(['name' => $name], ['account_id' => $account->id, 'is_active' => true]);
            }
        }
    }
}

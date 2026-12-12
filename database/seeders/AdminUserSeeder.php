<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $username = Str::lower((string) env('ADMIN_USERNAME', 'admin'));

        if (User::withTrashed()->where('username', $username)->exists()) {
            return;
        }

        $password = (string) env('ADMIN_PASSWORD', '');
        $generated = false;
        if ($password === '') {
            $password = Str::password(14, symbols: false);
            $generated = true;
        }

        $email = trim((string) env('ADMIN_EMAIL', ''));

        $user = User::create([
            'name' => (string) env('ADMIN_NAME', 'مدير النظام'),
            'username' => $username,
            'email' => $email === '' ? null : Str::lower($email),
            'password' => $password,
            'is_active' => true,
        ]);
        $user->assignRole(PermissionRegistry::SUPER_ADMIN);

        if ($this->command) {
            $this->command->info("تم إنشاء مدير النظام. اسم المستخدم: {$username}");
            if ($generated) {
                $this->command->warn("كلمة المرور (تظهر مرة واحدة فقط): {$password}");
            }
        }
    }
}

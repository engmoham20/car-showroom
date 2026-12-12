<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class UserService
{
    public function create(User $actor, array $data): User
    {
        $this->assertCanAssignRole($actor, $data['role']);

        return DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'username' => Str::lower(trim($data['username'])),
                'email' => $this->normalizeEmail($data['email'] ?? null),
                'password' => $data['password'],
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
            $user->syncRoles([$data['role']]);

            ActivityLogger::log('create', 'users', $user, "إنشاء المستخدم {$user->username}", null, $this->snapshot($user));

            return $user;
        });
    }

    public function update(User $actor, User $user, array $data): User
    {
        $this->assertCanManage($actor, $user);
        $this->assertCanAssignRole($actor, $data['role']);

        $isSelf = $actor->is($user);
        $currentRole = $user->roles->first()?->name;
        $newActive = (bool) ($data['is_active'] ?? $user->is_active);

        if ($isSelf && ($data['role'] !== $currentRole || $newActive !== (bool) $user->is_active)) {
            throw new BusinessRuleException('لا يمكنك تغيير دورك أو حالة حسابك بنفسك.');
        }

        if ($user->isSuperAdmin() && ($data['role'] !== PermissionRegistry::SUPER_ADMIN || ! $newActive)) {
            $this->assertNotLastSuperAdmin($user);
        }

        return DB::transaction(function () use ($user, $data, $newActive) {
            $user = User::lockForUpdate()->findOrFail($user->id);
            $old = $this->snapshot($user);

            $payload = [
                'name' => $data['name'],
                'username' => Str::lower(trim($data['username'])),
                'email' => $this->normalizeEmail($data['email'] ?? null),
                'is_active' => $newActive,
            ];
            if (! empty($data['password'])) {
                $payload['password'] = $data['password'];
            }

            $user->update($payload);
            $user->syncRoles([$data['role']]);
            $user->load('roles');

            ActivityLogger::log('update', 'users', $user, "تعديل المستخدم {$user->username}", $old, $this->snapshot($user));

            return $user;
        });
    }

    public function setActive(User $actor, User $user, bool $active): void
    {
        $this->assertCanManage($actor, $user);

        if (! $active) {
            if ($actor->is($user)) {
                throw new BusinessRuleException('لا يمكنك تعطيل حسابك بنفسك.');
            }
            if ($user->isSuperAdmin()) {
                $this->assertNotLastSuperAdmin($user);
            }
        }

        DB::transaction(function () use ($user, $active) {
            $old = ['is_active' => (bool) $user->is_active];
            $user->update(['is_active' => $active]);

            ActivityLogger::log(
                $active ? 'activate' : 'deactivate',
                'users',
                $user,
                ($active ? 'تفعيل' : 'تعطيل')." المستخدم {$user->username}",
                $old,
                ['is_active' => $active],
            );
        });
    }

    /** يعيد كلمة المرور الجديدة المولدة لعرضها مرة واحدة. */
    public function resetPassword(User $actor, User $user): string
    {
        $this->assertCanManage($actor, $user);

        $password = Str::password(12, symbols: false);

        DB::transaction(function () use ($user, $password) {
            $user->update(['password' => $password]);
            ActivityLogger::log('reset_password', 'users', $user, "إعادة تعيين كلمة مرور {$user->username}");
        });

        return $password;
    }

    public function delete(User $actor, User $user): void
    {
        $this->assertCanManage($actor, $user);

        if ($actor->is($user)) {
            throw new BusinessRuleException('لا يمكنك حذف حسابك بنفسك.');
        }
        if ($user->isSuperAdmin()) {
            $this->assertNotLastSuperAdmin($user);
        }

        DB::transaction(function () use ($user) {
            $old = $this->snapshot($user);
            $user->update(['is_active' => false]);
            $user->delete();

            ActivityLogger::log('delete', 'users', $user, "حذف المستخدم {$user->username}", $old, null);
        });
    }

    private function assertCanManage(User $actor, User $target): void
    {
        if ($target->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            throw new BusinessRuleException('لا تملك صلاحية إدارة حساب مدير النظام.');
        }
    }

    private function assertCanAssignRole(User $actor, string $role): void
    {
        if ($role === PermissionRegistry::SUPER_ADMIN && ! $actor->isSuperAdmin()) {
            throw new BusinessRuleException('لا تملك صلاحية منح دور مدير النظام.');
        }
        if (! Role::where('name', $role)->where('guard_name', 'web')->exists()) {
            throw new BusinessRuleException('الدور المحدد غير موجود.');
        }
    }

    private function assertNotLastSuperAdmin(User $target): void
    {
        $others = User::role(PermissionRegistry::SUPER_ADMIN)
            ->where('is_active', true)
            ->where('id', '!=', $target->id)
            ->count();

        if ($others === 0) {
            throw new BusinessRuleException('لا يمكن تنفيذ العملية لأنه آخر مدير نظام فعّال.');
        }
    }

    private function normalizeEmail(?string $email): ?string
    {
        $email = $email === null ? '' : Str::lower(trim($email));

        return $email === '' ? null : $email;
    }

    private function snapshot(User $user): array
    {
        return [
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'is_active' => (bool) $user->is_active,
            'role' => $user->roles->first()?->name,
        ];
    }
}

<?php

namespace App\Livewire\Users;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\User;
use App\Services\UserService;
use App\Support\PermissionRegistry;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Component;
use Spatie\Permission\Models\Role;

class Form extends Component
{
    use AuthorizesPermissions;

    public ?int $userId = null;

    public string $name = '';

    public string $username = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $role = '';

    public bool $is_active = true;

    public function mount(?int $userId = null): void
    {
        $this->userId = $userId;

        if ($userId === null) {
            $this->ensureCan('users.create');

            return;
        }

        $this->ensureCan('users.edit');
        $user = User::with('roles')->findOrFail($userId);
        abort_if($user->isSuperAdmin() && ! auth()->user()->isSuperAdmin(), 403);

        $this->name = $user->name;
        $this->username = (string) $user->username;
        $this->email = (string) $user->email;
        $this->role = $user->roles->first()?->name ?? '';
        $this->is_active = (bool) $user->is_active;
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'username' => [
                'required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9._-]+$/',
                Rule::unique('users', 'username')->ignore($this->userId),
            ],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('users', 'email')->ignore($this->userId)],
            'password' => $this->userId
                ? ['nullable', 'confirmed', PasswordRule::min(8)->letters()->numbers()]
                : ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
            'role' => ['required', 'string', Rule::exists('roles', 'name')],
            'is_active' => ['boolean'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => 'الاسم',
            'username' => 'اسم المستخدم',
            'email' => 'البريد الإلكتروني',
            'password' => 'كلمة المرور',
            'role' => 'الدور',
        ];
    }

    public function save(UserService $service)
    {
        $this->ensureCan($this->userId ? 'users.edit' : 'users.create');

        $this->username = Str::lower(trim($this->username));
        $this->email = Str::lower(trim($this->email));
        $data = $this->validate();
        $actor = auth()->user();

        try {
            if ($this->userId) {
                $service->update($actor, User::findOrFail($this->userId), $data);
                $message = 'تم تحديث المستخدم بنجاح';
            } else {
                $service->create($actor, $data);
                $message = 'تم إنشاء المستخدم بنجاح';
            }
        } catch (BusinessRuleException $e) {
            $this->addError('role', $e->getMessage());

            return;
        }

        session()->flash('success', $message);

        return $this->redirectRoute('users.index');
    }

    public function render()
    {
        $actorIsSuper = auth()->user()->isSuperAdmin();

        return view('livewire.users.form', [
            'roles' => Role::orderBy('name')
                ->when(! $actorIsSuper, fn ($q) => $q->where('name', '!=', PermissionRegistry::SUPER_ADMIN))
                ->get(),
            'title' => $this->userId ? 'تعديل مستخدم' : 'إضافة مستخدم',
        ])->title($this->userId ? 'تعديل مستخدم' : 'إضافة مستخدم');
    }
}

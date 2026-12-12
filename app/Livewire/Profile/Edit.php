<?php

namespace App\Livewire\Profile;

use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('الملف الشخصي')]
class Edit extends Component
{
    public string $name = '';

    public string $email = '';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        $user = auth()->user();
        $this->name = $user->name;
        $this->email = (string) $user->email;
    }

    public function updateProfile(): void
    {
        $user = auth()->user();
        $this->email = Str::lower(trim($this->email));

        $data = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
        ], [], ['name' => 'الاسم', 'email' => 'البريد الإلكتروني']);

        $old = ['name' => $user->name, 'email' => $user->email];
        $user->update([
            'name' => $data['name'],
            'email' => $data['email'] === '' ? null : $data['email'],
        ]);

        ActivityLogger::log('update_profile', 'profile', $user, 'تحديث الملف الشخصي', $old, ['name' => $user->name, 'email' => $user->email]);
        $this->dispatch('notify', type: 'success', message: 'تم تحديث البيانات');
    }

    public function updatePassword(): void
    {
        $user = auth()->user();

        $this->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ], [], ['current_password' => 'كلمة المرور الحالية', 'password' => 'كلمة المرور الجديدة']);

        if (! Hash::check($this->current_password, $user->password)) {
            $this->addError('current_password', 'كلمة المرور الحالية غير صحيحة.');

            return;
        }

        $user->update(['password' => $this->password]);
        ActivityLogger::log('change_password', 'profile', $user, 'تغيير كلمة المرور');

        $this->reset(['current_password', 'password', 'password_confirmation']);
        $this->dispatch('notify', type: 'success', message: 'تم تغيير كلمة المرور');
    }

    public function render()
    {
        return view('livewire.profile.edit');
    }
}

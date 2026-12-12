<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.guest')]
#[Title('تسجيل الدخول')]
class Login extends Component
{
    public string $login = '';

    public string $password = '';

    public bool $remember = false;

    public function authenticate()
    {
        $this->validate([
            'login' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string'],
        ]);

        $this->ensureNotRateLimited();

        $identifier = Str::lower(trim($this->login));
        $field = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        $attempted = Auth::attempt([
            $field => $identifier,
            'password' => $this->password,
            'is_active' => true,
        ], $this->remember);

        if (! $attempted) {
            RateLimiter::hit($this->throttleKey(), 300);

            $known = User::where($field, $identifier)->first();
            ActivityLogger::log('login_failed', 'auth', $known, 'محاولة دخول فاشلة', null, null, $known?->id);

            throw ValidationException::withMessages([
                'login' => 'بيانات الدخول غير صحيحة أو الحساب معطل.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        session()->regenerate();

        $user = Auth::user();
        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => request()->ip(),
        ])->saveQuietly();

        ActivityLogger::log('login', 'auth', $user, 'تسجيل دخول', null, null, $user->id);

        return $this->redirectIntended(default: route('dashboard'));
    }

    protected function ensureNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'login' => 'محاولات كثيرة. حاول مرة أخرى بعد '.ceil($seconds / 60).' دقيقة.',
        ]);
    }

    protected function throttleKey(): string
    {
        return Str::lower(trim($this->login)).'|'.request()->ip();
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}

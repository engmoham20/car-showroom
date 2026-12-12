<?php

namespace App\Providers;

use App\Support\PermissionRegistry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Carbon::setLocale(app()->getLocale());
        Livewire::useScriptTagAttributes(['defer' => true]);

        // مدير النظام يملك جميع الصلاحيات.
        Gate::before(function ($user, $ability) {
            return $user->hasRole(PermissionRegistry::SUPER_ADMIN) ? true : null;
        });
    }
}

<?php

namespace App\Livewire\Concerns;

trait AuthorizesPermissions
{
    protected function ensureCan(string $permission): void
    {
        abort_unless(auth()->check() && auth()->user()->can($permission), 403);
    }
}

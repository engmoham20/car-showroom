<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected $fillable = ['name', 'phone', 'email', 'address', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class)->orderByDesc('id');
    }

    public function maintenanceRecords(): HasMany
    {
        return $this->hasMany(MaintenanceRecord::class)->orderByDesc('id');
    }

    /** الرصيد المستحق للمورد = مشتريات سارية + صيانة منجزة − المدفوع. */
    public function balanceMinor(): int
    {
        $p = $this->purchases()->where('status', 'open')->get(['total_amount', 'paid_amount']);
        $m = $this->maintenanceRecords()->where('status', 'completed')->get(['cost', 'paid_amount']);

        return $p->sum(fn ($x) => Money::toMinor($x->total_amount) - Money::toMinor($x->paid_amount))
            + $m->sum(fn ($x) => Money::toMinor($x->cost) - Money::toMinor($x->paid_amount));
    }
}

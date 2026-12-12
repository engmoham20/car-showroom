<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalInspection extends Model
{
    protected $fillable = [
        'rental_contract_id', 'type', 'odometer', 'fuel_level', 'condition_notes', 'damages',
        'inspected_by', 'inspected_at',
    ];

    protected function casts(): array
    {
        return ['inspected_at' => 'datetime'];
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by')->withTrashed();
    }
}

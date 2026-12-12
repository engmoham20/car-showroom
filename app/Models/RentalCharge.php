<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RentalCharge extends Model
{
    protected $fillable = ['rental_contract_id', 'type', 'amount', 'description', 'journal_entry_id', 'user_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}

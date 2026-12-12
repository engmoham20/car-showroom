<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdvanceRepayment extends Model
{
    protected $fillable = ['employee_advance_id', 'payroll_item_id', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}

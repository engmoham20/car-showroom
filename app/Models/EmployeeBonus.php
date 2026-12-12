<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeBonus extends Model
{
    protected $fillable = ['employee_id', 'amount', 'reason', 'bonus_date', 'status', 'payroll_item_id', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'bonus_date' => 'date'];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }
}

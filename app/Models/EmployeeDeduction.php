<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeDeduction extends Model
{
    public const TYPES = ['absence' => 'غياب', 'penalty' => 'جزاء', 'damage' => 'تعويض أضرار', 'other' => 'أخرى'];

    protected $fillable = [
        'employee_id', 'amount', 'type', 'reason', 'deduction_date', 'credit_to',
        'source_type', 'source_id', 'status', 'payroll_item_id', 'created_by',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'deduction_date' => 'date'];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }
}

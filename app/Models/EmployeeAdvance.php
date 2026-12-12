<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

class EmployeeAdvance extends Model
{
    protected $fillable = [
        'employee_id', 'amount', 'advance_date', 'method', 'installment', 'repaid_amount',
        'status', 'notes', 'journal_entry_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'installment' => 'decimal:2',
            'repaid_amount' => 'decimal:2',
            'advance_date' => 'date',
        ];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function remainingMinor(): int
    {
        return Money::toMinor($this->amount) - Money::toMinor($this->repaid_amount);
    }
}

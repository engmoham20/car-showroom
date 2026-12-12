<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollItem extends Model
{
    protected $fillable = [
        'payroll_id', 'employee_id', 'base_salary', 'allowances_total', 'bonuses_total', 'gross',
        'deductions_expense', 'deductions_receivable', 'advances_total', 'net', 'paid_amount', 'allowances_detail',
    ];

    protected function casts(): array
    {
        return [
            'base_salary' => 'decimal:2',
            'allowances_total' => 'decimal:2',
            'bonuses_total' => 'decimal:2',
            'gross' => 'decimal:2',
            'deductions_expense' => 'decimal:2',
            'deductions_receivable' => 'decimal:2',
            'advances_total' => 'decimal:2',
            'net' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'allowances_detail' => 'array',
        ];
    }

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PayrollPayment::class)->orderBy('payment_date')->orderBy('id');
    }

    public function deductionsTotalMinor(): int
    {
        return Money::toMinor($this->deductions_expense) + Money::toMinor($this->deductions_receivable);
    }

    public function remainingMinor(): int
    {
        return Money::toMinor($this->net) - Money::toMinor($this->paid_amount);
    }
}

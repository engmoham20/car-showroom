<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Expense extends Model
{
    public const POSTED = 'posted';

    public const VOIDED = 'voided';

    protected $fillable = [
        'expense_number', 'category_id', 'amount', 'expense_date', 'description', 'method', 'car_id',
        'employee_id', 'deduct_from_salary', 'deduction_id', 'journal_entry_id', 'status',
        'void_reason', 'voided_by', 'voided_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expense_date' => 'date',
            'deduct_from_salary' => 'boolean',
            'voided_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id');
    }

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class)->withTrashed();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function deduction(): BelongsTo
    {
        return $this->belongsTo(EmployeeDeduction::class, 'deduction_id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderByDesc('id');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->can('expenses.view_all') ? $query : $query->where('created_by', $user->id);
    }
}

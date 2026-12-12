<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'invoice_number', 'sale_date', 'car_id', 'buyer_name', 'buyer_phone', 'buyer_id_number',
        'buyer_address', 'list_price', 'discount', 'final_amount', 'paid_amount', 'cost_at_sale',
        'status', 'notes', 'employee_id', 'created_by', 'sale_journal_entry_id',
        'cancelled_by', 'cancelled_at', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'sale_date' => 'date',
            'list_price' => 'decimal:2',
            'discount' => 'decimal:2',
            'final_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'cost_at_sale' => 'decimal:2',
            'cancelled_at' => 'datetime',
        ];
    }

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class)->withTrashed();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function saleEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'sale_journal_entry_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class)->orderBy('payment_date')->orderBy('id');
    }

    public function remainingMinor(): int
    {
        return Money::toMinor($this->final_amount) - Money::toMinor($this->paid_amount);
    }

    public function paymentStatus(): string
    {
        $paid = Money::toMinor($this->paid_amount);

        if ($paid <= 0) {
            return 'unpaid';
        }

        return $paid >= Money::toMinor($this->final_amount) ? 'paid' : 'partial';
    }

    /** المستخدم بدون صلاحية view_all يرى عملياته فقط. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->can('sales.view_all') ? $query : $query->where('employee_id', $user->id);
    }
}

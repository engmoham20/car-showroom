<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RentalContract extends Model
{
    public const RESERVED = 'reserved';

    public const ACTIVE = 'active';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'contract_number', 'car_id', 'renter_name', 'renter_phone', 'renter_id_number', 'renter_address',
        'license_number', 'start_at', 'end_at', 'days', 'daily_rate', 'subtotal', 'discount', 'total_amount',
        'paid_amount', 'charges_total', 'deposit_amount', 'deposit_received', 'deposit_applied',
        'deposit_refunded', 'status', 'terms', 'notes', 'odometer_out', 'odometer_in', 'pickup_at',
        'returned_at', 'employee_id', 'created_by', 'rental_journal_entry_id', 'cancelled_by',
        'cancelled_at', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'pickup_at' => 'datetime',
            'returned_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'daily_rate' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'charges_total' => 'decimal:2',
            'deposit_amount' => 'decimal:2',
            'deposit_received' => 'decimal:2',
            'deposit_applied' => 'decimal:2',
            'deposit_refunded' => 'decimal:2',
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

    public function payments(): HasMany
    {
        return $this->hasMany(RentalPayment::class)->orderBy('payment_date')->orderBy('id');
    }

    public function charges(): HasMany
    {
        return $this->hasMany(RentalCharge::class)->orderBy('id');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(RentalInspection::class)->orderBy('id');
    }

    /** المستحق على المستأجر = الإيجار + الرسوم − المدفوع − التأمين المخصوم. */
    public function balanceDueMinor(): int
    {
        return Money::toMinor($this->total_amount) + Money::toMinor($this->charges_total)
            - Money::toMinor($this->paid_amount) - Money::toMinor($this->deposit_applied);
    }

    /** التأمين المحتجز حالياً لدى المعرض. */
    public function depositHeldMinor(): int
    {
        return Money::toMinor($this->deposit_received) - Money::toMinor($this->deposit_applied)
            - Money::toMinor($this->deposit_refunded);
    }

    public function depositRemainingMinor(): int
    {
        return Money::toMinor($this->deposit_amount) - Money::toMinor($this->deposit_received);
    }

    public function isOverdue(): bool
    {
        return $this->status === self::ACTIVE && $this->end_at->lt(now());
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->can('rentals.view_all') ? $query : $query->where('employee_id', $user->id);
    }
}

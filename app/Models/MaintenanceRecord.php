<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class MaintenanceRecord extends Model
{
    public const OPEN = 'open';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const TYPES = [
        'routine' => 'صيانة دورية', 'repair' => 'إصلاح أعطال', 'bodywork' => 'سمكرة ودهان',
        'inspection' => 'فحص', 'other' => 'أخرى',
    ];

    protected $fillable = [
        'record_number', 'car_id', 'type', 'description', 'supplier_id', 'workshop_name', 'maintenance_date',
        'completed_at', 'cost', 'paid_amount', 'capitalize', 'status', 'notes', 'journal_entry_id',
        'created_by', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'maintenance_date' => 'date',
            'completed_at' => 'datetime',
            'cost' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'capitalize' => 'boolean',
        ];
    }

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class)->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function payments(): MorphMany
    {
        return $this->morphMany(SupplierPayment::class, 'payable')->orderBy('payment_date')->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderByDesc('id');
    }

    public function payableTotalMinor(): int
    {
        return Money::toMinor($this->cost);
    }

    public function remainingMinor(): int
    {
        return $this->payableTotalMinor() - Money::toMinor($this->paid_amount);
    }

    public function isPayable(): bool
    {
        return $this->status === self::COMPLETED;
    }

    public function payableSourceType(): string
    {
        return 'maintenance_payment';
    }

    public function payableLabel(): string
    {
        return "سجل الصيانة {$this->record_number}";
    }
}

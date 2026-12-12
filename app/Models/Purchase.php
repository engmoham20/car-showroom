<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Purchase extends Model
{
    public const OPEN = 'open';

    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'purchase_number', 'type', 'supplier_id', 'purchase_date', 'category_id', 'car_id', 'subtotal',
        'discount', 'total_amount', 'paid_amount', 'status', 'notes', 'journal_entry_id', 'created_by',
        'cancelled_by', 'cancelled_at', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'cancelled_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id');
    }

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class)->orderBy('id');
    }

    public function payments(): MorphMany
    {
        return $this->morphMany(SupplierPayment::class, 'payable')->orderBy('payment_date')->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderByDesc('id');
    }

    // واجهة الذمم الدائنة المشتركة مع الصيانة
    public function payableTotalMinor(): int
    {
        return Money::toMinor($this->total_amount);
    }

    public function remainingMinor(): int
    {
        return $this->payableTotalMinor() - Money::toMinor($this->paid_amount);
    }

    public function isPayable(): bool
    {
        return $this->status === self::OPEN;
    }

    public function payableSourceType(): string
    {
        return 'purchase_payment';
    }

    public function payableLabel(): string
    {
        return "فاتورة الشراء {$this->purchase_number}";
    }
}

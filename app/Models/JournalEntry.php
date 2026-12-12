<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * قيد يومي غير قابل للتعديل أو الحذف. التصحيح يتم بقيد عكسي فقط.
 */
class JournalEntry extends Model
{
    public const STATUS_POSTED = 'posted';

    public const STATUS_REVERSED = 'reversed';

    protected $fillable = [
        'entry_number', 'entry_date', 'description', 'status', 'is_manual',
        'source_type', 'source_id', 'reversal_of_id', 'reversed_by_id',
        'cashbox_session_id', 'total_amount', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'is_manual' => 'boolean',
            'total_amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        // يُسمح فقط بتحديث حالة القيد عند عكسه.
        static::updating(function (JournalEntry $entry) {
            $changed = array_keys($entry->getDirty());

            return array_diff($changed, ['status', 'reversed_by_id', 'updated_at']) === [] ? null : false;
        });
        static::deleting(fn () => false);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}

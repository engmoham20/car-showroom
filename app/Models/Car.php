<?php

namespace App\Models;

use App\Enums\BodyType;
use App\Enums\CarCondition;
use App\Enums\CarStatus;
use App\Enums\FuelType;
use App\Enums\Transmission;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Car extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'internal_number', 'brand_id', 'car_model_id', 'year', 'color', 'vin', 'plate_number',
        'body_type', 'trim', 'origin_country', 'engine_type', 'engine_capacity', 'fuel_type',
        'transmission', 'cylinders', 'seats', 'doors', 'mileage', 'condition',
        'purchase_price', 'extra_costs', 'sale_price', 'rent_daily', 'rent_weekly', 'rent_monthly', 'rent_deposit', 'prep_costs',
        'is_for_sale', 'is_for_rent', 'description', 'internal_notes', 'purchase_date',
        'supplier_name', 'status', 'purchase_journal_entry_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => CarStatus::class,
            'fuel_type' => FuelType::class,
            'transmission' => Transmission::class,
            'body_type' => BodyType::class,
            'condition' => CarCondition::class,
            'purchase_price' => 'decimal:2',
            'extra_costs' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'rent_daily' => 'decimal:2',
            'rent_weekly' => 'decimal:2',
            'rent_monthly' => 'decimal:2',
            'rent_deposit' => 'decimal:2',
            'prep_costs' => 'decimal:2',
            'is_for_sale' => 'boolean',
            'is_for_rent' => 'boolean',
            'purchase_date' => 'date',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function carModel(): BelongsTo
    {
        return $this->belongsTo(CarModel::class, 'car_model_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function purchaseEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'purchase_journal_entry_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(CarImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CarDocument::class)->orderByDesc('id');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class)->orderByDesc('id');
    }

    public function rentals(): HasMany
    {
        return $this->hasMany(RentalContract::class)->orderByDesc('id');
    }

    public function maintenanceRecords(): HasMany
    {
        return $this->hasMany(MaintenanceRecord::class)->orderByDesc('id');
    }

    public function displayName(): string
    {
        return trim(($this->brand?->name ?? '').' '.($this->carModel?->name ?? '').' '.$this->year);
    }

    /** التكلفة الفعلية الحالية = سعر الشراء + التكاليف الإضافية (تُضاف الصيانة لاحقاً). */
    public function totalCostMinor(): int
    {
        return Money::toMinor($this->purchase_price) + Money::toMinor($this->extra_costs) + Money::toMinor($this->prep_costs);
    }

    public function coverUrl(): ?string
    {
        $image = $this->images->firstWhere('is_primary', true) ?? $this->images->first();

        return $image ? Storage::disk('public')->url($image->path) : null;
    }

    public function coverThumbnailUrl(): ?string
    {
        $image = $this->images->firstWhere('is_primary', true) ?? $this->images->first();

        return $image?->thumbnailUrl();
    }
}

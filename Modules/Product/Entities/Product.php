<?php

namespace Modules\Product\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Schema;
use Modules\Product\Notifications\NotifyQuantityAlert;
use Modules\Product\Support\StockUnitFormatter;
use Modules\Setting\Entities\TaxIndustryGroup;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Product extends Model implements HasMedia
{

    use HasFactory, InteractsWithMedia, LogsActivity;

    protected $guarded = [];

    protected $casts = [
        'is_online' => 'boolean',
    ];

    protected $with = ['media'];

    public function category() {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }

    public function taxIndustryGroup() {
        return $this->belongsTo(TaxIndustryGroup::class, 'tax_industry_group_id', 'id');
    }

    /**
     * Resolve effective tax industry group:
     * 1. Product's explicit tax_industry_group_id
     * 2. Category's tax_industry_group_id
     * 3. Default TaxIndustryGroup (is_default = true)
     */
    public function resolveEffectiveTaxIndustryGroup(): ?TaxIndustryGroup
    {
        if (!empty($this->tax_industry_group_id)) {
            $direct = $this->relationLoaded('taxIndustryGroup')
                ? $this->taxIndustryGroup
                : $this->taxIndustryGroup()->first();
            if ($direct !== null) {
                return $direct;
            }
        }

        $category = $this->relationLoaded('category')
            ? $this->category
            : ($this->category_id ? $this->category()->first() : null);

        if ($category !== null && !empty($category->tax_industry_group_id)) {
            $inherited = $category->relationLoaded('taxIndustryGroup')
                ? $category->taxIndustryGroup
                : $category->taxIndustryGroup()->first();
            if ($inherited !== null) {
                return $inherited;
            }
        }

        if (!Schema::hasTable('tax_industry_groups')) {
            return null;
        }

        return TaxIndustryGroup::query()
            ->where('is_default', true)
            ->orderByDesc('is_active')
            ->first();
    }

    public function stockMovements() {
        return $this->hasMany(StockMovement::class, 'product_id', 'id');
    }

    public function units() {
        return $this->hasMany(ProductUnit::class, 'product_id', 'id')
            ->orderBy('ratio')
            ->orderBy('id');
    }

    public function productAttributes() {
        return $this->hasMany(ProductAttribute::class, 'product_id', 'id')
            ->orderBy('position')
            ->orderBy('id');
    }

    public function variants() {
        return $this->hasMany(ProductVariant::class, 'product_id', 'id')
            ->orderBy('id');
    }

    public function activeVariants() {
        return $this->hasMany(ProductVariant::class, 'product_id', 'id')
            ->where('is_active', true)
            ->orderBy('id');
    }

    public function registerMediaCollections(): void {
        $this->addMediaCollection('images')
            ->useFallbackUrl('/images/fallback_product_image.png');
    }

    public function registerMediaConversions(Media $media = null): void {
        $this->addMediaConversion('thumb')
            ->width(50)
            ->height(50);
    }

    public function setProductCostAttribute($value) {
        $this->attributes['product_cost'] = ($value * 100);
    }

    public function getProductCostAttribute($value) {
        return ($value / 100);
    }

    public function setProductPriceAttribute($value) {
        $this->attributes['product_price'] = ($value * 100);
    }

    public function getProductPriceAttribute($value) {
        return ($value / 100);
    }

    public function setProductDiscountAmountAttribute($value) {
        $this->attributes['product_discount_amount'] = ((int) $value * 100);
    }

    public function getProductDiscountAmountAttribute($value) {
        return ($value / 100);
    }

    /**
     * Compute the effective selling price in whole VND after product-level discount.
     * Percentage discount takes precedence when both percentage and fixed amount are > 0.
     */
    public function getEffectivePrice(): int {
        $basePrice = (int) round($this->product_price);

        if ((int) $this->product_is_discount === 1) {
            $discountPercentage = (int) $this->product_discount_percentage;
            $discountAmount = (int) round($this->product_discount_amount);

            if ($discountPercentage > 0) {
                return max(0, (int) round($basePrice * (100 - $discountPercentage) / 100));
            }

            if ($discountAmount > 0) {
                return max(0, $basePrice - $discountAmount);
            }
        }

        return $basePrice;
    }

    public function getEffectivePriceForUnit(?ProductUnit $unit = null): int {
        if ($unit === null || ((int) $unit->ratio === 1 && (int) round($unit->price) === (int) round($this->product_price))) {
            return $this->getEffectivePrice();
        }

        $unitBasePrice = (int) round($unit->price);
        if ((int) $this->product_is_discount === 1) {
            $discountPercentage = (int) $this->product_discount_percentage;
            if ($discountPercentage > 0) {
                return max(0, (int) round($unitBasePrice * (100 - $discountPercentage) / 100));
            }
        }

        return $unitBasePrice;
    }

    public function formatStockQuantity(int $quantity): string {
        $loadedUnits = $this->relationLoaded('units') ? $this->units : $this->units()->get();
        return StockUnitFormatter::format($quantity, $loadedUnits, $this->product_unit);
    }

    public function getFormattedStockAttribute(): string {
        return $this->formatStockQuantity((int) ($this->product_quantity ?? 0));
    }

    public function getActivitylogOptions(): LogOptions {
        return LogOptions::defaults()
            ->useLogName('product')
            ->logAll()
            ->logExcept(['created_at', 'updated_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected static function newFactory() {
        return \Modules\Product\Database\factories\ProductFactory::new();
    }
    /**
     * Tables whose rows are business/inventory history for a product. A product referenced by any of them
     * must not be deleted (deactivate it instead), otherwise stock cards and documents lose their history.
     *
     * @var array<int, string>
     */
    public const HISTORY_TABLES = [
        'stock_movements',
        'sale_details',
        'purchase_details',
        'sale_return_details',
        'purchase_return_details',
        'quotation_details',
        'adjusted_products',
        'stocktake_items',
        'stock_write_off_items',
    ];

    public function hasTransactionHistory(): bool
    {
        foreach (self::HISTORY_TABLES as $table) {
            if (\Illuminate\Support\Facades\Schema::hasTable($table)
                && \Illuminate\Support\Facades\DB::table($table)->where('product_id', $this->id)->exists()) {
                return true;
            }
        }

        return false;
    }
}

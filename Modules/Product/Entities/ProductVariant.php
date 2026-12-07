<?php

namespace Modules\Product\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductVariant extends Model
{
    protected $table = 'product_variants';

    protected $guarded = [];

    protected $casts = [
        'product_id' => 'integer',
        'attributes' => 'array',
        'quantity' => 'integer',
        'is_active' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'id');
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'variant_id', 'id');
    }

    public function setPriceAttribute($value): void
    {
        $this->attributes['price'] = (int) round(((float) $value) * 100);
    }

    public function getPriceAttribute($value): float|int
    {
        return ((int) $value) / 100;
    }

    public function setCostAttribute($value): void
    {
        $this->attributes['cost'] = (int) round(((float) $value) * 100);
    }

    public function getCostAttribute($value): float|int
    {
        return ((int) $value) / 100;
    }

    public function getEffectivePrice(?Product $parentProduct = null, ?ProductUnit $unit = null): int
    {
        $ratio = $unit ? max(1, (int) $unit->ratio) : 1;
        $basePrice = ((int) round($this->price)) * $ratio;

        $parent = $parentProduct ?? ($this->relationLoaded('product') ? $this->product : null);
        if ($parent && (int) $parent->product_is_discount === 1) {
            $discountPercentage = (int) $parent->product_discount_percentage;
            $discountAmount = (int) round($parent->product_discount_amount);

            if ($discountPercentage > 0) {
                return max(0, (int) round($basePrice * (100 - $discountPercentage) / 100));
            }

            if ($discountAmount > 0 && $ratio === 1) {
                return max(0, $basePrice - $discountAmount);
            }
        }

        return $basePrice;
    }
}

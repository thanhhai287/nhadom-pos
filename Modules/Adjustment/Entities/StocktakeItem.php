<?php

namespace Modules\Adjustment\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductVariant;

class StocktakeItem extends Model
{
    protected $table = 'stocktake_items';

    protected $guarded = [];

    protected $casts = [
        'stocktake_id' => 'integer',
        'product_id' => 'integer',
        'variant_id' => 'integer',
        'variant_key' => 'integer',
        'system_quantity_initial' => 'integer',
        'system_quantity' => 'integer',
        'in_progress_delta' => 'integer',
        'counted_quantity' => 'integer',
        'difference_quantity' => 'integer',
        'is_counted' => 'boolean',
        'counted_at' => 'datetime',
        'counted_system_quantity' => 'integer',
    ];

    public function stocktake(): BelongsTo
    {
        return $this->belongsTo(Stocktake::class, 'stocktake_id', 'id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id', 'id');
    }

    public function getUnitCostAttribute($value): float|int
    {
        return ((int) $value) / 100;
    }

    public function getDifferenceValueAttribute($value): float|int
    {
        return ((int) $value) / 100;
    }
}

<?php

namespace Modules\Adjustment\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductVariant;

class StockWriteOffItem extends Model
{
    protected $table = 'stock_write_off_items';

    protected $guarded = [];

    protected $casts = [
        'stock_write_off_id' => 'integer',
        'product_id' => 'integer',
        'variant_id' => 'integer',
        'quantity' => 'integer',
    ];

    public function writeOff(): BelongsTo
    {
        return $this->belongsTo(StockWriteOff::class, 'stock_write_off_id', 'id');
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

    public function getSubTotalAttribute($value): float|int
    {
        return ((int) $value) / 100;
    }
}

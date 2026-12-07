<?php

namespace Modules\Product\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceListItem extends Model
{
    protected $table = 'price_list_items';

    protected $guarded = [];

    protected $casts = [
        'price_list_id' => 'integer',
        'product_id' => 'integer',
        'product_unit_id' => 'integer',
        'variant_id' => 'integer',
        'min_quantity' => 'integer',
    ];

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class, 'price_list_id', 'id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'product_unit_id', 'id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id', 'id');
    }

    public function setPriceAttribute($value): void
    {
        $this->attributes['price'] = (int) round(((float) $value) * 100);
    }

    public function getPriceAttribute($value): float|int
    {
        return ((int) $value) / 100;
    }
}

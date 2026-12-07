<?php

namespace Modules\Product\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductUnit extends Model
{
    protected $table = 'product_units';

    protected $guarded = [];

    protected $casts = [
        'product_id' => 'integer',
        'ratio' => 'integer',
        'is_default_sale' => 'boolean',
        'is_default_purchase' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'id');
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

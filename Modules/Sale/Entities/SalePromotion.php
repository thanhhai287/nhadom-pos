<?php

namespace Modules\Sale\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalePromotion extends Model
{
    protected $table = 'sale_promotions';

    protected $guarded = [];

    protected $casts = [
        'sale_id' => 'integer',
        'promotion_id' => 'integer',
        'voucher_id' => 'integer',
        'meta' => 'array',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id', 'id');
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class, 'promotion_id', 'id');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'voucher_id', 'id');
    }

    public function getDiscountAmountAttribute($value): int|float
    {
        return ((int) $value) / 100;
    }
}

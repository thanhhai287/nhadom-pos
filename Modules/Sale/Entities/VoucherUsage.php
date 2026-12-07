<?php

namespace Modules\Sale\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\People\Entities\Customer;

class VoucherUsage extends Model
{
    protected $table = 'voucher_usages';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'voucher_id' => 'integer',
        'sale_id' => 'integer',
        'customer_id' => 'integer',
        'used_at' => 'datetime',
    ];

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'voucher_id', 'id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id', 'id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public function getDiscountAmountAttribute($value): int|float
    {
        return ((int) $value) / 100;
    }
}

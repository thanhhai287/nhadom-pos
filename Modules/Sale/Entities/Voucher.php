<?php

namespace Modules\Sale\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Voucher extends Model
{
    use LogsActivity;

    public const DISCOUNT_TYPE_AMOUNT = 'amount';
    public const DISCOUNT_TYPE_PERCENT = 'percent';

    protected $table = 'vouchers';

    protected $guarded = [];

    protected $casts = [
        'usage_limit_total' => 'integer',
        'usage_limit_per_customer' => 'integer',
        'used_count' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'is_stackable' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function setCodeAttribute($value): void
    {
        $this->attributes['code'] = Str::upper(trim((string) $value));
    }

    public function getDiscountValueAttribute($value): int|float
    {
        $type = $this->attributes['discount_type'] ?? self::DISCOUNT_TYPE_AMOUNT;
        if ($type === self::DISCOUNT_TYPE_PERCENT) {
            return (int) $value;
        }

        return ((int) $value) / 100;
    }

    public function getMaxDiscountAmountAttribute($value): int|float|null
    {
        return $value === null ? null : ((int) $value) / 100;
    }

    public function getMinOrderAmountAttribute($value): int|float
    {
        return ((int) $value) / 100;
    }

    public function usages(): HasMany
    {
        return $this->hasMany(VoucherUsage::class, 'voucher_id', 'id');
    }

    public function salePromotions(): HasMany
    {
        return $this->hasMany(SalePromotion::class, 'voucher_id', 'id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('voucher')
            ->logAll()
            ->logExcept(['created_at', 'updated_at', 'used_count'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}

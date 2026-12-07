<?php

namespace Modules\Sale\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Promotion extends Model
{
    use LogsActivity;

    public const TYPE_ORDER_DISCOUNT = 'order_discount';
    public const TYPE_PRODUCT_DISCOUNT = 'product_discount';
    public const TYPE_BUY_X_GET_Y = 'buy_x_get_y';

    public const TYPE_LABELS = [
        self::TYPE_ORDER_DISCOUNT => 'Giảm giá theo tổng đơn (bậc thang)',
        self::TYPE_PRODUCT_DISCOUNT => 'Giảm giá theo sản phẩm / danh mục',
        self::TYPE_BUY_X_GET_Y => 'Mua X tặng Y (hàng tặng 0đ)',
    ];

    protected $table = 'promotions';

    protected $guarded = [];

    protected $casts = [
        'rules' => 'array',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'days_of_week' => 'array',
        'customer_group_ids' => 'array',
        'usage_limit' => 'integer',
        'used_count' => 'integer',
        'is_stackable' => 'boolean',
        'auto_apply' => 'boolean',
        'priority' => 'integer',
        'is_active' => 'boolean',
    ];

    public function salePromotions(): HasMany
    {
        return $this->hasMany(SalePromotion::class, 'promotion_id', 'id');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPE_LABELS[$this->type] ?? (string) $this->type;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('promotion')
            ->logAll()
            ->logExcept(['created_at', 'updated_at', 'used_count'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}

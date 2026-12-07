<?php

namespace Modules\Product\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class StockMovement extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_SALE = 'sale';
    public const TYPE_SALE_RETURN = 'sale_return';
    public const TYPE_PURCHASE = 'purchase';
    public const TYPE_PURCHASE_RETURN = 'purchase_return';
    public const TYPE_ADJUSTMENT = 'adjustment';
    public const TYPE_STOCKTAKE = 'stocktake';
    public const TYPE_WRITE_OFF = 'write_off';
    public const TYPE_OPENING = 'opening';

    public const TYPE_LABELS = [
        self::TYPE_OPENING => 'Tồn đầu kỳ',
        self::TYPE_PURCHASE => 'Nhập hàng',
        self::TYPE_PURCHASE_RETURN => 'Trả hàng nhập',
        self::TYPE_SALE => 'Bán hàng',
        self::TYPE_SALE_RETURN => 'Khách trả hàng',
        self::TYPE_ADJUSTMENT => 'Điều chỉnh kho',
        self::TYPE_STOCKTAKE => 'Kiểm kho',
        self::TYPE_WRITE_OFF => 'Xuất hủy',
    ];

    public const TYPE_BADGES = [
        self::TYPE_OPENING => 'secondary',
        self::TYPE_PURCHASE => 'success',
        self::TYPE_PURCHASE_RETURN => 'warning',
        self::TYPE_SALE => 'primary',
        self::TYPE_SALE_RETURN => 'info',
        self::TYPE_ADJUSTMENT => 'dark',
        self::TYPE_STOCKTAKE => 'info',
        self::TYPE_WRITE_OFF => 'danger',
    ];

    protected $table = 'stock_movements';

    protected $guarded = [];

    protected $casts = [
        'product_id' => 'integer',
        'variant_id' => 'integer',
        'warehouse_id' => 'integer',
        'quantity' => 'integer',
        'quantity_before' => 'integer',
        'quantity_after' => 'integer',
        'reference_id' => 'integer',
        'user_id' => 'integer',
        'created_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function getUnitCostAttribute($value): float|int
    {
        return ((int) $value) / 100;
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPE_LABELS[$this->type] ?? (string) $this->type;
    }

    public function getTypeBadgeAttribute(): string
    {
        return self::TYPE_BADGES[$this->type] ?? 'secondary';
    }

    public function getVoucherCodeAttribute(): string
    {
        $ref = $this->relationLoaded('reference') ? $this->getRelation('reference') : $this->reference;

        if ($ref instanceof Product) {
            return (string) ($ref->product_code ?: ('SP#' . $ref->id));
        }

        if ($ref !== null && isset($ref->reference) && $ref->reference !== '') {
            return (string) $ref->reference;
        }

        if ($this->reference_type && $this->reference_id) {
            return class_basename($this->reference_type) . '#' . $this->reference_id;
        }

        return '—';
    }
}

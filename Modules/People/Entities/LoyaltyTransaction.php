<?php

namespace Modules\People\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class LoyaltyTransaction extends Model
{
    public const TYPE_EARN = 'earn';
    public const TYPE_REDEEM = 'redeem';
    public const TYPE_RETURN_DEDUCT = 'return_deduct';
    public const TYPE_MANUAL_ADJUST = 'manual_adjust';
    public const TYPE_SALE_DELETE_REVERSAL = 'sale_delete_reversal';
    public const TYPE_RETURN_RESTORE = 'return_restore';

    public const TYPE_LABELS = [
        self::TYPE_EARN => 'Tích điểm mua hàng',
        self::TYPE_REDEEM => 'Đổi điểm thanh toán',
        self::TYPE_RETURN_DEDUCT => 'Trừ điểm do trả hàng',
        self::TYPE_MANUAL_ADJUST => 'Điều chỉnh thủ công',
        self::TYPE_SALE_DELETE_REVERSAL => 'Hoàn điểm do xóa đơn',
        self::TYPE_RETURN_RESTORE => 'Hoàn điểm do trả hàng',
    ];

    protected $table = 'loyalty_transactions';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'customer_id' => 'integer',
        'points' => 'integer',
        'balance_before' => 'integer',
        'balance_after' => 'integer',
        'reference_id' => 'integer',
        'user_id' => 'integer',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $tx): void {
            if (empty($tx->created_at)) {
                $tx->created_at = now();
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPE_LABELS[$this->type] ?? (string) $this->type;
    }
}

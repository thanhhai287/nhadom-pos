<?php

namespace Modules\Adjustment\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class StockWriteOff extends Model
{
    use LogsActivity;

    public const REASON_DAMAGED = 'damaged';
    public const REASON_EXPIRED = 'expired';
    public const REASON_LOST = 'lost';
    public const REASON_OTHER = 'other';

    public const REASON_LABELS = [
        self::REASON_DAMAGED => 'Hàng hỏng / vỡ',
        self::REASON_EXPIRED => 'Hết hạn sử dụng',
        self::REASON_LOST => 'Thất thoát / mất mát',
        self::REASON_OTHER => 'Lý do khác',
    ];

    protected $table = 'stock_write_offs';

    protected $guarded = [];

    protected $casts = [
        'write_off_date' => 'datetime',
        'total_quantity' => 'integer',
        'user_id' => 'integer',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(StockWriteOffItem::class, 'stock_write_off_id', 'id')
            ->orderBy('id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function getTotalAmountAttribute($value): float|int
    {
        return ((int) $value) / 100;
    }

    public function getReasonCategoryLabelAttribute(): string
    {
        return self::REASON_LABELS[$this->reason_category] ?? (string) $this->reason_category;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('stock_write_off')
            ->logOnly(['reference', 'reason_category', 'reason', 'total_quantity', 'total_amount', 'note'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}

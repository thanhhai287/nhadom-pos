<?php

namespace Modules\Adjustment\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Stocktake extends Model
{
    use LogsActivity;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_BALANCED = 'balanced';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::STATUS_DRAFT => 'Nháp',
        self::STATUS_BALANCED => 'Đã cân bằng',
        self::STATUS_CANCELLED => 'Đã hủy',
    ];

    public const STATUS_BADGES = [
        self::STATUS_DRAFT => 'warning',
        self::STATUS_BALANCED => 'success',
        self::STATUS_CANCELLED => 'secondary',
    ];

    protected $table = 'stocktakes';

    protected $guarded = [];

    protected $casts = [
        'total_items' => 'integer',
        'total_difference_qty' => 'integer',
        'created_by' => 'integer',
        'balanced_by' => 'integer',
        'cancelled_by' => 'integer',
        'balanced_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(StocktakeItem::class, 'stocktake_id', 'id')
            ->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function balancer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'balanced_by', 'id');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by', 'id');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isLocked(): bool
    {
        return !$this->isDraft();
    }

    public function getTotalDifferenceValueAttribute($value): float|int
    {
        return ((int) $value) / 100;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? (string) $this->status;
    }

    public function getStatusBadgeAttribute(): string
    {
        return self::STATUS_BADGES[$this->status] ?? 'secondary';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('stocktake')
            ->logOnly(['reference', 'status', 'total_items', 'total_difference_qty', 'total_difference_value', 'note'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}

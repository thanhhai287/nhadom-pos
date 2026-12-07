<?php

namespace Modules\Product\Entities;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\People\Entities\CustomerGroup;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class PriceList extends Model
{
    use LogsActivity;

    protected $table = 'price_lists';

    protected $guarded = [];

    protected $casts = [
        'customer_group_id' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'priority' => 'integer',
        'is_active' => 'boolean',
    ];

    public function customerGroup(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'customer_group_id', 'id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class, 'price_list_id', 'id')
            ->orderBy('product_id')
            ->orderBy('min_quantity');
    }

    public function scopeEffectiveAt(Builder $query, ?DateTimeInterface $at = null): Builder
    {
        $moment = $at ?? now();

        return $query
            ->where('is_active', true)
            ->where(function (Builder $q) use ($moment) {
                $q->whereNull('starts_at')
                    ->orWhere('starts_at', '<=', $moment);
            })
            ->where(function (Builder $q) use ($moment) {
                $q->whereNull('ends_at')
                    ->orWhere('ends_at', '>=', $moment);
            });
    }

    public function isCurrentlyEffective(?DateTimeInterface $at = null): bool
    {
        if (!$this->is_active) {
            return false;
        }

        $moment = $at ?? now();
        if ($this->starts_at !== null && $this->starts_at > $moment) {
            return false;
        }
        if ($this->ends_at !== null && $this->ends_at < $moment) {
            return false;
        }

        return true;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('price_list')
            ->logAll()
            ->logExcept(['created_at', 'updated_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}

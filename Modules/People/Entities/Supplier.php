<?php

namespace Modules\People\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Modules\Purchase\Entities\Purchase;

class Supplier extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'next_reminder_at' => 'datetime',
    ];

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'supplier_id', 'id');
    }

    public function debtAdjustments(): MorphMany
    {
        return $this->morphMany(DebtAdjustment::class, 'adjustable');
    }

    public function getDebtAmountAttribute($value): int|float
    {
        return $value === null ? 0 : ((int) $value) / 100;
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class, 'province_code', 'code');
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class, 'ward_code', 'code');
    }

    protected static function newFactory()
    {
        return \Modules\People\Database\factories\SupplierFactory::new();
    }
}

<?php

namespace Modules\People\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;
use Modules\Sale\Entities\Sale;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Customer extends Model
{
    use HasFactory, LogsActivity;

    public const CREDIT_MODE_BLOCK = 'block';
    public const CREDIT_MODE_WARN = 'warn';

    protected $guarded = [];

    protected $casts = [
        'birthday' => 'date',
        'next_reminder_at' => 'datetime',
        'credit_limit_days' => 'integer',
        'points' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $customer): void {
            if (empty($customer->public_debt_token)) {
                $customer->public_debt_token = (string) Str::uuid();
            }
        });
    }

    public function ensurePublicDebtToken(): string
    {
        if (empty($this->public_debt_token)) {
            $this->public_debt_token = (string) Str::uuid();
            $this->saveQuietly();
        }

        return (string) $this->public_debt_token;
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'customer_id', 'id');
    }

    public function debtAdjustments(): MorphMany
    {
        return $this->morphMany(DebtAdjustment::class, 'adjustable');
    }

    public function loyaltyTransactions(): HasMany
    {
        return $this->hasMany(LoyaltyTransaction::class, 'customer_id', 'id');
    }

    public function getDebtAmountAttribute($value): int|float
    {
        return $value === null ? 0 : ((int) $value) / 100;
    }

    public function getCreditLimitAmountAttribute($value): int|float|null
    {
        return $value === null ? null : ((int) $value) / 100;
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class, 'province_code', 'code');
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class, 'ward_code', 'code');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'customer_group_id', 'id');
    }

    public function getFullAddressAttribute(): string
    {
        $parts = array_filter([
            $this->address ? trim($this->address) : null,
            $this->relationLoaded('ward') && $this->ward ? $this->ward->name : null,
            $this->relationLoaded('province') && $this->province
                ? $this->province->name
                : ($this->city ? trim($this->city) : null),
        ]);

        return implode(', ', $parts);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('customer')
            ->logAll()
            ->logExcept(['created_at', 'updated_at', 'public_debt_token'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected static function newFactory()
    {
        return \Modules\People\Database\factories\CustomerFactory::new();
    }
}

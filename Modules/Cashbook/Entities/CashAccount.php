<?php

namespace Modules\Cashbook\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashAccount extends Model
{
    use HasFactory;

    public const TYPE_CASH = 'cash';
    public const TYPE_BANK = 'bank';
    public const TYPE_EWALLET = 'ewallet';

    public const CODE_CASH_MAIN = 'CASH_MAIN';
    public const CODE_BANK_MAIN = 'BANK_MAIN';
    public const CODE_EWALLET_MAIN = 'EWALLET_MAIN';

    public const TYPE_LABELS = [
        self::TYPE_CASH => 'Tiền mặt',
        self::TYPE_BANK => 'Tài khoản ngân hàng',
        self::TYPE_EWALLET => 'Ví điện tử',
    ];

    protected $table = 'cash_accounts';

    protected $guarded = [];

    protected $casts = [
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function vouchers(): HasMany
    {
        return $this->hasMany(CashVoucher::class, 'cash_account_id', 'id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function getOpeningBalanceAttribute($value): int|float
    {
        return $value === null ? 0 : ((int) $value) / 100;
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPE_LABELS[$this->type] ?? $this->type;
    }
}

<?php

namespace Modules\Setting\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Modules\Currency\Entities\Currency;

class Setting extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'allow_negative_stock' => 'boolean',
        'require_shift' => 'boolean',
        'vietqr_enabled' => 'boolean',
        'receipt_show_logo' => 'boolean',
        'receipt_show_address' => 'boolean',
        'receipt_show_phone' => 'boolean',
        'receipt_show_qr' => 'boolean',
        'receipt_auto_print' => 'boolean',
        'default_credit_limit_days' => 'integer',
        'loyalty_enabled' => 'boolean',
        'loyalty_allow_on_discounted_orders' => 'boolean',
    ];

    public function getLoyaltyEarnAmountAttribute($value): int|float
    {
        return $value === null ? 10000 : ((int) $value) / 100;
    }

    public function getLoyaltyPointValueAttribute($value): int|float
    {
        return $value === null ? 1000 : ((int) $value) / 100;
    }

    public const BUSINESS_TYPES = [
        'household' => 'Hộ kinh doanh',
        'individual' => 'Cá nhân kinh doanh',
        'enterprise' => 'Doanh nghiệp',
        'other' => 'Khác',
    ];

    public const TAX_METHODS = [
        'declaration' => 'Phương pháp kê khai',
        'presumptive' => 'Phương pháp khoán',
        'per_occurrence' => 'Theo từng lần phát sinh',
        'direct_revenue' => 'Tính trực tiếp trên doanh thu',
        'vat_deduction' => 'Phương pháp khấu trừ thuế',
        'other' => 'Khác',
    ];

    public function getDefaultCreditLimitAmountAttribute($value): int|float|null
    {
        return $value === null ? null : ((int) $value) / 100;
    }

    public function getTaxRevenueThresholdAttribute($value): int|float|null
    {
        return $value === null ? null : ((int) $value) / 100;
    }

    protected $with = ['currency'];

    public function currency() {
        return $this->belongsTo(Currency::class, 'default_currency_id', 'id');
    }
}

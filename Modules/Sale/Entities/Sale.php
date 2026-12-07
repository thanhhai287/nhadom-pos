<?php

namespace Modules\Sale\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Sale extends Model
{
    use HasFactory, LogsActivity;

    protected $guarded = [];

    /**
     * Transient credit limit warning messages produced during POS checkout in 'warn' mode.
     *
     * @var array<int, string>
     */
    public array $creditWarnings = [];

    protected $casts = [
        'bank_confirmed_at' => 'datetime',
        'points_earned' => 'integer',
        'points_redeemed' => 'integer',
    ];

    public function saleDetails() {
        return $this->hasMany(SaleDetails::class, 'sale_id', 'id');
    }

    public function salePayments() {
        return $this->hasMany(SalePayment::class, 'sale_id', 'id');
    }

    public function bankTransactions() {
        return $this->hasMany(BankTransaction::class, 'matched_sale_id', 'id');
    }

    public function user() {
        return $this->belongsTo(\App\Models\User::class, 'user_id', 'id');
    }

    public function cashShift() {
        return $this->belongsTo(CashShift::class, 'cash_shift_id', 'id');
    }

    public function saleReturns() {
        return $this->hasMany(\Modules\SalesReturn\Entities\SaleReturn::class, 'sale_id', 'id');
    }

    public function salePromotions() {
        return $this->hasMany(SalePromotion::class, 'sale_id', 'id');
    }

    public function voucherUsages() {
        return $this->hasMany(VoucherUsage::class, 'sale_id', 'id');
    }

    public static function boot() {
        parent::boot();

        static::creating(function ($model) {
            $number = Sale::max('id') + 1;
            $model->reference = make_reference_id('SL', $number);
        });
    }

    public function scopeCompleted($query) {
        return $query->where('status', 'Completed');
    }

    public function getShippingAmountAttribute($value) {
        return $value / 100;
    }

    public function getPaidAmountAttribute($value) {
        return $value / 100;
    }

    public function getTotalAmountAttribute($value) {
        return $value / 100;
    }

    public function getDueAmountAttribute($value) {
        return $value / 100;
    }

    public function getChangeAmountAttribute($value) {
        return $value / 100;
    }

    public function getTaxAmountAttribute($value) {
        return $value / 100;
    }

    public function getDiscountAmountAttribute($value) {
        return $value / 100;
    }

    public function getPointsRedeemedAmountAttribute($value) {
        return ((int) $value) / 100;
    }

    public function getActivitylogOptions(): LogOptions {
        return LogOptions::defaults()
            ->useLogName('sale')
            ->logAll()
            ->logExcept(['created_at', 'updated_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}

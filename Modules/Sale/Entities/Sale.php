<?php

namespace Modules\Sale\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Sale extends Model
{
    use HasFactory, LogsActivity;

    public const CHANNEL_POS = 'pos';
    public const CHANNEL_ADMIN = 'admin';
    public const CHANNEL_ONLINE = 'online';

    public const STATUS_PENDING = 'Pending';
    public const STATUS_CONFIRMED = 'Confirmed';
    public const STATUS_COMPLETED = 'Completed';
    public const STATUS_CANCELLED = 'Cancelled';

    protected $guarded = [];

    /**
     * Transient credit limit warning messages produced during POS checkout in 'warn' mode.
     *
     * @var array<int, string>
     */
    public array $creditWarnings = [];

    protected $casts = [
        'bank_confirmed_at' => 'datetime',
        'stock_deducted_at' => 'datetime',
        'points_earned' => 'integer',
        'points_redeemed' => 'integer',
    ];

    public function shippingProvince()
    {
        return $this->belongsTo(\Modules\People\Entities\Province::class, 'shipping_province_code', 'code');
    }

    public function shippingWard()
    {
        return $this->belongsTo(\Modules\People\Entities\Ward::class, 'shipping_ward_code', 'code');
    }

    public function getStatusLabelViAttribute(): string
    {
        return match ((string) $this->status) {
            self::STATUS_PENDING => 'Chờ xác nhận',
            self::STATUS_CONFIRMED => 'Đã xác nhận',
            'Shipped' => 'Đang giao hàng',
            self::STATUS_COMPLETED => 'Hoàn thành',
            self::STATUS_CANCELLED => 'Đã hủy',
            default => (string) $this->status,
        };
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match ((string) $this->status) {
            self::STATUS_PENDING => 'warning',
            self::STATUS_CONFIRMED => 'info',
            'Shipped' => 'primary',
            self::STATUS_COMPLETED => 'success',
            self::STATUS_CANCELLED => 'secondary',
            default => 'light',
        };
    }

    public function getFormattedShippingAddressAttribute(): string
    {
        $parts = [];
        if (!empty($this->shipping_address_detail)) {
            $parts[] = trim((string) $this->shipping_address_detail);
        }
        if ($this->relationLoaded('shippingWard') && $this->shippingWard !== null) {
            $parts[] = $this->shippingWard->name;
        }
        if ($this->relationLoaded('shippingProvince') && $this->shippingProvince !== null) {
            $parts[] = $this->shippingProvince->name;
        }

        return implode(', ', array_filter($parts));
    }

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

    public function eInvoices() {
        return $this->hasMany(EInvoice::class, 'sale_id', 'id');
    }

    public function issuedEInvoice() {
        return $this->hasOne(EInvoice::class, 'sale_id', 'id')
            ->where('status', EInvoice::STATUS_ISSUED)
            ->latestOfMany();
    }

    public function latestEInvoice() {
        return $this->hasOne(EInvoice::class, 'sale_id', 'id')
            ->latestOfMany();
    }

    public function shipments() {
        return $this->hasMany(Shipment::class, 'sale_id', 'id')
            ->orderByDesc('id');
    }

    public function latestShipment() {
        return $this->hasOne(Shipment::class, 'sale_id', 'id')
            ->latestOfMany();
    }

    public function hasIssuedEInvoice(): bool
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('e_invoices')) {
            return false;
        }

        // 'issuing' = provider call in flight: treat as issued (immutable) to avoid racing it.
        $lockingStatuses = [EInvoice::STATUS_ISSUED, 'issuing'];

        if ($this->relationLoaded('eInvoices')) {
            return $this->eInvoices->contains(static fn ($invoice) => in_array($invoice->status, $lockingStatuses, true));
        }

        if ($this->relationLoaded('issuedEInvoice') && $this->issuedEInvoice !== null) {
            return true;
        }

        return $this->eInvoices()->whereIn('status', $lockingStatuses)->exists();
    }

    public static function boot() {
        // Registered BEFORE parent::boot() so this `created` listener runs before the
        // LogsActivity trait listener (activity log then records the final reference).
        static::created(function (Sale $model) {
            $finalReference = make_reference_id('SL', $model->getKey());
            if ($model->getAttribute('reference') !== $finalReference) {
                static::query()->toBase()->where('id', $model->getKey())->update(['reference' => $finalReference]);
                $model->setAttribute('reference', $finalReference);
            }
        });

        parent::boot();

        static::creating(function ($model) {
            // Race-free: a unique temporary placeholder is replaced in the `created` hook by a
            // reference derived from the auto-increment id (never MAX(id) + 1, which duplicates
            // under concurrent inserts).
            $model->reference = 'SL-TMP-' . \Illuminate\Support\Str::uuid()->toString();
        });

        static::deleting(function (Sale $model) {
            if ($model->hasIssuedEInvoice()) {
                throw new \DomainException('Đơn bán hàng đã phát hành hóa đơn điện tử nên không thể xóa.');
            }
        });
    }

    public function scopeCompleted($query) {
        return $query->where('status', 'Completed');
    }

    /**
     * Users without `view_all_sales` (e.g. cashiers) only see the sales they created.
     */
    public function scopeVisibleTo($query, ?\App\Models\User $user) {
        if ($user !== null && \Illuminate\Support\Facades\Gate::forUser($user)->allows('view_all_sales')) {
            return $query;
        }

        return $query->where($this->qualifyColumn('user_id'), $user?->id ?? 0);
    }

    public function isVisibleTo(?\App\Models\User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if (\Illuminate\Support\Facades\Gate::forUser($user)->allows('view_all_sales')) {
            return true;
        }

        return $this->user_id !== null && (int) $this->user_id === (int) $user->id;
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
            ->logExcept(['created_at', 'updated_at', 'public_order_token'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}

<?php

namespace Modules\Sale\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Sale\Support\SensitiveDataMasker;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Shipment extends Model
{
    use HasFactory, LogsActivity;

    public const PROVIDER_GHN = 'ghn';
    public const PROVIDER_GHTK = 'ghtk';

    public const FEE_PAYER_SHOP = 'shop';
    public const FEE_PAYER_BUYER = 'buyer';

    public const STATUS_PENDING = 'pending';
    public const STATUS_READY_TO_PICK = 'ready_to_pick';
    public const STATUS_PICKING = 'picking';
    public const STATUS_DELIVERING = 'delivering';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_RETURN = 'return';
    public const STATUS_RETURNED = 'returned';
    public const STATUS_CANCELLED = 'cancelled';

    public const PROVIDER_LABELS = [
        self::PROVIDER_GHN => 'Giao Hàng Nhanh (GHN)',
        self::PROVIDER_GHTK => 'Giao Hàng Tiết Kiệm (GHTK)',
    ];

    public const FEE_PAYER_LABELS = [
        self::FEE_PAYER_SHOP => 'Cửa hàng trả phí',
        self::FEE_PAYER_BUYER => 'Người nhận trả phí',
    ];

    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Chờ đẩy đơn',
        self::STATUS_READY_TO_PICK => 'Chờ lấy hàng',
        self::STATUS_PICKING => 'Đang lấy hàng',
        self::STATUS_DELIVERING => 'Đang giao hàng',
        self::STATUS_DELIVERED => 'Đã giao hàng',
        self::STATUS_RETURN => 'Chờ hoàn hàng',
        self::STATUS_RETURNED => 'Đã hoàn hàng',
        self::STATUS_CANCELLED => 'Đã hủy vận đơn',
    ];

    protected $table = 'shipments';

    protected $guarded = [];

    protected $casts = [
        'weight_grams' => 'integer',
        'cod_reconciled_at' => 'datetime',
        'delivered_at' => 'datetime',
        'request_payload' => 'array',
        'response_payload' => 'array',
        'status_history' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(static function (Shipment $shipment): void {
            if ($shipment->request_payload !== null) {
                $shipment->request_payload = (array) SensitiveDataMasker::mask($shipment->request_payload);
            }

            if ($shipment->response_payload !== null) {
                $shipment->response_payload = (array) SensitiveDataMasker::mask($shipment->response_payload);
            }
        });
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id', 'id');
    }

    public function cashVoucher(): BelongsTo
    {
        return $this->belongsTo(CashVoucher::class, 'cash_voucher_id', 'id');
    }

    public function feeVoucher(): BelongsTo
    {
        return $this->belongsTo(CashVoucher::class, 'fee_voucher_id', 'id');
    }

    public function getShippingFeeAttribute($value): float|int
    {
        return ((int) $value) / 100;
    }

    public function getCodAmountAttribute($value): float|int
    {
        return ((int) $value) / 100;
    }

    public function getProviderLabelAttribute(): string
    {
        $code = strtolower((string) $this->provider);

        return self::PROVIDER_LABELS[$code] ?? strtoupper($code);
    }

    public function getProviderShortLabelAttribute(): string
    {
        return strtoupper((string) $this->provider);
    }

    public function getFeePayerLabelViAttribute(): string
    {
        $payer = strtolower((string) ($this->fee_payer ?: self::FEE_PAYER_SHOP));

        return self::FEE_PAYER_LABELS[$payer] ?? self::FEE_PAYER_LABELS[self::FEE_PAYER_SHOP];
    }

    public function getStatusLabelViAttribute(): string
    {
        $status = (string) $this->status;

        return self::STATUS_LABELS[$status] ?? $status;
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match ((string) $this->status) {
            self::STATUS_PENDING => 'secondary',
            self::STATUS_READY_TO_PICK, self::STATUS_PICKING => 'info',
            self::STATUS_DELIVERING => 'primary',
            self::STATUS_DELIVERED => 'success',
            self::STATUS_RETURN => 'warning',
            self::STATUS_RETURNED => 'dark',
            self::STATUS_CANCELLED => 'danger',
            default => 'light',
        };
    }

    public function isActive(): bool
    {
        return !in_array((string) $this->status, [
            self::STATUS_CANCELLED,
            self::STATUS_RETURNED,
        ], true);
    }

    public function canCancel(): bool
    {
        return in_array((string) $this->status, [
            self::STATUS_PENDING,
            self::STATUS_READY_TO_PICK,
            self::STATUS_PICKING,
        ], true);
    }

    public function canReconcileCod(): bool
    {
        if ((string) $this->status !== self::STATUS_DELIVERED || $this->cod_reconciled_at !== null) {
            return false;
        }

        $hasCod = (int) $this->getRawOriginal('cod_amount') > 0;
        $hasShopFee = (int) $this->getRawOriginal('shipping_fee') > 0
            && (string) ($this->fee_payer ?: self::FEE_PAYER_SHOP) === self::FEE_PAYER_SHOP;

        return $hasCod || $hasShopFee;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('shipment')
            ->logAll()
            ->logExcept(['created_at', 'updated_at', 'request_payload', 'response_payload'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}

<?php

namespace Modules\Sale\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Sale\Support\SensitiveDataMasker;

class EInvoice extends Model
{
    use HasFactory;

    public const DEFAULT_BUYER_NAME = 'Người mua không lấy hóa đơn';

    public const STATUS_PENDING = 'pending';
    /** Claimed by a request/job that is currently calling the provider (prevents concurrent double issuing). */
    public const STATUS_ISSUING = 'issuing';
    public const STATUS_ISSUED = 'issued';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_REPLACED = 'replaced';

    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Đang chờ phát hành',
        self::STATUS_ISSUING => 'Đang phát hành',
        self::STATUS_ISSUED => 'Đã phát hành',
        self::STATUS_FAILED => 'Phát hành lỗi',
        self::STATUS_CANCELLED => 'Đã hủy',
        self::STATUS_REPLACED => 'Đã thay thế',
    ];

    protected $table = 'e_invoices';

    protected $guarded = [];

    protected $casts = [
        'request_payload' => 'array',
        'response_payload' => 'array',
        'issued_at' => 'datetime',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id', 'id');
    }

    public function setRequestPayloadAttribute(mixed $value): void
    {
        if ($value === null) {
            $this->attributes['request_payload'] = null;
            return;
        }

        $decoded = is_string($value) ? (json_decode($value, true) ?? ['raw' => $value]) : $value;
        $this->attributes['request_payload'] = json_encode(
            SensitiveDataMasker::mask($decoded),
            JSON_UNESCAPED_UNICODE
        );
    }

    public function setResponsePayloadAttribute(mixed $value): void
    {
        if ($value === null) {
            $this->attributes['response_payload'] = null;
            return;
        }

        $decoded = is_string($value) ? (json_decode($value, true) ?? ['raw' => $value]) : $value;
        $this->attributes['response_payload'] = json_encode(
            SensitiveDataMasker::mask($decoded),
            JSON_UNESCAPED_UNICODE
        );
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}

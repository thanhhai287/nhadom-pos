<?php

namespace Modules\Cashbook\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Supplier;
use Modules\Sale\Entities\CashShift;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class CashVoucher extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    public const KIND_RECEIPT = 'receipt';
    public const KIND_PAYMENT = 'payment';

    public const KIND_LABELS = [
        self::KIND_RECEIPT => 'Phiếu thu',
        self::KIND_PAYMENT => 'Phiếu chi',
    ];

    protected $table = 'cash_vouchers';

    protected $guarded = [];

    protected $casts = [
        'voucher_date' => 'datetime',
        'affects_pnl' => 'boolean',
    ];

    public function type(): BelongsTo
    {
        return $this->belongsTo(CashVoucherType::class, 'type_id', 'id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id', 'id');
    }

    public function transferPair(): BelongsTo
    {
        return $this->belongsTo(self::class, 'transfer_pair_id', 'id')->withTrashed();
    }

    public function counterparty(): MorphTo
    {
        return $this->morphTo();
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function cashShift(): BelongsTo
    {
        return $this->belongsTo(CashShift::class, 'cash_shift_id', 'id');
    }

    public function getAmountAttribute($value): int|float
    {
        return $value === null ? 0 : ((int) $value) / 100;
    }

    public function getKindLabelAttribute(): string
    {
        return self::KIND_LABELS[$this->kind] ?? $this->kind;
    }

    public function getCounterpartyDisplayNameAttribute(): string
    {
        if (!$this->counterparty) {
            return 'Khách lẻ / Nội bộ';
        }

        if ($this->counterparty instanceof Customer) {
            return (string) $this->counterparty->customer_name;
        }

        if ($this->counterparty instanceof Supplier) {
            return (string) $this->counterparty->supplier_name;
        }

        return (string) ($this->counterparty->name ?? $this->counterparty->id);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('cash_voucher')
            ->logAll()
            ->logExcept(['created_at', 'updated_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}

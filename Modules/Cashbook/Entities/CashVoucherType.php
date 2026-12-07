<?php

namespace Modules\Cashbook\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashVoucherType extends Model
{
    use HasFactory;

    public const KIND_RECEIPT = 'receipt';
    public const KIND_PAYMENT = 'payment';

    public const CODE_SALE_RECEIPT = 'SALE_RECEIPT';
    public const CODE_CUSTOMER_DEBT_COLLECTION = 'CUSTOMER_DEBT_COLLECTION';
    public const CODE_SUPPLIER_REFUND = 'SUPPLIER_REFUND';
    public const CODE_OTHER_INCOME = 'OTHER_INCOME';
    public const CODE_CAPITAL_CONTRIBUTION = 'CAPITAL_CONTRIBUTION';
    public const CODE_INTERNAL_TRANSFER_IN = 'INTERNAL_TRANSFER_IN';

    public const CODE_PURCHASE_PAYMENT = 'PURCHASE_PAYMENT';
    public const CODE_SUPPLIER_DEBT_PAYMENT = 'SUPPLIER_DEBT_PAYMENT';
    public const CODE_CUSTOMER_REFUND = 'CUSTOMER_REFUND';
    public const CODE_OPERATING_EXPENSE = 'OPERATING_EXPENSE';
    public const CODE_OTHER_EXPENSE = 'OTHER_EXPENSE';
    public const CODE_INTERNAL_TRANSFER_OUT = 'INTERNAL_TRANSFER_OUT';

    protected $table = 'cash_voucher_types';

    protected $guarded = [];

    protected $casts = [
        'affects_pnl' => 'boolean',
        'is_system' => 'boolean',
    ];

    public function vouchers(): HasMany
    {
        return $this->hasMany(CashVoucher::class, 'type_id', 'id');
    }
}

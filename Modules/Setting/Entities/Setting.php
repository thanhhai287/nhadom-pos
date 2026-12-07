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
    ];

    protected $with = ['currency'];

    public function currency() {
        return $this->belongsTo(Currency::class, 'default_currency_id', 'id');
    }
}

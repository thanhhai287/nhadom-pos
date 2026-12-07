<?php

namespace Modules\Sale\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BankTransaction extends Model
{
    use HasFactory;

    protected $table = 'bank_transactions';

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'processed_at' => 'datetime',
    ];

    public function matchedSale()
    {
        return $this->belongsTo(Sale::class, 'matched_sale_id', 'id');
    }

    public function getAmountAttribute($value)
    {
        return $value / 100;
    }
}

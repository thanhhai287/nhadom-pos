<?php

namespace Modules\People\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Product\Entities\PriceList;

class CustomerGroup extends Model
{
    protected $table = 'customer_groups';

    protected $guarded = [];

    protected $casts = [
        'default_discount_percent' => 'integer',
        'auto_upgrade' => 'boolean',
    ];

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class, 'customer_group_id', 'id');
    }

    public function priceLists(): HasMany
    {
        return $this->hasMany(PriceList::class, 'customer_group_id', 'id');
    }

    public function setMinSpendAttribute($value): void
    {
        $this->attributes['min_spend'] = (int) round(((float) $value) * 100);
    }

    public function getMinSpendAttribute($value): float|int
    {
        return ((int) $value) / 100;
    }
}

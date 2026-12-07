<?php

namespace Modules\Setting\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;

class TaxIndustryGroup extends Model
{
    use HasFactory;

    protected $table = 'tax_industry_groups';

    protected $guarded = [];

    protected $casts = [
        'vat_rate' => 'decimal:2',
        'pit_rate' => 'decimal:2',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function categories()
    {
        return $this->hasMany(Category::class, 'tax_industry_group_id', 'id');
    }

    public function products()
    {
        return $this->hasMany(Product::class, 'tax_industry_group_id', 'id');
    }

    public function getDisplayLabelAttribute(): string
    {
        $vat = rtrim(rtrim(number_format((float) $this->vat_rate, 2, ',', '.'), '0'), ',');
        $pit = rtrim(rtrim(number_format((float) $this->pit_rate, 2, ',', '.'), '0'), ',');

        return sprintf('%s (%s — GTGT %s%%, TNCN %s%%)', $this->name, $this->code, $vat, $pit);
    }
}

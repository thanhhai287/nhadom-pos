<?php

namespace Modules\Product\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Modules\Setting\Entities\TaxIndustryGroup;

class Category extends Model
{
    use HasFactory;

    protected $guarded = [];

    public function products() {
        return $this->hasMany(Product::class, 'category_id', 'id');
    }

    public function taxIndustryGroup() {
        return $this->belongsTo(TaxIndustryGroup::class, 'tax_industry_group_id', 'id');
    }

    protected static function newFactory() {
        return \Modules\Product\Database\factories\CategoryFactory::new();
    }
}

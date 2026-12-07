<?php

namespace Modules\Product\Observers;

use Modules\Product\Entities\Category;
use Modules\Sale\Services\PosCatalogService;

class CategoryObserver
{
    public function saved(Category $category): void
    {
        PosCatalogService::clearAllCache();
    }

    public function deleted(Category $category): void
    {
        PosCatalogService::clearAllCache();
    }
}

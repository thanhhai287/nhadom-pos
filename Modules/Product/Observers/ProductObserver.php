<?php

namespace Modules\Product\Observers;

use Modules\Product\Entities\Product;
use Modules\Sale\Services\PosCatalogService;

class ProductObserver
{
    public function saved(Product $product): void
    {
        PosCatalogService::clearProductsCache();
    }

    public function deleted(Product $product): void
    {
        PosCatalogService::clearProductsCache();
    }
}

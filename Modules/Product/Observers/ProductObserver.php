<?php

namespace Modules\Product\Observers;

use Modules\Product\Entities\Product;
use Modules\Product\Services\StockService;
use Modules\Sale\Services\PosCatalogService;

class ProductObserver
{
    public function created(Product $product): void
    {
        if ((int) ($product->product_quantity ?? 0) !== 0) {
            app(StockService::class)->recordInitialOpeningForCreatedProduct($product);
        }
    }

    public function saved(Product $product): void
    {
        PosCatalogService::clearProductsCache();
    }

    public function deleted(Product $product): void
    {
        PosCatalogService::clearProductsCache();
    }
}

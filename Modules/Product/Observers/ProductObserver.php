<?php

namespace Modules\Product\Observers;

use Modules\Product\Entities\Product;
use Modules\Product\Services\ProductUnitService;
use Modules\Product\Services\StockService;
use Modules\Sale\Services\PosCatalogService;

class ProductObserver
{
    public function created(Product $product): void
    {
        if ((int) ($product->product_quantity ?? 0) !== 0) {
            app(StockService::class)->recordInitialOpeningForCreatedProduct($product);
        }

        app(ProductUnitService::class)->syncUnitsForProduct($product, null);
    }

    public function updated(Product $product): void
    {
        if ($product->wasChanged(['product_unit', 'product_price', 'product_barcode'])) {
            app(ProductUnitService::class)->syncUnitsForProduct($product, null);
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

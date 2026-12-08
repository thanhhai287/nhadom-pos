<?php

namespace Modules\Sale\Services;

use Illuminate\Support\Facades\Cache;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\Product\Entities\ProductVariant;

class PosCatalogService
{
    // v2: payload no longer contains cost fields (never expose cost to POS clients).
    public const PRODUCTS_CACHE_KEY = 'pos.catalog.products.v2';
    public const CATEGORIES_CACHE_KEY = 'pos.catalog.categories.v1';
    public const CACHE_TTL_SECONDS = 300; // 5 minutes

    /**
     * Return cached POS products list formatted for the POS frontend.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getProducts(): array
    {
        return Cache::remember(self::PRODUCTS_CACHE_KEY, self::CACHE_TTL_SECONDS, function () {
            $products = Product::with(['media', 'units', 'activeVariants'])
                ->orderBy('product_name')
                ->get();

            return $products->map(static function (Product $product): array {
                $basePrice = (int) round($product->product_price);
                $effectivePrice = $product->getEffectivePrice();
                $rawBarcode = $product->getAttribute('product_barcode');
                $productBarcode = $rawBarcode !== null && trim((string) $rawBarcode) !== ''
                    ? trim((string) $rawBarcode)
                    : null;

                $unitsPayload = $product->units->map(static function (ProductUnit $unit) use ($product): array {
                    $uBasePrice = (int) round($unit->price);
                    $uEffectivePrice = $product->getEffectivePriceForUnit($unit);
                    $uBarcode = $unit->barcode !== null && trim((string) $unit->barcode) !== ''
                        ? trim((string) $unit->barcode)
                        : null;

                    return [
                        'id' => (int) $unit->id,
                        'unit_name' => (string) $unit->unit_name,
                        'ratio' => (int) $unit->ratio,
                        'price' => $uBasePrice,
                        'effective_price' => $uEffectivePrice,
                        'barcode' => $uBarcode,
                        'is_base' => (int) $unit->ratio === 1,
                        'is_default_sale' => (bool) $unit->is_default_sale,
                        'is_default_purchase' => (bool) $unit->is_default_purchase,
                    ];
                })->values()->all();

                $variantsPayload = $product->activeVariants->map(static function (ProductVariant $variant) use ($product): array {
                    $vBasePrice = (int) round($variant->price);
                    $vEffectivePrice = $variant->getEffectivePrice($product);
                    $vBarcode = $variant->barcode !== null && trim((string) $variant->barcode) !== ''
                        ? trim((string) $variant->barcode)
                        : null;

                    return [
                        'id' => (int) $variant->id,
                        'sku' => (string) $variant->sku,
                        'barcode' => $vBarcode,
                        'variant_label' => (string) $variant->variant_label,
                        'attributes' => $variant->getAttribute('attributes') ?: [],
                        'price' => $vBasePrice,
                        'effective_price' => $vEffectivePrice,
                        'quantity' => (int) $variant->quantity,
                    ];
                })->values()->all();

                return [
                    'id' => (int) $product->id,
                    'product_name' => (string) $product->product_name,
                    'product_code' => $product->product_code,
                    'product_barcode' => $productBarcode,
                    'barcode' => $productBarcode ?: $product->product_code,
                    'category_id' => (int) $product->category_id,
                    'price' => $basePrice,
                    'effective_price' => $effectivePrice,
                    'quantity' => (int) $product->product_quantity,
                    'formatted_stock' => $product->formatted_stock,
                    'unit' => $product->product_unit,
                    'units' => $unitsPayload,
                    'has_variants' => !empty($variantsPayload),
                    'variants' => $variantsPayload,
                    'image_url' => $product->getFirstMediaUrl('images'),
                    'product_is_discount' => (int) ($product->product_is_discount ?? 0),
                    'product_discount_percentage' => (int) ($product->product_discount_percentage ?? 0),
                    'product_discount_amount' => (int) round($product->product_discount_amount ?? 0),
                ];
            })->values()->all();
        });
    }

    /**
     * Return cached POS categories list.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCategories(): array
    {
        return Cache::remember(self::CATEGORIES_CACHE_KEY, self::CACHE_TTL_SECONDS, function () {
            return Category::query()
                ->orderBy('category_name')
                ->get(['id', 'category_code', 'category_name'])
                ->map(static fn (Category $category): array => [
                    'id' => (int) $category->id,
                    'category_code' => (string) $category->category_code,
                    'category_name' => (string) $category->category_name,
                ])
                ->values()
                ->all();
        });
    }

    public static function clearProductsCache(): void
    {
        Cache::forget(self::PRODUCTS_CACHE_KEY);
    }

    public static function clearCategoriesCache(): void
    {
        Cache::forget(self::CATEGORIES_CACHE_KEY);
    }

    public static function clearAllCache(): void
    {
        self::clearProductsCache();
        self::clearCategoriesCache();
    }
}

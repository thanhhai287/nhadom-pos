<?php

namespace Modules\Product\Services;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductAttribute;
use Modules\Product\Entities\ProductAttributeValue;
use Modules\Product\Entities\ProductVariant;
use Modules\Product\Entities\StockMovement;
use Modules\Sale\Services\PosCatalogService;

class ProductVariantService
{
    public function __construct(
        private readonly StockService $stockService
    ) {
    }

    /**
     * Generate Cartesian product of attributes into variant combinations.
     *
     * @param array<int, array{name: string, values: array<int, string>|string}> $rawAttributes
     * @return array<int, array{variant_label: string, attributes: array<string, string>, sku_suffix: string}>
     */
    public function generateCombinations(array $rawAttributes): array
    {
        $normalized = [];

        foreach ($rawAttributes as $attr) {
            if (!is_array($attr)) {
                continue;
            }
            $name = trim((string) ($attr['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $rawValues = $attr['values'] ?? [];
            if (is_string($rawValues)) {
                $rawValues = explode(',', $rawValues);
            }
            if (!is_array($rawValues)) {
                continue;
            }

            $cleanValues = [];
            $seen = [];
            foreach ($rawValues as $val) {
                $trimmed = trim((string) $val);
                if ($trimmed === '') {
                    continue;
                }
                $lower = mb_strtolower($trimmed, 'UTF-8');
                if (!isset($seen[$lower])) {
                    $seen[$lower] = true;
                    $cleanValues[] = $trimmed;
                }
            }

            if (!empty($cleanValues)) {
                $normalized[] = [
                    'name' => $name,
                    'values' => $cleanValues,
                ];
            }
        }

        if (empty($normalized)) {
            return [];
        }

        $combinations = [
            [
                'labels' => [],
                'attributes' => [],
                'slugs' => [],
            ],
        ];

        foreach ($normalized as $attr) {
            $next = [];
            foreach ($combinations as $existing) {
                foreach ($attr['values'] as $val) {
                    $next[] = [
                        'labels' => array_merge($existing['labels'], [$val]),
                        'attributes' => array_merge($existing['attributes'], [$attr['name'] => $val]),
                        'slugs' => array_merge($existing['slugs'], [$this->slugifyCodeSegment($val)]),
                    ];
                }
            }
            $combinations = $next;
        }

        return array_map(static function (array $combo): array {
            return [
                'variant_label' => implode(' / ', $combo['labels']),
                'attributes' => $combo['attributes'],
                'sku_suffix' => implode('-', array_filter($combo['slugs'])),
            ];
        }, $combinations);
    }

    /**
     * Sync product attributes and variants from create/update product form.
     * All initial/changed variant quantities go through StockService with variant_id,
     * and parent products.product_quantity always equals SUM(product_variants.quantity).
     *
     * @param array<int, array<string, mixed>> $submittedAttributes
     * @param array<int, array<string, mixed>> $submittedVariants
     */
    public function syncVariantsForProduct(
        Product $product,
        array $submittedAttributes,
        array $submittedVariants,
        ?int $userId = null,
        bool $autoGenerateWhenVariantsEmpty = false
    ): void {
        if (!Schema::hasTable('product_variants')) {
            return;
        }

        // 1. Rebuild product_attributes & product_attribute_values cleanly
        ProductAttribute::query()->where('product_id', $product->id)->delete();

        $normalizedAttrs = [];
        $attrPosition = 0;
        foreach ($submittedAttributes as $rawAttr) {
            if (!is_array($rawAttr)) {
                continue;
            }
            $name = trim((string) ($rawAttr['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $rawValues = $rawAttr['values'] ?? [];
            if (is_string($rawValues)) {
                $rawValues = explode(',', $rawValues);
            }
            if (!is_array($rawValues)) {
                continue;
            }

            $cleanValues = [];
            $seen = [];
            foreach ($rawValues as $val) {
                $trimmed = trim((string) $val);
                if ($trimmed === '') {
                    continue;
                }
                $lower = mb_strtolower($trimmed, 'UTF-8');
                if (!isset($seen[$lower])) {
                    $seen[$lower] = true;
                    $cleanValues[] = $trimmed;
                }
            }

            if (empty($cleanValues)) {
                continue;
            }

            $createdAttr = ProductAttribute::create([
                'product_id' => $product->id,
                'name' => $name,
                'position' => $attrPosition++,
            ]);

            foreach ($cleanValues as $valIdx => $valText) {
                ProductAttributeValue::create([
                    'attribute_id' => $createdAttr->id,
                    'value' => $valText,
                    'position' => $valIdx,
                ]);
            }

            $normalizedAttrs[] = [
                'name' => $name,
                'values' => $cleanValues,
            ];
        }

        if (empty($submittedVariants) && $autoGenerateWhenVariantsEmpty && !empty($normalizedAttrs)) {
            $prefix = trim((string) ($product->product_code ?: ('SP' . $product->id)));
            $combos = $this->generateCombinations($normalizedAttrs);
            foreach ($combos as $idx => $combo) {
                $candidateSku = strtoupper($prefix . '-' . ($combo['sku_suffix'] ?: ($idx + 1)));
                $submittedVariants[] = [
                    'sku' => $candidateSku,
                    'barcode' => null,
                    'variant_label' => $combo['variant_label'],
                    'attributes' => $combo['attributes'],
                    'price' => (int) round($product->product_price),
                    'cost' => (int) round($product->product_cost),
                    'quantity' => 0,
                    'is_active' => true,
                ];
            }
        }

        // If user removed all variants (switched product back to non-variant mode)
        if (empty($submittedVariants)) {
            $existingVariants = ProductVariant::query()->where('product_id', $product->id)->get();
            foreach ($existingVariants as $oldVar) {
                if ((int) $oldVar->quantity !== 0) {
                    $this->stockService->setTo(
                        product: $product,
                        targetQuantity: 0,
                        type: StockMovement::TYPE_ADJUSTMENT,
                        reference: $product,
                        note: 'Xóa biến thể ' . $oldVar->variant_label,
                        unitCostVnd: (int) round($oldVar->cost),
                        userId: $userId,
                        variantId: (int) $oldVar->id
                    );
                }
                $oldVar->delete();
            }

            $product->unsetRelation('variants');
            $product->unsetRelation('activeVariants');
            $product->unsetRelation('productAttributes');
            PosCatalogService::clearProductsCache();
            return;
        }

        // Neutralize any unassigned parent-level stock movement balance before managing stock per variant
        $this->stockService->neutralizeUnassignedStockForVariantProduct($product, $userId);

        $keptVariantIds = [];

        foreach ($submittedVariants as $row) {
            if (!is_array($row)) {
                continue;
            }

            $sku = trim((string) ($row['sku'] ?? ''));
            $label = trim((string) ($row['variant_label'] ?? ''));
            if ($sku === '' || $label === '') {
                continue;
            }

            $barcode = isset($row['barcode']) && trim((string) $row['barcode']) !== ''
                ? trim((string) $row['barcode'])
                : null;

            $rawAttrMap = $row['attributes'] ?? [];
            if (is_string($rawAttrMap)) {
                $decoded = json_decode($rawAttrMap, true);
                $attrMap = is_array($decoded) ? $decoded : [];
            } elseif (is_array($rawAttrMap)) {
                $attrMap = $rawAttrMap;
            } else {
                $attrMap = [];
            }

            $canEditCost = \Illuminate\Support\Facades\Gate::allows('view_cost_and_profit');
            $hasExplicitCost = $canEditCost && array_key_exists('cost', $row) && $row['cost'] !== null && $row['cost'] !== '';
            $priceVnd = max(0, (int) round((float) ($row['price'] ?? $product->product_price)));
            $costVnd = $hasExplicitCost
                ? max(0, (int) round((float) $row['cost']))
                : max(0, (int) round((float) $product->product_cost));
            $hasQuantityInput = array_key_exists('quantity', $row) && $row['quantity'] !== null && $row['quantity'] !== '';
            $targetQty = $hasQuantityInput ? max(0, (int) $row['quantity']) : null;
            $isActive = array_key_exists('is_active', $row) ? (bool) $row['is_active'] : true;

            $existing = null;
            if (!empty($row['id'])) {
                $existing = ProductVariant::query()
                    ->where('product_id', $product->id)
                    ->whereKey((int) $row['id'])
                    ->first();
            }
            if ($existing === null) {
                $existing = ProductVariant::query()
                    ->where('product_id', $product->id)
                    ->where('sku', $sku)
                    ->first();
            }

            if ($existing !== null) {
                if (!$hasExplicitCost) {
                    $costVnd = max(0, (int) round((float) $existing->cost));
                }
                $existing->update([
                    'sku' => $sku,
                    'barcode' => $barcode,
                    'variant_label' => $label,
                    'attributes' => $attrMap,
                    'price' => $priceVnd,
                    'cost' => $costVnd,
                    'is_active' => $isActive,
                ]);

                if ($targetQty !== null && $targetQty !== (int) $existing->quantity) {
                    $this->stockService->setTo(
                        product: $product,
                        targetQuantity: $targetQty,
                        type: StockMovement::TYPE_ADJUSTMENT,
                        reference: $product,
                        note: 'Điều chỉnh tồn kho biến thể ' . $label,
                        unitCostVnd: $costVnd,
                        userId: $userId,
                        variantId: (int) $existing->id
                    );
                }

                $keptVariantIds[] = (int) $existing->id;
            } else {
                $createdVariant = ProductVariant::create([
                    'product_id' => $product->id,
                    'sku' => $sku,
                    'barcode' => $barcode,
                    'variant_label' => $label,
                    'attributes' => $attrMap,
                    'price' => $priceVnd,
                    'cost' => $costVnd,
                    'quantity' => 0,
                    'is_active' => $isActive,
                ]);

                if ($targetQty !== null && $targetQty > 0) {
                    $this->stockService->move(
                        product: $product,
                        quantityDelta: $targetQty,
                        type: StockMovement::TYPE_OPENING,
                        reference: $product,
                        note: 'Tồn đầu kỳ biến thể ' . $label,
                        unitCostVnd: $costVnd,
                        userId: $userId,
                        enforceStockCheck: false,
                        variantId: (int) $createdVariant->id
                    );
                }

                $keptVariantIds[] = (int) $createdVariant->id;
            }
        }

        // Remove variants omitted from the form safely
        $removedVariants = ProductVariant::query()
            ->where('product_id', $product->id)
            ->whereNotIn('id', $keptVariantIds)
            ->get();

        foreach ($removedVariants as $removed) {
            if ((int) $removed->quantity !== 0) {
                $this->stockService->setTo(
                    product: $product,
                    targetQuantity: 0,
                    type: StockMovement::TYPE_ADJUSTMENT,
                    reference: $product,
                    note: 'Thu hồi tồn do xóa biến thể ' . $removed->variant_label,
                    unitCostVnd: (int) round($removed->cost),
                    userId: $userId,
                    variantId: (int) $removed->id
                );
            }
            $removed->delete();
        }

        // Final synchronization check on parent product_quantity
        $this->stockService->neutralizeUnassignedStockForVariantProduct($product, $userId);

        $product->unsetRelation('variants');
        $product->unsetRelation('activeVariants');
        $product->unsetRelation('productAttributes');
        PosCatalogService::clearProductsCache();
    }

    /**
     * Resolve variant metadata for a server-side Shoppingcart item.
     *
     * @return array{variant_id: int|null, variant_label: string|null}
     */
    public function resolveCartVariant(int $productId, mixed $options = null): array
    {
        if (!Schema::hasTable('product_variants')) {
            return ['variant_id' => null, 'variant_label' => null];
        }

        $opts = $options instanceof \Illuminate\Support\Collection
            ? $options->all()
            : (is_array($options) ? $options : (is_object($options) ? get_object_vars($options) : []));

        $variantId = !empty($opts['variant_id']) ? (int) $opts['variant_id'] : null;

        if ($variantId !== null) {
            $variant = ProductVariant::query()
                ->where('product_id', $productId)
                ->whereKey($variantId)
                ->first();

            if ($variant !== null) {
                return [
                    'variant_id' => (int) $variant->id,
                    'variant_label' => (string) $variant->variant_label,
                ];
            }
        }

        return ['variant_id' => null, 'variant_label' => null];
    }

    private function slugifyCodeSegment(string $value): string
    {
        $ascii = Str::ascii(str_replace(['đ', 'Đ'], ['d', 'D'], $value));
        $cleaned = preg_replace('/[^A-Za-z0-9]+/', '', $ascii) ?: '';
        return strtoupper($cleaned);
    }
}

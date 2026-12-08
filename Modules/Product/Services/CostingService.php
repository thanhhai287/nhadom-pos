<?php

namespace Modules\Product\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductVariant;
use Modules\Setting\Entities\Setting;

class CostingService
{
    public const METHOD_WEIGHTED_AVERAGE = 'weighted_average';
    public const METHOD_FIXED = 'fixed';

    public const METHOD_LABELS = [
        self::METHOD_WEIGHTED_AVERAGE => 'Giá vốn bình quân gia quyền (Tự động tính lại khi nhập hàng)',
        self::METHOD_FIXED => 'Giá vốn cố định (Giữ nguyên giá vốn đã khai báo)',
    ];

    public function getCurrentMethod(): string
    {
        if (!Schema::hasTable('settings') || !Schema::hasColumn('settings', 'costing_method')) {
            return self::METHOD_WEIGHTED_AVERAGE;
        }

        $method = Setting::without(['currency'])->value('costing_method');

        return in_array($method, [self::METHOD_WEIGHTED_AVERAGE, self::METHOD_FIXED], true)
            ? (string) $method
            : self::METHOD_WEIGHTED_AVERAGE;
    }

    /**
     * Pure formula for Weighted Average Cost (in whole VND):
     * new_cost = round((max(0, old_qty) * old_cost + received_base_qty * received_base_unit_cost) / (max(0, old_qty) + received_base_qty))
     * Safe when old_qty <= 0 => new_cost = received_base_unit_cost.
     */
    public static function calculateWeightedAverageCost(
        int $oldQty,
        int $oldCostVnd,
        int $receivedBaseQty,
        int $receivedBaseUnitCostVnd
    ): int {
        if ($receivedBaseQty <= 0) {
            return max(0, $oldCostVnd);
        }

        $effectiveOldQty = max(0, $oldQty);
        $safeOldCost = max(0, $oldCostVnd);
        $safeReceivedCost = max(0, $receivedBaseUnitCostVnd);

        if ($effectiveOldQty === 0) {
            return $safeReceivedCost;
        }

        $denominator = $effectiveOldQty + $receivedBaseQty;

        return (int) round((($effectiveOldQty * $safeOldCost) + ($receivedBaseQty * $safeReceivedCost)) / $denominator);
    }

    /**
     * Apply purchase receipt costing BEFORE StockService increments product/variant stock.
     * Must be called inside the purchase DB transaction.
     *
     * @return int Resolved unit cost in whole VND after applying costing rule.
     */
    public function applyPurchaseReceiptBeforeStockMove(
        Product|int $product,
        int $receivedBaseQty,
        int $receivedBaseUnitCostVnd,
        ?int $variantId = null
    ): int {
        $callback = function () use ($product, $receivedBaseQty, $receivedBaseUnitCostVnd, $variantId): int {
            $productId = $product instanceof Product ? (int) $product->id : (int) $product;

            /** @var Product $lockedProduct */
            $lockedProduct = Product::without(['media'])
                ->whereKey($productId)
                ->lockForUpdate()
                ->firstOrFail();

            $method = $this->getCurrentMethod();

            if ($variantId !== null && Schema::hasTable('product_variants')) {
                /** @var ProductVariant|null $lockedVariant */
                $lockedVariant = ProductVariant::query()
                    ->where('product_id', $lockedProduct->id)
                    ->whereKey($variantId)
                    ->lockForUpdate()
                    ->first();

                if ($lockedVariant !== null) {
                    $currentVariantCost = ((float) $lockedVariant->cost) > 0
                        ? (int) round($lockedVariant->cost)
                        : (int) round($lockedProduct->product_cost);

                    if ($method !== self::METHOD_WEIGHTED_AVERAGE || $receivedBaseQty <= 0) {
                        return max(0, $currentVariantCost);
                    }

                    $newVariantCost = self::calculateWeightedAverageCost(
                        oldQty: (int) $lockedVariant->quantity,
                        oldCostVnd: $currentVariantCost,
                        receivedBaseQty: $receivedBaseQty,
                        receivedBaseUnitCostVnd: $receivedBaseUnitCostVnd
                    );

                    $lockedVariant->update([
                        'cost' => $newVariantCost,
                    ]);

                    // Update parent product weighted average cost across active variants
                    $allVariants = ProductVariant::query()
                        ->where('product_id', $lockedProduct->id)
                        ->where('is_active', true)
                        ->lockForUpdate()
                        ->get();

                    $weightedSum = 0;
                    $qtySum = 0;
                    foreach ($allVariants as $var) {
                        $vQty = (int) $var->id === (int) $lockedVariant->id
                            ? (max(0, (int) $var->quantity) + $receivedBaseQty)
                            : max(0, (int) $var->quantity);
                        $vCost = (int) $var->id === (int) $lockedVariant->id
                            ? $newVariantCost
                            : (int) round(((float) $var->cost) > 0 ? $var->cost : $lockedProduct->product_cost);

                        $weightedSum += $vQty * max(0, $vCost);
                        $qtySum += $vQty;
                    }

                    $newParentCost = $qtySum > 0 ? (int) round($weightedSum / $qtySum) : $newVariantCost;
                    $lockedProduct->update([
                        'product_cost' => $newParentCost,
                    ]);

                    return $newVariantCost;
                }
            }

            $currentProductCost = max(0, (int) round($lockedProduct->product_cost));
            if ($method !== self::METHOD_WEIGHTED_AVERAGE || $receivedBaseQty <= 0) {
                return $currentProductCost;
            }

            $newProductCost = self::calculateWeightedAverageCost(
                oldQty: (int) $lockedProduct->product_quantity,
                oldCostVnd: $currentProductCost,
                receivedBaseQty: $receivedBaseQty,
                receivedBaseUnitCostVnd: $receivedBaseUnitCostVnd
            );

            $lockedProduct->update([
                'product_cost' => $newProductCost,
            ]);

            return $newProductCost;
        };

        if (DB::transactionLevel() > 0) {
            return $callback();
        }

        return DB::transaction($callback);
    }

    /**
     * Pure inverse of {@see calculateWeightedAverageCost()}: remove a previously received lot from the average.
     * cost_before = (qty_now * cost_now - removed_qty * removed_cost) / (qty_now - removed_qty)
     * Falls back to the current cost when the remaining quantity is <= 0 or the result would be negative.
     */
    public static function calculateCostAfterRemovingReceipt(
        int $currentQty,
        int $currentCostVnd,
        int $removedBaseQty,
        int $removedBaseUnitCostVnd
    ): int {
        $safeCurrentCost = max(0, $currentCostVnd);
        $remainingQty = $currentQty - $removedBaseQty;

        if ($removedBaseQty <= 0 || $currentQty <= 0 || $remainingQty <= 0) {
            return $safeCurrentCost;
        }

        $value = ($currentQty * $safeCurrentCost) - ($removedBaseQty * max(0, $removedBaseUnitCostVnd));
        if ($value < 0) {
            return $safeCurrentCost;
        }

        return (int) round($value / $remainingQty);
    }

    /**
     * Undo the weighted-average effect of a purchase receipt BEFORE StockService removes the received stock
     * (purchase edited or deleted). Without this, editing a purchase re-applies the receipt on top of itself
     * and the average cost drifts. Must be called inside the purchase DB transaction.
     */
    public function reversePurchaseReceiptBeforeStockMove(
        Product|int $product,
        int $removedBaseQty,
        int $removedBaseUnitCostVnd,
        ?int $variantId = null
    ): void {
        $callback = function () use ($product, $removedBaseQty, $removedBaseUnitCostVnd, $variantId): void {
            if ($removedBaseQty <= 0 || $this->getCurrentMethod() !== self::METHOD_WEIGHTED_AVERAGE) {
                return;
            }

            $productId = $product instanceof Product ? (int) $product->id : (int) $product;

            /** @var Product $lockedProduct */
            $lockedProduct = Product::without(['media'])
                ->whereKey($productId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($variantId !== null && Schema::hasTable('product_variants')) {
                /** @var ProductVariant|null $lockedVariant */
                $lockedVariant = ProductVariant::query()
                    ->where('product_id', $lockedProduct->id)
                    ->whereKey($variantId)
                    ->lockForUpdate()
                    ->first();

                if ($lockedVariant !== null) {
                    $currentVariantCost = ((float) $lockedVariant->cost) > 0
                        ? (int) round($lockedVariant->cost)
                        : (int) round($lockedProduct->product_cost);

                    $newVariantCost = self::calculateCostAfterRemovingReceipt(
                        currentQty: (int) $lockedVariant->quantity,
                        currentCostVnd: $currentVariantCost,
                        removedBaseQty: $removedBaseQty,
                        removedBaseUnitCostVnd: $removedBaseUnitCostVnd
                    );

                    $lockedVariant->update(['cost' => $newVariantCost]);

                    $allVariants = ProductVariant::query()
                        ->where('product_id', $lockedProduct->id)
                        ->where('is_active', true)
                        ->lockForUpdate()
                        ->get();

                    $weightedSum = 0;
                    $qtySum = 0;
                    foreach ($allVariants as $var) {
                        $isTarget = (int) $var->id === (int) $lockedVariant->id;
                        $vQty = $isTarget
                            ? max(0, (int) $var->quantity - $removedBaseQty)
                            : max(0, (int) $var->quantity);
                        $vCost = $isTarget
                            ? $newVariantCost
                            : (int) round(((float) $var->cost) > 0 ? $var->cost : $lockedProduct->product_cost);

                        $weightedSum += $vQty * max(0, $vCost);
                        $qtySum += $vQty;
                    }

                    if ($qtySum > 0) {
                        $lockedProduct->update(['product_cost' => (int) round($weightedSum / $qtySum)]);
                    }

                    return;
                }
            }

            $newProductCost = self::calculateCostAfterRemovingReceipt(
                currentQty: (int) $lockedProduct->product_quantity,
                currentCostVnd: max(0, (int) round($lockedProduct->product_cost)),
                removedBaseQty: $removedBaseQty,
                removedBaseUnitCostVnd: $removedBaseUnitCostVnd
            );

            $lockedProduct->update(['product_cost' => $newProductCost]);
        };

        if (DB::transactionLevel() > 0) {
            $callback();

            return;
        }

        DB::transaction($callback);
    }

    /**
     * Resolve current unit cost (in whole VND) for a sale line at the moment of sale, scaled by unitRatio.
     */
    public function resolveLineCostAtSaleTime(Product $product, ?ProductVariant $variant = null, int $unitRatio = 1): int
    {
        $ratio = max(1, $unitRatio);
        $baseCostVnd = ($variant !== null && ((float) $variant->cost) > 0)
            ? max(0, (int) round($variant->cost))
            : max(0, (int) round($product->product_cost));

        return $baseCostVnd * $ratio;
    }
}

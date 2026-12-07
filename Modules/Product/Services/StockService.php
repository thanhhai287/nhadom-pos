<?php

namespace Modules\Product\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\StockMovement;
use Modules\Sale\Services\PosCatalogService;
use Modules\Setting\Entities\Setting;

class StockService
{
    /**
     * Record a signed stock delta inside a database transaction with row-level locking.
     * All unit costs passed to $unitCostVnd are whole VND integers and stored × 100 in BIGINT.
     */
    public function move(
        Product|int $product,
        int $quantityDelta,
        string $type,
        ?Model $reference = null,
        ?string $note = null,
        ?int $unitCostVnd = null,
        ?int $userId = null,
        bool $enforceStockCheck = false,
        ?int $variantId = null,
        ?int $warehouseId = null
    ): StockMovement {
        $this->assertValidType($type);

        $callback = function () use (
            $product,
            $quantityDelta,
            $type,
            $reference,
            $note,
            $unitCostVnd,
            $userId,
            $enforceStockCheck,
            $variantId,
            $warehouseId
        ): StockMovement {
            $productId = $product instanceof Product ? (int) $product->id : (int) $product;

            /** @var Product $lockedProduct */
            $lockedProduct = Product::without(['media'])
                ->whereKey($productId)
                ->lockForUpdate()
                ->firstOrFail();

            $quantityBefore = (int) $lockedProduct->product_quantity;
            $quantityAfter = $quantityBefore + $quantityDelta;

            if ($enforceStockCheck && $quantityDelta < 0 && $quantityAfter < 0) {
                $setting = Setting::without(['currency'])->first();
                $allowNegativeStock = $setting ? (bool) ($setting->allow_negative_stock ?? true) : true;

                if (!$allowNegativeStock) {
                    throw ValidationException::withMessages([
                        'items' => [
                            sprintf(
                                'Sản phẩm không đủ tồn kho: %s (tồn %d, cần %d).',
                                $lockedProduct->product_name,
                                $quantityBefore,
                                abs($quantityDelta)
                            ),
                        ],
                    ]);
                }

                Log::warning('Stock movement with negative stock allowed', [
                    'product_id' => $lockedProduct->id,
                    'product_name' => $lockedProduct->product_name,
                    'type' => $type,
                    'stock_before' => $quantityBefore,
                    'delta' => $quantityDelta,
                    'stock_after' => $quantityAfter,
                    'user_id' => $userId ?? auth()->id(),
                ]);
            }

            if ($quantityAfter !== $quantityBefore) {
                $lockedProduct->update([
                    'product_quantity' => $quantityAfter,
                ]);
            }

            $resolvedCostVnd = $unitCostVnd !== null
                ? max(0, $unitCostVnd)
                : max(0, (int) round($lockedProduct->product_cost));

            $movement = StockMovement::create([
                'product_id' => $lockedProduct->id,
                'variant_id' => $variantId,
                'warehouse_id' => $warehouseId,
                'type' => $type,
                'quantity' => $quantityDelta,
                'quantity_before' => $quantityBefore,
                'quantity_after' => $quantityAfter,
                'unit_cost' => $resolvedCostVnd * 100,
                'reference_type' => $reference ? $reference->getMorphClass() : null,
                'reference_id' => $reference ? $reference->getKey() : null,
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'user_id' => $userId ?? auth()->id(),
                'created_at' => now(),
            ]);

            if ($product instanceof Product) {
                $product->product_quantity = $quantityAfter;
                $product->syncOriginalAttribute('product_quantity');
            }

            PosCatalogService::clearProductsCache();

            return $movement;
        };

        return $this->runInTransaction($callback);
    }

    /**
     * Set absolute stock level for a product (used for stocktakes or absolute reconciliations).
     */
    public function setTo(
        Product|int $product,
        int $targetQuantity,
        string $type = StockMovement::TYPE_STOCKTAKE,
        ?Model $reference = null,
        ?string $note = null,
        ?int $unitCostVnd = null,
        ?int $userId = null,
        ?int $variantId = null,
        ?int $warehouseId = null
    ): StockMovement {
        $this->assertValidType($type);

        $callback = function () use (
            $product,
            $targetQuantity,
            $type,
            $reference,
            $note,
            $unitCostVnd,
            $userId,
            $variantId,
            $warehouseId
        ): StockMovement {
            $productId = $product instanceof Product ? (int) $product->id : (int) $product;

            /** @var Product $lockedProduct */
            $lockedProduct = Product::without(['media'])
                ->whereKey($productId)
                ->lockForUpdate()
                ->firstOrFail();

            $quantityBefore = (int) $lockedProduct->product_quantity;
            $delta = $targetQuantity - $quantityBefore;

            return $this->move(
                product: $lockedProduct,
                quantityDelta: $delta,
                type: $type,
                reference: $reference,
                note: $note,
                unitCostVnd: $unitCostVnd,
                userId: $userId,
                enforceStockCheck: false,
                variantId: $variantId,
                warehouseId: $warehouseId
            );
        };

        return $this->runInTransaction($callback);
    }

    /**
     * Record initial opening movement for a newly created Product model (e.g. via factory or direct Eloquent create)
     * without mutating the product row again or duplicating an existing opening movement.
     */
    public function recordInitialOpeningForCreatedProduct(Product $product): ?StockMovement
    {
        $initialQty = (int) ($product->product_quantity ?? 0);
        if ($initialQty === 0 || !Schema::hasTable('stock_movements')) {
            return null;
        }

        return $this->runInTransaction(function () use ($product): ?StockMovement {
            /** @var Product|null $lockedProduct */
            $lockedProduct = Product::without(['media'])
                ->whereKey($product->id)
                ->lockForUpdate()
                ->first();

            if ($lockedProduct === null) {
                return null;
            }

            $qty = (int) $lockedProduct->product_quantity;
            if ($qty === 0) {
                return null;
            }

            $alreadyHasMovement = StockMovement::query()
                ->where('product_id', $lockedProduct->id)
                ->exists();

            if ($alreadyHasMovement) {
                return null;
            }

            $costVnd = max(0, (int) round($lockedProduct->product_cost));

            return StockMovement::create([
                'product_id' => $lockedProduct->id,
                'variant_id' => null,
                'warehouse_id' => null,
                'type' => StockMovement::TYPE_OPENING,
                'quantity' => $qty,
                'quantity_before' => 0,
                'quantity_after' => $qty,
                'unit_cost' => $costVnd * 100,
                'reference_type' => $lockedProduct->getMorphClass(),
                'reference_id' => $lockedProduct->id,
                'note' => 'Tồn kho đầu kỳ',
                'user_id' => auth()->id(),
                'created_at' => $lockedProduct->created_at ?? now(),
            ]);
        });
    }

    private function assertValidType(string $type): void
    {
        if (!array_key_exists($type, StockMovement::TYPE_LABELS)) {
            throw new InvalidArgumentException(sprintf('Loại giao dịch thẻ kho không hợp lệ: "%s".', $type));
        }
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function runInTransaction(callable $callback): mixed
    {
        if (DB::transactionLevel() > 0) {
            return $callback();
        }

        return DB::transaction($callback);
    }
}

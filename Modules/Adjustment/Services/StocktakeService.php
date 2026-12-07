<?php

namespace Modules\Adjustment\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Adjustment\Entities\Stocktake;
use Modules\Adjustment\Entities\StocktakeItem;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\Product\Entities\ProductVariant;
use Modules\Product\Entities\StockMovement;
use Modules\Product\Services\StockService;

class StocktakeService
{
    public const LOCKED_MESSAGE = 'Phiếu kiểm kho đã chốt cân bằng hoặc đã hủy nên bị khóa, không thể chỉnh sửa hay thao tác lại.';

    public function __construct(
        private readonly StockService $stockService
    ) {
    }

    /**
     * Create a new draft stocktake and optionally pre-populate items by category or all active products.
     */
    public function createDraft(array $data, ?int $userId = null): Stocktake
    {
        return DB::transaction(function () use ($data, $userId): Stocktake {
            $scope = (string) ($data['scope'] ?? 'empty');
            $defaultCountMode = (string) ($data['default_counted_mode'] ?? 'system');
            $note = isset($data['note']) && trim((string) $data['note']) !== ''
                ? trim((string) $data['note'])
                : null;

            $stocktake = Stocktake::create([
                'reference' => $this->generateUniqueReference(),
                'status' => Stocktake::STATUS_DRAFT,
                'note' => $note,
                'created_by' => $userId,
            ]);

            if ($scope === 'category' && !empty($data['category_id'])) {
                $this->populateItemsByQuery($stocktake, (int) $data['category_id'], $defaultCountMode);
            } elseif ($scope === 'all') {
                $this->populateItemsByQuery($stocktake, null, $defaultCountMode);
            }

            $this->recalculateTotals($stocktake);

            return $stocktake->fresh(['items.product', 'items.variant', 'creator']);
        });
    }

    /**
     * Scan barcode / product_code / variant SKU:
     * - If already in draft stocktake: increment counted_quantity by $step (or unit ratio if unit barcode scanned).
     * - If not yet in draft stocktake: add new row with counted_quantity = $step.
     *
     * @return array{stocktake: Stocktake, item: StocktakeItem, added_new: bool, increment: int}
     */
    public function scanOrAddCode(Stocktake $stocktake, string $rawCode, int $step = 1): array
    {
        $code = trim($rawCode);
        if ($code === '') {
            throw ValidationException::withMessages([
                'code' => ['Vui lòng nhập hoặc quét mã vạch / mã sản phẩm.'],
            ]);
        }

        $baseStep = max(1, $step);

        return DB::transaction(function () use ($stocktake, $code, $baseStep): array {
            $lockedStocktake = $this->lockAndAssertDraft($stocktake);

            [$product, $variant, $multiplier] = $this->resolveProductOrVariantByCode($code);
            $increment = $baseStep * $multiplier;

            [$sysQty, $costVnd] = $this->resolveCurrentSystemStockAndCost($product, $variant);
            $variantId = $variant?->id;
            $variantKey = $variantId ? (int) $variantId : 0;

            /** @var StocktakeItem|null $existing */
            $existing = StocktakeItem::query()
                ->where('stocktake_id', $lockedStocktake->id)
                ->where('product_id', $product->id)
                ->where('variant_key', $variantKey)
                ->lockForUpdate()
                ->first();

            $addedNew = false;

            if ($existing === null) {
                $addedNew = true;
                $counted = $increment;
                $diffQty = $counted - $sysQty;
                $existing = StocktakeItem::create([
                    'stocktake_id' => $lockedStocktake->id,
                    'product_id' => $product->id,
                    'variant_id' => $variantId,
                    'variant_key' => $variantKey,
                    'system_quantity_initial' => $sysQty,
                    'system_quantity' => $sysQty,
                    'in_progress_delta' => 0,
                    'counted_quantity' => $counted,
                    'difference_quantity' => $diffQty,
                    'unit_cost' => $costVnd * 100,
                    'difference_value' => $diffQty * ($costVnd * 100),
                ]);
            } else {
                $counted = max(0, (int) $existing->counted_quantity + $increment);
                $diffQty = $counted - $sysQty;
                $existing->update([
                    'system_quantity' => $sysQty,
                    'in_progress_delta' => $sysQty - (int) $existing->system_quantity_initial,
                    'counted_quantity' => $counted,
                    'difference_quantity' => $diffQty,
                    'unit_cost' => $costVnd * 100,
                    'difference_value' => $diffQty * ($costVnd * 100),
                ]);
            }

            $this->recalculateTotals($lockedStocktake);

            return [
                'stocktake' => $lockedStocktake->fresh(),
                'item' => $existing->fresh(['product', 'variant']),
                'added_new' => $addedNew,
                'increment' => $increment,
            ];
        });
    }

    /**
     * Manually add a single product/variant to a draft stocktake.
     */
    public function addManualItem(
        Stocktake $stocktake,
        int $productId,
        ?int $variantId = null,
        ?int $countedQuantity = null
    ): StocktakeItem {
        return DB::transaction(function () use ($stocktake, $productId, $variantId, $countedQuantity): StocktakeItem {
            $lockedStocktake = $this->lockAndAssertDraft($stocktake);

            $product = Product::without(['media'])->findOrFail($productId);
            $activeVariants = ProductVariant::query()
                ->where('product_id', $product->id)
                ->where('is_active', true)
                ->orderBy('id')
                ->get();

            $resolvedVariant = null;
            if ($variantId !== null) {
                $resolvedVariant = $activeVariants->firstWhere('id', $variantId);
                if ($resolvedVariant === null) {
                    throw ValidationException::withMessages([
                        'variant_id' => ['Biến thể sản phẩm không hợp lệ hoặc đã ngừng kinh doanh.'],
                    ]);
                }
            } elseif ($activeVariants->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'variant_id' => [
                        sprintf('Sản phẩm "%s" có biến thể, vui lòng chọn biến thể cần kiểm đếm.', $product->product_name),
                    ],
                ]);
            }

            [$sysQty, $costVnd] = $this->resolveCurrentSystemStockAndCost($product, $resolvedVariant);
            $vId = $resolvedVariant?->id;
            $vKey = $vId ? (int) $vId : 0;

            /** @var StocktakeItem|null $existing */
            $existing = StocktakeItem::query()
                ->where('stocktake_id', $lockedStocktake->id)
                ->where('product_id', $product->id)
                ->where('variant_key', $vKey)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $nextCounted = $countedQuantity !== null
                    ? max(0, $countedQuantity)
                    : ((int) $existing->counted_quantity + 1);
                $diffQty = $nextCounted - $sysQty;
                $existing->update([
                    'system_quantity' => $sysQty,
                    'in_progress_delta' => $sysQty - (int) $existing->system_quantity_initial,
                    'counted_quantity' => $nextCounted,
                    'difference_quantity' => $diffQty,
                    'unit_cost' => $costVnd * 100,
                    'difference_value' => $diffQty * ($costVnd * 100),
                ]);
                $item = $existing;
            } else {
                $nextCounted = $countedQuantity !== null ? max(0, $countedQuantity) : $sysQty;
                $diffQty = $nextCounted - $sysQty;
                $item = StocktakeItem::create([
                    'stocktake_id' => $lockedStocktake->id,
                    'product_id' => $product->id,
                    'variant_id' => $vId,
                    'variant_key' => $vKey,
                    'system_quantity_initial' => $sysQty,
                    'system_quantity' => $sysQty,
                    'in_progress_delta' => 0,
                    'counted_quantity' => $nextCounted,
                    'difference_quantity' => $diffQty,
                    'unit_cost' => $costVnd * 100,
                    'difference_value' => $diffQty * ($costVnd * 100),
                ]);
            }

            $this->recalculateTotals($lockedStocktake);

            return $item->fresh(['product', 'variant']);
        });
    }

    /**
     * Add all products/variants belonging to a category that are not yet in the draft stocktake.
     */
    public function addByCategory(Stocktake $stocktake, int $categoryId, string $defaultCountMode = 'system'): int
    {
        Category::query()->findOrFail($categoryId);

        return DB::transaction(function () use ($stocktake, $categoryId, $defaultCountMode): int {
            $lockedStocktake = $this->lockAndAssertDraft($stocktake);
            $addedCount = $this->populateItemsByQuery($lockedStocktake, $categoryId, $defaultCountMode);
            $this->recalculateTotals($lockedStocktake);

            return $addedCount;
        });
    }

    /**
     * Add all products/active variants in the catalog that are not yet in the draft stocktake.
     */
    public function addAllProducts(Stocktake $stocktake, string $defaultCountMode = 'system'): int
    {
        return DB::transaction(function () use ($stocktake, $defaultCountMode): int {
            $lockedStocktake = $this->lockAndAssertDraft($stocktake);
            $addedCount = $this->populateItemsByQuery($lockedStocktake, null, $defaultCountMode);
            $this->recalculateTotals($lockedStocktake);

            return $addedCount;
        });
    }

    /**
     * Update a single item's counted quantity (used by mobile touch stepper & quick edit).
     */
    public function updateItemCount(
        Stocktake $stocktake,
        StocktakeItem $item,
        int $countedQuantity,
        ?string $itemNote = null
    ): StocktakeItem {
        if ($countedQuantity < 0) {
            throw ValidationException::withMessages([
                'counted_quantity' => ['Số lượng đếm thực tế không được nhỏ hơn 0.'],
            ]);
        }

        return DB::transaction(function () use ($stocktake, $item, $countedQuantity, $itemNote): StocktakeItem {
            $lockedStocktake = $this->lockAndAssertDraft($stocktake);

            /** @var StocktakeItem|null $lockedItem */
            $lockedItem = StocktakeItem::query()
                ->where('stocktake_id', $lockedStocktake->id)
                ->whereKey($item->id)
                ->lockForUpdate()
                ->first();

            if ($lockedItem === null) {
                throw ValidationException::withMessages([
                    'item' => ['Dòng kiểm kho không thuộc phiếu kiểm kho này.'],
                ]);
            }

            $product = Product::without(['media'])->findOrFail($lockedItem->product_id);
            $variant = $lockedItem->variant_id
                ? ProductVariant::query()->where('product_id', $product->id)->find($lockedItem->variant_id)
                : null;

            [$sysQty, $costVnd] = $this->resolveCurrentSystemStockAndCost($product, $variant);
            $diffQty = $countedQuantity - $sysQty;

            $updatePayload = [
                'system_quantity' => $sysQty,
                'in_progress_delta' => $sysQty - (int) $lockedItem->system_quantity_initial,
                'counted_quantity' => $countedQuantity,
                'difference_quantity' => $diffQty,
                'unit_cost' => $costVnd * 100,
                'difference_value' => $diffQty * ($costVnd * 100),
            ];

            if ($itemNote !== null) {
                $trimmed = trim($itemNote);
                $updatePayload['note'] = $trimmed !== '' ? $trimmed : null;
            }

            $lockedItem->update($updatePayload);
            $this->recalculateTotals($lockedStocktake);

            return $lockedItem->fresh(['product', 'variant']);
        });
    }

    /**
     * Bulk save draft counted quantities and stocktake note.
     *
     * @param array<int|string, array<string, mixed>|int|string> $itemsInput
     */
    public function updateDraftItems(Stocktake $stocktake, array $itemsInput, ?string $note = null): Stocktake
    {
        return DB::transaction(function () use ($stocktake, $itemsInput, $note): Stocktake {
            $lockedStocktake = $this->lockAndAssertDraft($stocktake);

            if ($note !== null) {
                $trimmedNote = trim($note);
                $lockedStocktake->update([
                    'note' => $trimmedNote !== '' ? $trimmedNote : null,
                ]);
            }

            $existingItems = StocktakeItem::query()
                ->where('stocktake_id', $lockedStocktake->id)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($itemsInput as $itemId => $entry) {
                /** @var StocktakeItem|null $lockedItem */
                $lockedItem = $existingItems->get((int) $itemId);
                if ($lockedItem === null) {
                    continue;
                }

                $rawCounted = is_array($entry) ? ($entry['counted_quantity'] ?? 0) : $entry;
                $counted = max(0, (int) $rawCounted);
                $itemNote = is_array($entry) && array_key_exists('note', $entry)
                    ? (trim((string) $entry['note']) ?: null)
                    : $lockedItem->note;

                $product = Product::without(['media'])->find($lockedItem->product_id);
                if ($product === null) {
                    continue;
                }
                $variant = $lockedItem->variant_id
                    ? ProductVariant::query()->where('product_id', $product->id)->find($lockedItem->variant_id)
                    : null;

                [$sysQty, $costVnd] = $this->resolveCurrentSystemStockAndCost($product, $variant);
                $diffQty = $counted - $sysQty;

                $lockedItem->update([
                    'system_quantity' => $sysQty,
                    'in_progress_delta' => $sysQty - (int) $lockedItem->system_quantity_initial,
                    'counted_quantity' => $counted,
                    'difference_quantity' => $diffQty,
                    'unit_cost' => $costVnd * 100,
                    'difference_value' => $diffQty * ($costVnd * 100),
                    'note' => $itemNote,
                ]);
            }

            $this->recalculateTotals($lockedStocktake);

            return $lockedStocktake->fresh(['items.product', 'items.variant']);
        });
    }

    /**
     * Remove a single item from a draft stocktake.
     */
    public function removeItem(Stocktake $stocktake, StocktakeItem $item): void
    {
        DB::transaction(function () use ($stocktake, $item): void {
            $lockedStocktake = $this->lockAndAssertDraft($stocktake);

            $lockedItem = StocktakeItem::query()
                ->where('stocktake_id', $lockedStocktake->id)
                ->whereKey($item->id)
                ->lockForUpdate()
                ->first();

            if ($lockedItem === null) {
                throw ValidationException::withMessages([
                    'item' => ['Dòng kiểm kho không tồn tại trong phiếu này.'],
                ]);
            }

            $lockedItem->delete();
            $this->recalculateTotals($lockedStocktake);
        });
    }

    /**
     * Cancel a draft stocktake and lock it permanently.
     */
    public function cancel(Stocktake $stocktake, ?int $userId = null): Stocktake
    {
        return DB::transaction(function () use ($stocktake, $userId): Stocktake {
            $lockedStocktake = $this->lockAndAssertDraft($stocktake);

            $lockedStocktake->update([
                'status' => Stocktake::STATUS_CANCELLED,
                'cancelled_by' => $userId,
                'cancelled_at' => now(),
            ]);

            return $lockedStocktake->fresh();
        });
    }

    /**
     * Balance inventory to match physical counted quantities:
     * - Re-reads latest system stock under FOR UPDATE lock to handle sales/purchases that occurred while draft was open.
     * - Calls StockService::setTo(..., StockMovement::TYPE_STOCKTAKE) for every line.
     * - Transitions status to 'balanced' and permanently locks the stocktake.
     */
    public function balance(Stocktake $stocktake, ?int $userId = null): Stocktake
    {
        return DB::transaction(function () use ($stocktake, $userId): Stocktake {
            $lockedStocktake = $this->lockAndAssertDraft($stocktake);

            $items = StocktakeItem::query()
                ->where('stocktake_id', $lockedStocktake->id)
                ->orderBy('product_id')
                ->orderBy('variant_key')
                ->lockForUpdate()
                ->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => ['Phiếu kiểm kho chưa có sản phẩm nào để cân bằng.'],
                ]);
            }

            $totalDiffQty = 0;
            $totalDiffValueRaw = 0;

            foreach ($items as $item) {
                /** @var Product $lockedProduct */
                $lockedProduct = Product::without(['media'])
                    ->whereKey($item->product_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $variantId = $item->variant_id ? (int) $item->variant_id : null;
                $lockedVariant = null;

                if ($variantId !== null) {
                    $lockedVariant = ProductVariant::query()
                        ->where('product_id', $lockedProduct->id)
                        ->whereKey($variantId)
                        ->lockForUpdate()
                        ->first();

                    if ($lockedVariant === null) {
                        throw ValidationException::withMessages([
                            'variant_id' => [
                                sprintf('Biến thể của sản phẩm "%s" không còn tồn tại.', $lockedProduct->product_name),
                            ],
                        ]);
                    }

                    $latestSystemQty = (int) $lockedVariant->quantity;
                    $costVnd = max(
                        0,
                        (int) round(((float) $lockedVariant->cost) > 0 ? $lockedVariant->cost : $lockedProduct->product_cost)
                    );
                } else {
                    $latestSystemQty = (int) $lockedProduct->product_quantity;
                    $costVnd = max(0, (int) round($lockedProduct->product_cost));
                }

                $countedQty = max(0, (int) $item->counted_quantity);
                $inProgressDelta = $latestSystemQty - (int) $item->system_quantity_initial;
                $diffQty = $countedQty - $latestSystemQty;
                $diffValueRaw = $diffQty * ($costVnd * 100);

                $item->update([
                    'system_quantity' => $latestSystemQty,
                    'in_progress_delta' => $inProgressDelta,
                    'difference_quantity' => $diffQty,
                    'unit_cost' => $costVnd * 100,
                    'difference_value' => $diffValueRaw,
                ]);

                $variantSuffix = $lockedVariant ? ' [' . $lockedVariant->variant_label . ']' : '';
                $deltaNote = $inProgressDelta !== 0
                    ? sprintf(' (tồn thay đổi %+d trong lúc kiểm)', $inProgressDelta)
                    : '';
                $itemExtra = $item->note ? ' — ' . $item->note : '';

                $this->stockService->setTo(
                    product: $lockedProduct,
                    targetQuantity: $countedQty,
                    type: StockMovement::TYPE_STOCKTAKE,
                    reference: $lockedStocktake,
                    note: 'Cân bằng kiểm kho ' . $lockedStocktake->reference . $variantSuffix . $deltaNote . $itemExtra,
                    unitCostVnd: $costVnd,
                    userId: $userId,
                    variantId: $variantId
                );

                $totalDiffQty += $diffQty;
                $totalDiffValueRaw += $diffValueRaw;
            }

            $lockedStocktake->update([
                'status' => Stocktake::STATUS_BALANCED,
                'total_items' => $items->count(),
                'total_difference_qty' => $totalDiffQty,
                'total_difference_value' => $totalDiffValueRaw,
                'balanced_by' => $userId,
                'balanced_at' => now(),
            ]);

            return $lockedStocktake->fresh(['items.product', 'items.variant', 'creator', 'balancer']);
        });
    }

    public function assertDraft(Stocktake $stocktake): void
    {
        if (!$stocktake->isDraft()) {
            throw ValidationException::withMessages([
                'status' => [self::LOCKED_MESSAGE],
            ]);
        }
    }

    private function lockAndAssertDraft(Stocktake $stocktake): Stocktake
    {
        /** @var Stocktake $locked */
        $locked = Stocktake::query()
            ->whereKey($stocktake->id)
            ->lockForUpdate()
            ->firstOrFail();

        $this->assertDraft($locked);

        return $locked;
    }

    private function populateItemsByQuery(Stocktake $stocktake, ?int $categoryId, string $defaultCountMode): int
    {
        $query = Product::without(['media'])
            ->with(['activeVariants'])
            ->orderBy('product_name');

        if ($categoryId !== null) {
            $query->where('category_id', $categoryId);
        }

        $products = $query->get();
        if ($products->isEmpty()) {
            return 0;
        }

        $existingKeys = StocktakeItem::query()
            ->where('stocktake_id', $stocktake->id)
            ->get(['product_id', 'variant_key'])
            ->mapWithKeys(fn (StocktakeItem $i) => [$i->product_id . ':' . $i->variant_key => true])
            ->all();

        $added = 0;

        foreach ($products as $product) {
            if ($product->activeVariants->isNotEmpty()) {
                foreach ($product->activeVariants as $variant) {
                    $key = $product->id . ':' . $variant->id;
                    if (isset($existingKeys[$key])) {
                        continue;
                    }

                    [$sysQty, $costVnd] = $this->resolveCurrentSystemStockAndCost($product, $variant);
                    $counted = $defaultCountMode === 'zero' ? 0 : max(0, $sysQty);
                    $diffQty = $counted - $sysQty;

                    StocktakeItem::create([
                        'stocktake_id' => $stocktake->id,
                        'product_id' => $product->id,
                        'variant_id' => $variant->id,
                        'variant_key' => (int) $variant->id,
                        'system_quantity_initial' => $sysQty,
                        'system_quantity' => $sysQty,
                        'in_progress_delta' => 0,
                        'counted_quantity' => $counted,
                        'difference_quantity' => $diffQty,
                        'unit_cost' => $costVnd * 100,
                        'difference_value' => $diffQty * ($costVnd * 100),
                    ]);

                    $existingKeys[$key] = true;
                    $added++;
                }
            } else {
                $key = $product->id . ':0';
                if (isset($existingKeys[$key])) {
                    continue;
                }

                [$sysQty, $costVnd] = $this->resolveCurrentSystemStockAndCost($product, null);
                $counted = $defaultCountMode === 'zero' ? 0 : max(0, $sysQty);
                $diffQty = $counted - $sysQty;

                StocktakeItem::create([
                    'stocktake_id' => $stocktake->id,
                    'product_id' => $product->id,
                    'variant_id' => null,
                    'variant_key' => 0,
                    'system_quantity_initial' => $sysQty,
                    'system_quantity' => $sysQty,
                    'in_progress_delta' => 0,
                    'counted_quantity' => $counted,
                    'difference_quantity' => $diffQty,
                    'unit_cost' => $costVnd * 100,
                    'difference_value' => $diffQty * ($costVnd * 100),
                ]);

                $existingKeys[$key] = true;
                $added++;
            }
        }

        return $added;
    }

    /**
     * @return array{0: Product, 1: ?ProductVariant, 2: int}
     */
    private function resolveProductOrVariantByCode(string $code): array
    {
        $variant = ProductVariant::query()
            ->where('is_active', true)
            ->where(function ($q) use ($code) {
                $q->where('barcode', $code)
                    ->orWhere('sku', $code);
            })
            ->first();

        if ($variant !== null) {
            $product = Product::without(['media'])->findOrFail($variant->product_id);
            return [$product, $variant, 1];
        }

        $unit = ProductUnit::query()
            ->where('barcode', $code)
            ->first();

        if ($unit !== null) {
            $product = Product::without(['media'])->with('activeVariants')->findOrFail($unit->product_id);
            if ($product->activeVariants->count() > 1) {
                throw ValidationException::withMessages([
                    'code' => [
                        sprintf(
                            'Sản phẩm "%s" có nhiều biến thể. Vui lòng quét mã vạch hoặc SKU của biến thể cụ thể.',
                            $product->product_name
                        ),
                    ],
                ]);
            }

            $onlyVariant = $product->activeVariants->first();
            return [$product, $onlyVariant, max(1, (int) $unit->ratio)];
        }

        $product = Product::without(['media'])
            ->with('activeVariants')
            ->where(function ($q) use ($code) {
                $q->where('product_barcode', $code)
                    ->orWhere('product_code', $code);
            })
            ->first();

        if ($product !== null) {
            if ($product->activeVariants->count() > 1) {
                throw ValidationException::withMessages([
                    'code' => [
                        sprintf(
                            'Sản phẩm "%s" có nhiều biến thể. Vui lòng quét mã vạch hoặc SKU của biến thể cụ thể.',
                            $product->product_name
                        ),
                    ],
                ]);
            }

            return [$product, $product->activeVariants->first(), 1];
        }

        throw ValidationException::withMessages([
            'code' => [sprintf('Không tìm thấy sản phẩm hoặc biến thể khớp mã "%s".', $code)],
        ]);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function resolveCurrentSystemStockAndCost(Product $product, ?ProductVariant $variant): array
    {
        if ($variant !== null) {
            $sysQty = (int) $variant->quantity;
            $costVnd = max(0, (int) round(((float) $variant->cost) > 0 ? $variant->cost : $product->product_cost));
            return [$sysQty, $costVnd];
        }

        return [
            (int) $product->product_quantity,
            max(0, (int) round($product->product_cost)),
        ];
    }

    private function recalculateTotals(Stocktake $stocktake): void
    {
        $aggregates = DB::table('stocktake_items')
            ->where('stocktake_id', $stocktake->id)
            ->selectRaw('COUNT(*) as item_count, COALESCE(SUM(difference_quantity), 0) as diff_qty, COALESCE(SUM(difference_value), 0) as diff_val')
            ->first();

        $stocktake->update([
            'total_items' => (int) ($aggregates->item_count ?? 0),
            'total_difference_qty' => (int) ($aggregates->diff_qty ?? 0),
            'total_difference_value' => (int) ($aggregates->diff_val ?? 0),
        ]);
    }

    private function generateUniqueReference(): string
    {
        $next = ((int) Stocktake::query()->max('id')) + 1;
        do {
            $candidate = make_reference_id('KK', $next);
            $exists = Stocktake::query()->where('reference', $candidate)->exists();
            $next++;
        } while ($exists);

        return $candidate;
    }
}

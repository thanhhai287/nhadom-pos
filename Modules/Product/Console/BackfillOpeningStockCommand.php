<?php

namespace Modules\Product\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductVariant;
use Modules\Product\Entities\StockMovement;

class BackfillOpeningStockCommand extends Command
{
    protected $signature = 'stock:backfill-opening';

    protected $description = 'Tạo bản ghi thẻ kho tồn đầu kỳ (opening) cho các sản phẩm và biến thể chưa khớp tổng biến động tồn kho (idempotent).';

    public function handle(): int
    {
        $hasVariantsTable = Schema::hasTable('product_variants');
        $productIds = Product::without(['media'])
            ->orderBy('id')
            ->pluck('id');

        $checked = 0;
        $created = 0;

        foreach ($productIds as $productId) {
            $checked++;

            $createdForProduct = DB::transaction(function () use ($productId, $hasVariantsTable): int {
                /** @var Product|null $locked */
                $locked = Product::without(['media'])
                    ->whereKey($productId)
                    ->lockForUpdate()
                    ->first();

                if ($locked === null) {
                    return 0;
                }

                if ($hasVariantsTable) {
                    $variants = ProductVariant::query()
                        ->where('product_id', $locked->id)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();

                    if ($variants->isNotEmpty()) {
                        $insertedCount = 0;
                        $variantSum = 0;

                        foreach ($variants as $variant) {
                            $vQty = (int) $variant->quantity;
                            $variantSum += $vQty;

                            $vQuery = StockMovement::query()
                                ->where('product_id', $locked->id)
                                ->where('variant_id', $variant->id);

                            $vCount = (int) (clone $vQuery)->count();
                            $vSum = (int) (clone $vQuery)->sum('quantity');
                            $vDiff = $vQty - $vSum;

                            if ($vDiff !== 0 || $vCount === 0) {
                                $vCostVnd = max(0, (int) round(((float) $variant->cost) > 0 ? $variant->cost : $locked->product_cost));
                                StockMovement::create([
                                    'product_id' => $locked->id,
                                    'variant_id' => $variant->id,
                                    'warehouse_id' => null,
                                    'type' => StockMovement::TYPE_OPENING,
                                    'quantity' => $vDiff,
                                    'quantity_before' => $vCount === 0 ? 0 : $vSum,
                                    'quantity_after' => $vQty,
                                    'unit_cost' => $vCostVnd * 100,
                                    'reference_type' => $locked->getMorphClass(),
                                    'reference_id' => $locked->id,
                                    'note' => 'Tồn kho đầu kỳ biến thể ' . $variant->variant_label . ' (backfill)',
                                    'user_id' => null,
                                    'created_at' => $vCount === 0 ? ($variant->created_at ?? now()) : now(),
                                ]);
                                $insertedCount++;
                            }
                        }

                        if ((int) $locked->product_quantity !== $variantSum) {
                            $locked->update(['product_quantity' => $variantSum]);
                        }

                        return $insertedCount;
                    }
                }

                $movementsQuery = StockMovement::query()->where('product_id', $locked->id);
                $movementsCount = (int) (clone $movementsQuery)->count();
                $movementsSum = (int) (clone $movementsQuery)->sum('quantity');
                $currentQty = (int) $locked->product_quantity;
                $diff = $currentQty - $movementsSum;

                if ($diff === 0 && $movementsCount > 0) {
                    return 0;
                }

                $costVnd = max(0, (int) round($locked->product_cost));

                StockMovement::create([
                    'product_id' => $locked->id,
                    'variant_id' => null,
                    'warehouse_id' => null,
                    'type' => StockMovement::TYPE_OPENING,
                    'quantity' => $diff,
                    'quantity_before' => $movementsCount === 0 ? 0 : $movementsSum,
                    'quantity_after' => $currentQty,
                    'unit_cost' => $costVnd * 100,
                    'reference_type' => $locked->getMorphClass(),
                    'reference_id' => $locked->id,
                    'note' => $movementsCount === 0
                        ? 'Tồn kho đầu kỳ (backfill)'
                        : 'Bổ sung tồn đầu kỳ để khớp tồn hiện tại',
                    'user_id' => null,
                    'created_at' => $movementsCount === 0 ? ($locked->created_at ?? now()) : now(),
                ]);

                return 1;
            });

            $created += $createdForProduct;
        }

        $this->info(sprintf(
            'Đã đối soát %d sản phẩm, tạo mới %d bản ghi tồn đầu kỳ.',
            $checked,
            $created
        ));

        return self::SUCCESS;
    }
}

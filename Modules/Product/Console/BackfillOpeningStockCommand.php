<?php

namespace Modules\Product\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\StockMovement;

class BackfillOpeningStockCommand extends Command
{
    protected $signature = 'stock:backfill-opening';

    protected $description = 'Tạo bản ghi thẻ kho tồn đầu kỳ (opening) cho các sản phẩm chưa khớp tổng biến động tồn kho (idempotent).';

    public function handle(): int
    {
        $productIds = Product::without(['media'])
            ->orderBy('id')
            ->pluck('id');

        $checked = 0;
        $created = 0;

        foreach ($productIds as $productId) {
            $checked++;

            $didCreate = DB::transaction(function () use ($productId): bool {
                /** @var Product|null $locked */
                $locked = Product::without(['media'])
                    ->whereKey($productId)
                    ->lockForUpdate()
                    ->first();

                if ($locked === null) {
                    return false;
                }

                $movementsQuery = StockMovement::query()->where('product_id', $locked->id);
                $movementsCount = (int) (clone $movementsQuery)->count();
                $movementsSum = (int) (clone $movementsQuery)->sum('quantity');
                $currentQty = (int) $locked->product_quantity;
                $diff = $currentQty - $movementsSum;

                if ($diff === 0 && $movementsCount > 0) {
                    return false;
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

                return true;
            });

            if ($didCreate) {
                $created++;
            }
        }

        $this->info(sprintf(
            'Đã đối soát %d sản phẩm, tạo mới %d bản ghi tồn đầu kỳ.',
            $checked,
            $created
        ));

        return self::SUCCESS;
    }
}

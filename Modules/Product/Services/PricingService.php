<?php

namespace Modules\Product\Services;

use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\PriceList;
use Modules\Product\Entities\PriceListItem;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\Product\Entities\ProductVariant;

class PricingService
{
    /**
     * Load all currently active & time-effective price lists with items and customer group.
     *
     * @return Collection<int, PriceList>
     */
    public function getEffectivePriceLists(?DateTimeInterface $at = null): Collection
    {
        if (!Schema::hasTable('price_lists') || !Schema::hasTable('price_list_items')) {
            return collect();
        }

        return PriceList::query()
            ->effectiveAt($at)
            ->with([
                'customerGroup:id,name,code',
                'items',
            ])
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Serialize active effective price lists for POS frontend reactive evaluation.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPosPriceListsPayload(?DateTimeInterface $at = null): array
    {
        return $this->getEffectivePriceLists($at)
            ->map(static function (PriceList $list): array {
                return [
                    'id' => (int) $list->id,
                    'name' => (string) $list->name,
                    'customer_group_id' => $list->customer_group_id ? (int) $list->customer_group_id : null,
                    'customer_group_name' => $list->customerGroup?->name,
                    'priority' => (int) $list->priority,
                    'starts_at' => $list->starts_at?->toIso8601String(),
                    'ends_at' => $list->ends_at?->toIso8601String(),
                    'items' => $list->items->map(static fn (PriceListItem $item): array => [
                        'id' => (int) $item->id,
                        'product_id' => (int) $item->product_id,
                        'product_unit_id' => $item->product_unit_id ? (int) $item->product_unit_id : null,
                        'variant_id' => $item->variant_id ? (int) $item->variant_id : null,
                        'min_quantity' => max(1, (int) $item->min_quantity),
                        'price' => (int) round($item->price),
                    ])->values()->all(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Resolve authoritative unit price (in whole VND) for a single sale line.
     * Walk-in customer (id = 1 or null) never receives wholesale price lists.
     *
     * @param Collection<int, PriceList>|null $preloadedLists
     * @return array{
     *     base_price: int,
     *     retail_price: int,
     *     unit_price: int,
     *     is_wholesale: bool,
     *     price_list_id: ?int,
     *     price_list_name: ?string,
     *     min_quantity: ?int
     * }
     */
    public function resolveLinePrice(
        Product $product,
        int $quantity,
        ?Customer $customer = null,
        ?ProductUnit $unit = null,
        ?ProductVariant $variant = null,
        ?Collection $preloadedLists = null,
        ?DateTimeInterface $at = null
    ): array {
        $quantity = max(1, $quantity);
        $unitRatio = $unit !== null ? max(1, (int) $unit->ratio) : 1;

        if ($variant !== null) {
            $basePriceVnd = ((int) round($variant->price)) * $unitRatio;
            $retailPriceVnd = $variant->getEffectivePrice($product, $unit);
        } else {
            $basePriceVnd = $unit !== null
                ? (int) round($unit->price)
                : (int) round($product->product_price);
            $retailPriceVnd = $product->getEffectivePriceForUnit($unit);
        }

        $defaultResult = [
            'base_price' => $basePriceVnd,
            'retail_price' => $retailPriceVnd,
            'unit_price' => $retailPriceVnd,
            'is_wholesale' => false,
            'price_list_id' => null,
            'price_list_name' => null,
            'min_quantity' => null,
        ];

        // Walk-in customer (id = 1) or missing customer does not receive wholesale pricing
        if ($customer === null || (int) $customer->id === 1) {
            return $defaultResult;
        }

        $customerGroupId = $customer->customer_group_id ? (int) $customer->customer_group_id : null;
        $lists = $preloadedLists ?? $this->getEffectivePriceLists($at);
        if ($lists->isEmpty()) {
            return $defaultResult;
        }

        $bestMatch = null;
        $bestRank = null;

        foreach ($lists as $list) {
            /** @var PriceList $list */
            if (!$list->isCurrentlyEffective($at)) {
                continue;
            }

            $listGroupId = $list->customer_group_id ? (int) $list->customer_group_id : null;
            if ($listGroupId !== null) {
                if ($customerGroupId === null || $customerGroupId !== $listGroupId) {
                    continue;
                }
            } elseif ($customerGroupId === null) {
                // Price list requires customer to belong to a wholesale/customer group
                continue;
            }

            foreach ($list->items as $item) {
                /** @var PriceListItem $item */
                if ((int) $item->product_id !== (int) $product->id) {
                    continue;
                }

                $itemVariantId = $item->variant_id ? (int) $item->variant_id : null;
                if ($variant !== null) {
                    if ($itemVariantId !== null && $itemVariantId !== (int) $variant->id) {
                        continue;
                    }
                } elseif ($itemVariantId !== null) {
                    continue;
                }

                $itemUnitId = $item->product_unit_id ? (int) $item->product_unit_id : null;
                if ($itemUnitId !== null) {
                    if ($unit === null || (int) $unit->id !== $itemUnitId) {
                        continue;
                    }
                    $effectiveQtyToCompare = $quantity;
                    $candidatePriceVnd = max(0, (int) round($item->price));
                } else {
                    $effectiveQtyToCompare = $quantity * $unitRatio;
                    $candidatePriceVnd = max(0, ((int) round($item->price)) * $unitRatio);
                }

                $minQty = max(1, (int) $item->min_quantity);
                if ($effectiveQtyToCompare < $minQty) {
                    continue;
                }

                $rank = [
                    $listGroupId !== null ? 1 : 0,
                    (int) $list->priority,
                    $itemVariantId !== null ? 1 : 0,
                    $itemUnitId !== null ? 1 : 0,
                    $minQty,
                    -$candidatePriceVnd,
                ];

                if ($bestRank === null || $this->compareRank($rank, $bestRank) > 0) {
                    $bestRank = $rank;
                    $bestMatch = [
                        'list' => $list,
                        'item' => $item,
                        'price' => $candidatePriceVnd,
                        'min_quantity' => $minQty,
                    ];
                }
            }
        }

        if ($bestMatch === null) {
            return $defaultResult;
        }

        return [
            'base_price' => $basePriceVnd,
            'retail_price' => $retailPriceVnd,
            'unit_price' => $bestMatch['price'],
            'is_wholesale' => true,
            'price_list_id' => (int) $bestMatch['list']->id,
            'price_list_name' => (string) $bestMatch['list']->name,
            'min_quantity' => (int) $bestMatch['min_quantity'],
        ];
    }

    /**
     * Batch-quote a list of POS cart lines for a given customer.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    public function quoteCart(array $items, ?int $customerId = null, ?DateTimeInterface $at = null): array
    {
        if (empty($items)) {
            return [];
        }

        $customer = ($customerId !== null && $customerId > 0)
            ? Customer::query()->find($customerId)
            : null;

        $productIds = collect($items)
            ->pluck('product_id')
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $products = Product::without(['media'])
            ->with(['units', 'variants'])
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        $lists = $this->getEffectivePriceLists($at);
        $results = [];

        foreach (array_values($items) as $index => $line) {
            $pid = (int) ($line['product_id'] ?? 0);
            $qty = max(1, (int) ($line['quantity'] ?? 1));
            /** @var Product|null $product */
            $product = $products->get($pid);
            if ($product === null) {
                continue;
            }

            $unit = !empty($line['product_unit_id'])
                ? $product->units->firstWhere('id', (int) $line['product_unit_id'])
                : $product->units->firstWhere('ratio', 1);

            $variant = !empty($line['variant_id'])
                ? $product->variants->firstWhere('id', (int) $line['variant_id'])
                : null;

            $resolved = $this->resolveLinePrice(
                product: $product,
                quantity: $qty,
                customer: $customer,
                unit: $unit,
                variant: $variant,
                preloadedLists: $lists,
                at: $at
            );

            $results[] = array_merge([
                'index' => $index,
                'product_id' => $product->id,
                'product_unit_id' => $unit?->id,
                'variant_id' => $variant?->id,
                'quantity' => $qty,
            ], $resolved);
        }

        return $results;
    }

    /**
     * @param array<int, int> $a
     * @param array<int, int> $b
     */
    private function compareRank(array $a, array $b): int
    {
        $count = min(count($a), count($b));
        for ($i = 0; $i < $count; $i++) {
            if ($a[$i] !== $b[$i]) {
                return $a[$i] <=> $b[$i];
            }
        }

        return 0;
    }
}

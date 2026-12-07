<?php

namespace Modules\Sale\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Promotion;

class PromotionService
{
    public function __construct(
        private readonly PromotionEngine $engine
    ) {
    }

    /**
     * Load active promotions serialized for POS frontend reactive evaluation.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPosPromotionsPayload(?DateTimeInterface $at = null): array
    {
        if (!Schema::hasTable('promotions')) {
            return [];
        }

        $now = $at ? CarbonImmutable::instance($at) : CarbonImmutable::now();

        $promotions = Promotion::query()
            ->where('is_active', true)
            ->where(function ($q) use ($now) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            })
            ->orderByDesc('priority')
            ->orderBy('id')
            ->get();

        if ($promotions->isEmpty()) {
            return [];
        }

        $giftProductIds = $promotions
            ->filter(static fn (Promotion $p): bool => $p->type === Promotion::TYPE_BUY_X_GET_Y)
            ->map(static fn (Promotion $p): int => (int) ($p->rules['gift_product_id'] ?? $p->rules['get_product_id'] ?? 0))
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        $giftProducts = !empty($giftProductIds)
            ? Product::without(['media'])
                ->whereIn('id', $giftProductIds)
                ->get(['id', 'product_name', 'product_code', 'product_unit', 'product_price', 'product_is_discount', 'product_discount_percentage', 'product_discount_amount'])
                ->keyBy('id')
            : collect();

        return $promotions
            ->map(fn (Promotion $promo): array => $this->serializePromotionDefinition($promo, $giftProducts))
            ->values()
            ->all();
    }

    /**
     * Convert a collection of Promotion Eloquent models into pure definitions + gift market price map.
     *
     * @param Collection<int, Promotion> $promotions
     * @return array{definitions: array<int, array<string, mixed>>, gift_prices: array<int, int>}
     */
    public function buildDefinitionsFromModels(Collection $promotions): array
    {
        if ($promotions->isEmpty()) {
            return ['definitions' => [], 'gift_prices' => []];
        }

        $giftProductIds = $promotions
            ->filter(static fn (Promotion $p): bool => $p->type === Promotion::TYPE_BUY_X_GET_Y)
            ->map(static fn (Promotion $p): int => (int) ($p->rules['gift_product_id'] ?? $p->rules['get_product_id'] ?? 0))
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        $giftProducts = !empty($giftProductIds)
            ? Product::without(['media'])
                ->whereIn('id', $giftProductIds)
                ->get()
                ->keyBy('id')
            : collect();

        $giftPrices = [];
        foreach ($giftProducts as $pid => $prod) {
            /** @var Product $prod */
            $giftPrices[(int) $pid] = (int) round($prod->getEffectivePriceForUnit(null));
        }

        $definitions = $promotions
            ->map(fn (Promotion $promo): array => $this->serializePromotionDefinition($promo, $giftProducts))
            ->values()
            ->all();

        return [
            'definitions' => $definitions,
            'gift_prices' => $giftPrices,
        ];
    }

    /**
     * @param Collection<int, Product> $giftProducts
     * @return array<string, mixed>
     */
    public function serializePromotionDefinition(Promotion $promo, Collection $giftProducts): array
    {
        $rules = is_array($promo->rules) ? $promo->rules : [];

        if ($promo->type === Promotion::TYPE_BUY_X_GET_Y) {
            $giftPid = (int) ($rules['gift_product_id'] ?? $rules['get_product_id'] ?? 0);
            /** @var Product|null $giftProd */
            $giftProd = $giftPid > 0 ? $giftProducts->get($giftPid) : null;
            if ($giftProd !== null) {
                $rules['gift_product_name'] = $giftProd->product_name;
                $rules['gift_product_unit'] = $giftProd->product_unit ?: 'Cái';
                if (!isset($rules['gift_unit_price']) || $rules['gift_unit_price'] === null) {
                    $rules['gift_unit_price'] = (int) round($giftProd->getEffectivePriceForUnit(null));
                }
            }
        }

        return [
            'id' => (int) $promo->id,
            'code' => $promo->code,
            'name' => (string) $promo->name,
            'type' => (string) $promo->type,
            'rules' => $rules,
            'starts_at' => $promo->starts_at?->toIso8601String(),
            'ends_at' => $promo->ends_at?->toIso8601String(),
            'time_from' => $promo->time_from,
            'time_to' => $promo->time_to,
            'days_of_week' => $promo->days_of_week ?? [],
            'customer_group_ids' => $promo->customer_group_ids ?? [],
            'usage_limit' => $promo->usage_limit,
            'used_count' => (int) ($promo->used_count ?? 0),
            'is_stackable' => (bool) $promo->is_stackable,
            'auto_apply' => (bool) $promo->auto_apply,
            'priority' => (int) $promo->priority,
            'is_active' => (bool) $promo->is_active,
        ];
    }
}

<?php

namespace Tests\Unit;

use Carbon\CarbonImmutable;
use Modules\Sale\Services\PromotionEngine;
use PHPUnit\Framework\TestCase;

class PromotionEngineTest extends TestCase
{
    private PromotionEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new PromotionEngine();
    }

    public function test_tiered_order_discount_picks_highest_qualifying_tier_and_respects_max_cap(): void
    {
        $promos = [
            [
                'id' => 1,
                'name' => 'Giảm bậc thang theo đơn',
                'type' => PromotionEngine::TYPE_ORDER_DISCOUNT,
                'rules' => [
                    'tiers' => [
                        ['min_order_amount' => 300000, 'discount_type' => 'percent', 'discount_value' => 5, 'max_discount_amount' => 30000],
                        ['min_order_amount' => 1000000, 'discount_type' => 'percent', 'discount_value' => 15, 'max_discount_amount' => 180000],
                    ],
                ],
                'is_stackable' => false,
                'auto_apply' => true,
                'is_active' => true,
            ],
        ];

        $at = CarbonImmutable::parse('2026-12-07 10:00:00');
        $customer = ['customer_id' => 1, 'is_walk_in' => true];

        // 1. Cart 200,000 < 300,000 -> ineligible
        $below = $this->engine->evaluate(
            [['product_id' => 10, 'category_id' => 1, 'quantity' => 2, 'unit_price' => 100000]],
            $customer,
            $at,
            $promos
        );
        $this->assertCount(0, $below['eligible_promotions']);
        $this->assertSame(0, $below['total_discount_amount']);

        // 2. Cart 500,000 -> matches tier 1 (5% = 25,000 <= 30,000 cap)
        $tier1 = $this->engine->evaluate(
            [['product_id' => 10, 'category_id' => 1, 'quantity' => 5, 'unit_price' => 100000]],
            $customer,
            $at,
            $promos
        );
        $this->assertSame(25000, $tier1['total_discount_amount']);

        // 3. Cart 1,500,000 -> matches tier 2 (15% = 225,000 -> capped at 180,000)
        $tier2 = $this->engine->evaluate(
            [['product_id' => 10, 'category_id' => 1, 'quantity' => 15, 'unit_price' => 100000]],
            $customer,
            $at,
            $promos
        );
        $this->assertSame(180000, $tier2['total_discount_amount']);
    }

    public function test_product_discount_matches_by_product_and_category_and_buy_x_get_y_calculates_gift_cycles(): void
    {
        $promos = [
            [
                'id' => 10,
                'name' => 'Giảm 20% Danh mục Trà (Cat #5)',
                'type' => PromotionEngine::TYPE_PRODUCT_DISCOUNT,
                'rules' => [
                    'category_ids' => [5],
                    'min_quantity' => 2,
                    'discount_type' => 'percent',
                    'discount_value' => 20,
                ],
                'is_stackable' => true,
                'priority' => 20,
                'auto_apply' => true,
                'is_active' => true,
            ],
            [
                'id' => 20,
                'name' => 'Mua 2 Cà phê tặng 1 Bánh quy',
                'type' => PromotionEngine::TYPE_BUY_X_GET_Y,
                'rules' => [
                    'buy_product_ids' => [101],
                    'buy_quantity' => 2,
                    'gift_product_id' => 202,
                    'gift_quantity' => 1,
                    'max_cycles' => 2,
                ],
                'is_stackable' => true,
                'priority' => 10,
                'auto_apply' => true,
                'is_active' => true,
            ],
        ];

        $cart = [
            ['product_id' => 99, 'category_id' => 5, 'quantity' => 3, 'unit_price' => 40000],  // 120,000 -> 20% = 24,000
            ['product_id' => 101, 'category_id' => 2, 'quantity' => 5, 'unit_price' => 50000], // 5 units / 2 = 2 cycles (capped at 2) -> 2 gifts
        ];

        $res = $this->engine->evaluate(
            cartLines: $cart,
            customerContext: ['customer_id' => 1],
            evaluatedAt: CarbonImmutable::parse('2026-12-07 15:00:00'),
            promotionDefinitions: $promos,
            selectedPromotionIds: null,
            giftMarketPrices: [202 => 25000]
        );

        $this->assertCount(2, $res['applied_promotions']);
        $this->assertSame(24000, $res['total_discount_amount']);
        $this->assertCount(1, $res['gift_items']);
        $this->assertSame(202, $res['gift_items'][0]['product_id']);
        $this->assertSame(2, $res['gift_items'][0]['quantity']);
        $this->assertSame(50000, $res['total_gift_value']);
        $this->assertSame(74000, $res['total_benefit_value']);
    }

    public function test_time_window_day_of_week_customer_group_and_usage_limit_filters(): void
    {
        $promo = [
            'id' => 7,
            'name' => 'Giờ vàng Thứ Hai cho VIP',
            'type' => PromotionEngine::TYPE_ORDER_DISCOUNT,
            'rules' => [
                'min_order_amount' => 100000,
                'discount_type' => 'amount',
                'discount_value' => 30000,
            ],
            'time_from' => '08:00',
            'time_to' => '11:00',
            'days_of_week' => [1], // Monday = 1 (2026-12-07 is a Monday!)
            'customer_group_ids' => [3],
            'usage_limit' => 5,
            'used_count' => 4,
            'is_stackable' => false,
            'auto_apply' => true,
            'is_active' => true,
        ];

        $cart = [['product_id' => 1, 'category_id' => 1, 'quantity' => 2, 'unit_price' => 100000]];
        $vipCustomer = ['customer_id' => 12, 'customer_group_id' => 3, 'is_walk_in' => false];

        // 1. Monday 09:30 + VIP group 3 + used 4/5 -> ELIGIBLE!
        $ok = $this->engine->evaluate($cart, $vipCustomer, CarbonImmutable::parse('2026-12-07 09:30:00'), [$promo]);
        $this->assertSame(30000, $ok['total_discount_amount']);

        // 2. Outside time window (14:00) -> INELIGIBLE
        $badTime = $this->engine->evaluate($cart, $vipCustomer, CarbonImmutable::parse('2026-12-07 14:00:00'), [$promo]);
        $this->assertSame(0, $badTime['total_discount_amount']);

        // 3. Wrong day of week (Tuesday 2026-12-08 09:30) -> INELIGIBLE
        $badDay = $this->engine->evaluate($cart, $vipCustomer, CarbonImmutable::parse('2026-12-08 09:30:00'), [$promo]);
        $this->assertSame(0, $badDay['total_discount_amount']);

        // 4. Walk-in or wrong customer group -> INELIGIBLE
        $badGroup = $this->engine->evaluate(
            $cart,
            ['customer_id' => 1, 'is_walk_in' => true],
            CarbonImmutable::parse('2026-12-07 09:30:00'),
            [$promo]
        );
        $this->assertSame(0, $badGroup['total_discount_amount']);

        // 5. Exhausted usage_limit (used_count = 5 >= 5) -> INELIGIBLE
        $exhaustedPromo = array_merge($promo, ['used_count' => 5]);
        $exhausted = $this->engine->evaluate($cart, $vipCustomer, CarbonImmutable::parse('2026-12-07 09:30:00'), [$exhaustedPromo]);
        $this->assertSame(0, $exhausted['total_discount_amount']);
    }

    public function test_non_stackable_vs_stackable_chooses_plan_with_highest_customer_benefit_and_never_goes_negative(): void
    {
        $cart = [['product_id' => 1, 'category_id' => 1, 'quantity' => 2, 'unit_price' => 100000]]; // Subtotal 200,000
        $customer = ['customer_id' => 1];
        $at = CarbonImmutable::parse('2026-12-07 10:00:00');

        // Case A: Non-stackable Buy-X-Get-Y gift worth 45,000 beats Stackable S1 (20k) + S2 (18k) = 38,000 and Non-stackable D1 (30k)
        $promosCaseA = [
            [
                'id' => 1,
                'name' => 'Giảm 30k không cộng dồn',
                'type' => PromotionEngine::TYPE_ORDER_DISCOUNT,
                'rules' => ['min_order_amount' => 100000, 'discount_type' => 'amount', 'discount_value' => 30000],
                'is_stackable' => false,
            ],
            [
                'id' => 2,
                'name' => 'Tặng quà trị giá 45k không cộng dồn',
                'type' => PromotionEngine::TYPE_BUY_X_GET_Y,
                'rules' => ['buy_product_ids' => [1], 'buy_quantity' => 2, 'gift_product_id' => 9, 'gift_quantity' => 1],
                'is_stackable' => false,
            ],
            [
                'id' => 3,
                'name' => 'Cộng dồn SP giảm 20k',
                'type' => PromotionEngine::TYPE_PRODUCT_DISCOUNT,
                'rules' => ['product_ids' => [1], 'discount_type' => 'amount', 'discount_value' => 10000, 'apply_per_unit' => true],
                'is_stackable' => true,
                'priority' => 20,
            ],
            [
                'id' => 4,
                'name' => 'Cộng dồn đơn giảm 10% trên phần còn lại (= 18k)',
                'type' => PromotionEngine::TYPE_ORDER_DISCOUNT,
                'rules' => ['min_order_amount' => 100000, 'discount_type' => 'percent', 'discount_value' => 10],
                'is_stackable' => true,
                'priority' => 10,
            ],
        ];

        $resA = $this->engine->evaluate($cart, $customer, $at, $promosCaseA, null, [9 => 45000]);
        $this->assertCount(1, $resA['applied_promotions']);
        $this->assertSame(2, $resA['applied_promotions'][0]['id']);
        $this->assertSame(0, $resA['total_discount_amount']);
        $this->assertSame(45000, $resA['total_gift_value']);
        $this->assertSame(45000, $resA['total_benefit_value']);

        // Case B: Stackable combination exceeds Non-stackable (S1 150k + S2 120k capped at 200k subtotal -> 200k > 45k, never negative!)
        $promosCaseB = [
            $promosCaseA[1], // 45k gift non-stackable
            [
                'id' => 5,
                'name' => 'Stackable 150k',
                'type' => PromotionEngine::TYPE_ORDER_DISCOUNT,
                'rules' => ['min_order_amount' => 100000, 'discount_type' => 'amount', 'discount_value' => 150000],
                'is_stackable' => true,
                'priority' => 30,
            ],
            [
                'id' => 6,
                'name' => 'Stackable 120k (capped at remaining 50k)',
                'type' => PromotionEngine::TYPE_ORDER_DISCOUNT,
                'rules' => ['min_order_amount' => 100000, 'discount_type' => 'amount', 'discount_value' => 120000],
                'is_stackable' => true,
                'priority' => 10,
            ],
        ];

        $resB = $this->engine->evaluate($cart, $customer, $at, $promosCaseB, null, [9 => 45000]);
        $this->assertCount(2, $resB['applied_promotions']);
        $this->assertSame(200000, $resB['total_discount_amount']);
        $this->assertSame(50000, $resB['applied_promotions'][1]['discount_amount']);
    }
}

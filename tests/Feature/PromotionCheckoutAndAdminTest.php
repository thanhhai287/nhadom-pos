<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\People\Entities\Customer;
use Modules\People\Entities\CustomerGroup;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\StockMovement;
use Modules\Sale\Entities\Promotion;
use Modules\Sale\Entities\Sale;
use Modules\Setting\Entities\Setting;
use Tests\TestCase;

class PromotionCheckoutAndAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        \Carbon\CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_promotions_admin_ui_and_crud_enforce_permissions_and_bigint_schema(): void
    {
        $cashier = $this->createCashierUser();
        $admin = $this->createAdminUser();

        $this->actingAs($cashier)->get(route('promotions.index'))->assertStatus(403);
        $this->actingAs($cashier)->postJson(route('promotions.store'), [
            'name' => 'KM Trái phép',
            'type' => Promotion::TYPE_ORDER_DISCOUNT,
            'rules' => ['min_order_amount' => 100000, 'discount_type' => 'amount', 'discount_value' => 10000],
        ])->assertStatus(403);

        $this->actingAs($admin)->get(route('promotions.index'))->assertOk()->assertSee('Chương trình khuyến mãi');
        $this->actingAs($admin)->get(route('promotions.create'))->assertOk()->assertSee('Tạo chương trình khuyến mãi');

        $storeRes = $this->actingAs($admin)->post(route('promotions.store'), [
            'name' => 'Khuyến mãi cuối năm',
            'code' => 'cuoi_nam_2026',
            'type' => Promotion::TYPE_ORDER_DISCOUNT,
            'tiers' => [
                ['min_order_amount' => 200000, 'discount_type' => 'percent', 'discount_value' => 10, 'max_discount_amount' => 50000],
            ],
            'time_from' => '08:00',
            'time_to' => '22:00',
            'days_of_week' => [1, 2, 3, 4, 5],
            'usage_limit' => 50,
            'is_stackable' => '1',
            'auto_apply' => '1',
            'priority' => 15,
            'is_active' => '1',
        ]);
        $storeRes->assertRedirect(route('promotions.index'));

        $promo = Promotion::where('code', 'CUOI_NAM_2026')->firstOrFail();
        $this->assertTrue($promo->is_stackable);
        $this->assertSame(50, $promo->usage_limit);

        $database = DB::connection()->getDatabaseName();
        $dataType = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', $database)
            ->where('TABLE_NAME', 'sale_promotions')
            ->where('COLUMN_NAME', 'discount_amount')
            ->value('DATA_TYPE');
        $this->assertSame('bigint', $dataType);
    }

    public function test_buy_x_get_y_adds_zero_price_gift_line_and_deducts_stock_via_stock_service(): void
    {
        $cashier = $this->createCashierUser();

        $coffee = Product::factory()->create([
            'product_name' => 'Cà phê Phin Đặc Biệt',
            'product_price' => 60000,
            'product_cost' => 30000,
            'product_quantity' => 20,
        ]);

        $mug = Product::factory()->create([
            'product_name' => 'Ly sứ Nhà Đòm (Quà tặng)',
            'product_price' => 35000,
            'product_cost' => 12000,
            'product_quantity' => 5,
        ]);

        $promo = Promotion::create([
            'name' => 'Mua 2 Cà phê tặng 1 Ly sứ',
            'code' => 'MUA2_TANG1_LY',
            'type' => Promotion::TYPE_BUY_X_GET_Y,
            'rules' => [
                'buy_product_ids' => [$coffee->id],
                'buy_quantity' => 2,
                'gift_product_id' => $mug->id,
                'gift_quantity' => 1,
            ],
            'is_stackable' => false,
            'auto_apply' => true,
            'is_active' => true,
        ]);

        // Buy 4 coffees -> 2 cycles -> 2 free mugs (0 VND)
        $res = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $coffee->id, 'quantity' => 4]], // 240,000 VND
            'payments' => [['method' => 'cash', 'amount' => 240000]],
            'client_uuid' => (string) Str::uuid(),
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('total', 240000)
            ->assertJsonPath('promotions.0.id', $promo->id);

        $sale = Sale::with('saleDetails')->findOrFail($res->json('sale_id'));
        $this->assertCount(2, $sale->saleDetails);

        $giftDetail = $sale->saleDetails->firstWhere('is_gift', true);
        $this->assertNotNull($giftDetail);
        $this->assertSame($mug->id, (int) $giftDetail->product_id);
        $this->assertSame(2, (int) $giftDetail->quantity);
        $this->assertSame(0, (int) round($giftDetail->unit_price));
        $this->assertSame(0, (int) round($giftDetail->sub_total));
        $this->assertSame($promo->id, (int) $giftDetail->promotion_id);

        // CRITICAL INVARIANT: Gift item MUST deduct stock via StockService!
        $this->assertSame(16, (int) $coffee->fresh()->product_quantity);
        $this->assertSame(3, (int) $mug->fresh()->product_quantity);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $mug->id,
            'type' => StockMovement::TYPE_SALE,
            'quantity' => -2,
            'reference_id' => $sale->id,
        ]);
        $this->assertSame(1, (int) $promo->fresh()->used_count);

        // When allow_negative_stock = false and remaining gift stock (3) < needed gifts (4 for 8 coffees) -> 422!
        Setting::query()->update(['allow_negative_stock' => false]);
        cache()->forget('settings');

        $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $coffee->id, 'quantity' => 8]],
            'payments' => [['method' => 'cash', 'amount' => 480000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422)->assertJsonValidationErrors(['items']);

        $this->assertSame(3, (int) $mug->fresh()->product_quantity);
    }

    public function test_checkout_enforces_usage_limit_with_row_lock_time_window_customer_group_and_optimal_selection(): void
    {
        $cashier = $this->createCashierUser();

        // Freeze time to Wednesday 2026-12-09 09:15:00 (dayOfWeek = 3)
        Carbon::setTestNow('2026-12-09 09:15:00');
        \Carbon\CarbonImmutable::setTestNow('2026-12-09 09:15:00');

        $vipGroup = CustomerGroup::create([
            'name' => 'VIP Khuyến Mãi',
            'code' => 'VIP_KM',
            'default_discount_percent' => 0,
            'min_spend' => 0,
        ]);
        $vipCustomer = Customer::create([
            'customer_name' => 'Trần Thanh Hà',
            'customer_phone' => '0977111222',
            'phone_normalized' => '0977111222',
            'customer_group_id' => $vipGroup->id,
        ]);

        $cat = Category::factory()->create(['category_name' => 'Bánh ngọt']);
        $cake = Product::factory()->create([
            'category_id' => $cat->id,
            'product_price' => 100000,
            'product_quantity' => 50,
        ]);

        // Promo 1: Non-stackable VIP morning promo -40,000 VND, usage_limit = 1
        $vipMorningPromo = Promotion::create([
            'name' => 'Sáng Thứ 4 VIP giảm 40k',
            'type' => Promotion::TYPE_ORDER_DISCOUNT,
            'rules' => ['min_order_amount' => 150000, 'discount_type' => 'amount', 'discount_value' => 40000],
            'time_from' => '08:00',
            'time_to' => '11:00',
            'days_of_week' => [3],
            'customer_group_ids' => [$vipGroup->id],
            'usage_limit' => 1,
            'is_stackable' => false,
            'auto_apply' => true,
            'is_active' => true,
        ]);

        // Promo 2: Stackable category promo -10% (= 20,000 VND on 200k)
        $catPromo = Promotion::create([
            'name' => 'Giảm 10% Bánh ngọt',
            'type' => Promotion::TYPE_PRODUCT_DISCOUNT,
            'rules' => ['category_ids' => [$cat->id], 'discount_type' => 'percent', 'discount_value' => 10],
            'is_stackable' => true,
            'auto_apply' => true,
            'is_active' => true,
        ]);

        // 1. Walk-in customer (not in VIP group) only qualifies for Promo 2 (-20,000 -> total 180,000)
        $walkInRes = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => 1,
            'items' => [['product_id' => $cake->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 180000]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $walkInRes->assertStatus(201)
            ->assertJsonPath('total', 180000)
            ->assertJsonPath('promotions.0.id', $catPromo->id);

        // 2. VIP customer qualifies for BOTH Promo 1 (40k non-stackable) and Promo 2 (20k stackable).
        // Optimal engine picks Promo 1 (40k > 20k) -> total 160,000, and records FOR UPDATE lock on promotions!
        $queries = [];
        DB::listen(static function ($q) use (&$queries): void {
            $queries[] = strtolower($q->sql);
        });

        $vipRes1 = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => $vipCustomer->id,
            'items' => [['product_id' => $cake->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 160000]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $vipRes1->assertStatus(201)
            ->assertJsonPath('total', 160000)
            ->assertJsonPath('promotions.0.id', $vipMorningPromo->id);

        $this->assertSame(1, (int) $vipMorningPromo->fresh()->used_count);
        $hasPromoForUpdate = collect($queries)->contains(
            static fn (string $sql): bool => str_contains($sql, 'promotions') && str_contains($sql, 'for update')
        );
        $this->assertTrue($hasPromoForUpdate, 'Expected SELECT ... FOR UPDATE on promotions during checkout.');

        // 3. Promo 1 has now reached usage_limit = 1!
        // Explicitly requesting promotion_ids: [$vipMorningPromo->id] MUST fail with 422 and NOT increment used_count!
        $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => $vipCustomer->id,
            'items' => [['product_id' => $cake->id, 'quantity' => 2]],
            'promotion_ids' => [$vipMorningPromo->id],
            'payments' => [['method' => 'cash', 'amount' => 160000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422)->assertJsonValidationErrors(['promotions']);

        $this->assertSame(1, (int) $vipMorningPromo->fresh()->used_count);

        // 4. Auto-apply checkout for VIP customer now automatically falls back to Promo 2 (-20,000 -> total 180,000)!
        $vipRes2 = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => $vipCustomer->id,
            'items' => [['product_id' => $cake->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 180000]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $vipRes2->assertStatus(201)
            ->assertJsonPath('total', 180000)
            ->assertJsonPath('promotions.0.id', $catPromo->id);
    }
}

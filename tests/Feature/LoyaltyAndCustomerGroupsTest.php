<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Cashbook\Services\CashbookService;
use Modules\People\Entities\Customer;
use Modules\People\Entities\CustomerGroup;
use Modules\People\Entities\LoyaltyTransaction;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Modules\SalesReturn\Services\SaleReturnService;
use Modules\Setting\Entities\Setting;
use Tests\TestCase;

class LoyaltyAndCustomerGroupsTest extends TestCase
{
    use RefreshDatabase;

    public function test_earning_points_integer_truncation_discount_exclusion_and_settings_toggle(): void
    {
        $cashier = $this->createCashierUser();
        $admin = $this->createAdminUser();

        $customer = Customer::create([
            'customer_name' => 'Nguyễn Thu Trang',
            'customer_phone' => '0901234567',
            'phone_normalized' => '0901234567',
        ]);

        $product = Product::factory()->create([
            'product_price' => 35000,
            'product_quantity' => 100,
        ]);

        // 1. Default: 10,000 VND = 1 point, allow_on_discounted_orders = false.
        // Buy 3 items = 105,000 VND -> intdiv(105000, 10000) = 10 points (integer truncation).
        $res1 = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
            'payments' => [['method' => 'cash', 'amount' => 105000]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $res1->assertStatus(201)
            ->assertJsonPath('points_earned', 10)
            ->assertJsonPath('points_redeemed', 0)
            ->assertJsonPath('customer_points', 10);

        $this->assertSame(10, (int) $customer->fresh()->points);
        $this->assertDatabaseHas('loyalty_transactions', [
            'customer_id' => $customer->id,
            'type' => LoyaltyTransaction::TYPE_EARN,
            'points' => 10,
            'balance_before' => 0,
            'balance_after' => 10,
        ]);

        // 2. Walk-in customer (id = 1) never earns points
        $walkInRes = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => 1,
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
            'payments' => [['method' => 'cash', 'amount' => 105000]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $walkInRes->assertStatus(201)->assertJsonPath('points_earned', 0);
        $this->assertSame(0, (int) Customer::findOrFail(1)->points);

        // 3. Discounted order when loyalty_allow_on_discounted_orders = false -> earns 0 points
        $discRes = $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 3]], // 105,000
            'order_discount' => ['type' => 'amount', 'value' => 5000], // total 100,000
            'payments' => [['method' => 'cash', 'amount' => 100000]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $discRes->assertStatus(201)
            ->assertJsonPath('total', 100000)
            ->assertJsonPath('points_earned', 0)
            ->assertJsonPath('customer_points', 10);

        // 4. Enable loyalty_allow_on_discounted_orders via /settings/loyalty and change earn rate to 20,000 VND
        $this->actingAs($admin)->patch(route('settings.loyalty.update'), [
            'loyalty_enabled' => '1',
            'loyalty_earn_amount' => 20000,
            'loyalty_point_value' => 1000,
            'loyalty_allow_on_discounted_orders' => '1',
        ])->assertRedirect(route('settings.index'));

        $this->assertTrue((bool) settings()->loyalty_allow_on_discounted_orders);
        $this->assertSame(20000, (int) settings()->loyalty_earn_amount);

        // Now discounted order of 100,000 VND earns intdiv(100000, 20000) = 5 points!
        $discAllowedRes = $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
            'order_discount' => ['type' => 'amount', 'value' => 5000],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $discAllowedRes->assertStatus(201)
            ->assertJsonPath('points_earned', 5)
            ->assertJsonPath('customer_points', 15);
    }

    public function test_redeeming_points_excludes_points_portion_from_earning_and_does_not_affect_cashbook_or_cash_shift(): void
    {
        $cashier = $this->createCashierUser();
        $cashbookService = app(CashbookService::class);
        $cashbookService->ensureDefaultCatalog();

        $customer = Customer::create([
            'customer_name' => 'Lê Hoàng Phúc',
            'customer_phone' => '0912345678',
            'phone_normalized' => '0912345678',
            'points' => 50, // 50 points × 1,000 VND = 50,000 VND
        ]);

        $product = Product::factory()->create([
            'product_price' => 105000,
            'product_quantity' => 30,
        ]);

        // Open shift with 500,000 VND opening cash
        $shiftRes = $this->actingAs($cashier)->postJson(route('app.pos.shift.open'), [
            'opening_cash' => 500000,
        ])->assertStatus(201);
        $shiftId = $shiftRes->json('shift.id');

        $cashAccount = CashAccount::where('code', CashAccount::CODE_CASH_MAIN)->firstOrFail();
        $balanceBefore = $cashbookService->balance($cashAccount->id);
        $totalBalanceBefore = $cashbookService->balance();

        // Validation: cannot redeem more points than customer balance (60,000 VND = 60 pts > 50 pts)
        $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [
                ['method' => 'points', 'amount' => 60000],
                ['method' => 'cash', 'amount' => 45000],
            ],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422)->assertJsonValidationErrors(['payments']);

        // Valid mixed checkout: 105,000 VND total = 20,000 VND points (20 pts) + 85,000 VND cash
        // Earn base = 105,000 - 20,000 = 85,000 -> intdiv(85000, 10000) = 8 points earned!
        // Final points = 50 - 20 + 8 = 38 points.
        $checkoutRes = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [
                ['method' => 'points', 'amount' => 20000],
                ['method' => 'cash', 'amount' => 85000],
            ],
            'client_uuid' => (string) Str::uuid(),
        ]);

        $checkoutRes->assertStatus(201)
            ->assertJsonPath('total', 105000)
            ->assertJsonPath('points_redeemed', 20)
            ->assertJsonPath('points_redeemed_amount', 20000)
            ->assertJsonPath('points_earned', 8)
            ->assertJsonPath('customer_points', 38);

        $sale = Sale::findOrFail($checkoutRes->json('sale_id'));
        $this->assertSame(38, (int) $customer->fresh()->points);
        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'points_redeemed' => 20,
            'points_redeemed_amount' => 2000000, // BIGINT × 100
            'points_earned' => 8,
        ]);

        // Verify Cashbook balance ONLY increased by 85,000 VND (Points MUST NOT create a CashVoucher!)
        $this->assertSame($balanceBefore + 85000, $cashbookService->balance($cashAccount->id));
        $this->assertSame($totalBalanceBefore + 85000, $cashbookService->balance());
        $this->assertSame(1, CashVoucher::count());

        // Verify CashShift expected cash & total_collected ONLY reflect real 85,000 VND cash!
        $closeRes = $this->actingAs($cashier)->postJson(
            route('app.pos.shift.close', ['shift' => $shiftId]),
            ['counted_cash' => 585000]
        );
        $closeRes->assertOk()
            ->assertJsonPath('summary.by_method.Cash', 85000)
            ->assertJsonPath('summary.points_redeemed_amount', 20000)
            ->assertJsonPath('summary.total_collected', 85000)
            ->assertJsonPath('summary.expected_cash', 585000)
            ->assertJsonPath('summary.difference', 0);

        // Verify Receipt (K57, K80, A4) prints points redeemed, points earned, and current balance
        foreach (['k57', 'k80', 'a4'] as $size) {
            $this->actingAs($cashier)
                ->get(route('sales.receipt', ['sale' => $sale->id, 'size' => $size]))
                ->assertOk()
                ->assertSee('Điểm dùng trong đơn')
                ->assertSee('20 điểm')
                ->assertSee('Điểm tích lũy cộng thêm')
                ->assertSee('+8 điểm')
                ->assertSee('Tổng điểm tích lũy hiện tại')
                ->assertSee('38 điểm');
        }
    }

    public function test_sales_return_proportionally_deducts_earned_points_and_manual_adjust_enforces_permission(): void
    {
        $admin = $this->createAdminUser();
        $cashier = $this->createCashierUser();

        $customer = Customer::create([
            'customer_name' => 'Phạm Quốc Huy',
            'customer_phone' => '0988777666',
            'phone_normalized' => '0988777666',
        ]);

        $product = Product::factory()->create([
            'product_price' => 50000,
            'product_quantity' => 20,
        ]);

        // Buy 2 units = 100,000 VND -> earns 10 points
        $saleRes = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        $sale = Sale::with('saleDetails')->findOrFail($saleRes->json('sale_id'));
        $detailId = $sale->saleDetails->first()->id;
        $this->assertSame(10, (int) $customer->fresh()->points);

        // Partial return #1: return 1 unit (50,000 / 100,000 = 50%) -> deducts 5 points
        $returnService = app(SaleReturnService::class);
        $return1 = $returnService->createFromSale($sale, [
            'refund_method' => 'Cash',
            'reason' => 'Khách đổi ý trả 1 món',
            'items' => [['sale_detail_id' => $detailId, 'quantity' => 1]],
        ], $admin);

        $this->assertSame(5, (int) $customer->fresh()->points);
        $this->assertDatabaseHas('loyalty_transactions', [
            'customer_id' => $customer->id,
            'type' => LoyaltyTransaction::TYPE_RETURN_DEDUCT,
            'points' => -5,
            'balance_before' => 10,
            'balance_after' => 5,
            'reference_id' => $return1->id,
        ]);

        // Partial return #2: return remaining 1 unit -> deducts remaining 5 points -> balance 0
        $returnService->createFromSale($sale, [
            'refund_method' => 'Cash',
            'reason' => 'Trả nốt món còn lại',
            'items' => [['sale_detail_id' => $detailId, 'quantity' => 1]],
        ], $admin);

        $this->assertSame(0, (int) $customer->fresh()->points);

        // Manual adjustment permission check: Cashier lacks adjust_loyalty_points -> 403!
        $this->actingAs($cashier)->postJson(route('customers.loyalty.adjust', $customer->id), [
            'points' => 25,
            'note' => 'Thu ngân tự cộng điểm',
        ])->assertStatus(403);
        $this->assertSame(0, (int) $customer->fresh()->points);

        // Admin with adjust_loyalty_points adds +25 points, then deducts -10 points
        $this->actingAs($admin)->postJson(route('customers.loyalty.adjust', $customer->id), [
            'points' => 25,
            'note' => 'Tặng điểm tri ân sinh nhật',
        ])->assertOk()->assertJsonPath('data.customer_points', 25);

        $this->actingAs($admin)->postJson(route('customers.loyalty.adjust', $customer->id), [
            'points' => -10,
            'note' => 'Điều chỉnh giảm điểm nhập nhầm',
        ])->assertOk()->assertJsonPath('data.customer_points', 15);

        // Cannot deduct below 0 manually -> 422
        $this->actingAs($admin)->postJson(route('customers.loyalty.adjust', $customer->id), [
            'points' => -20,
            'note' => 'Trừ quá số dư',
        ])->assertStatus(422)->assertJsonValidationErrors(['points']);
    }

    public function test_customer_group_default_discount_and_nightly_auto_upgrade_command(): void
    {
        $cashier = $this->createCashierUser(); // NOTE: cashier does NOT have pos_discount!
        $admin = $this->createAdminUser();

        $silver = CustomerGroup::create([
            'name' => 'Hạng Bạc',
            'code' => 'HANG_BAC',
            'default_discount_percent' => 5,
            'min_spend' => 1000000,
            'auto_upgrade' => true,
        ]);

        $gold = CustomerGroup::create([
            'name' => 'Hạng Vàng',
            'code' => 'HANG_VANG',
            'default_discount_percent' => 10,
            'min_spend' => 5000000,
            'auto_upgrade' => true,
        ]);

        $manualDealer = CustomerGroup::create([
            'name' => 'Đại lý Sỉ',
            'code' => 'DAI_LY_SI',
            'default_discount_percent' => 15,
            'min_spend' => 3000000,
            'auto_upgrade' => false,
        ]);

        $custA = Customer::create([
            'customer_name' => 'Khách A (Lên Vàng)',
            'customer_phone' => '0931111111',
            'phone_normalized' => '0931111111',
        ]);
        $custB = Customer::create([
            'customer_name' => 'Khách B (Lên Bạc, bỏ qua nhóm auto_upgrade=false)',
            'customer_phone' => '0932222222',
            'phone_normalized' => '0932222222',
        ]);
        $custC = Customer::create([
            'customer_name' => 'Khách C (Có trả hàng nên chỉ đạt Bạc)',
            'customer_phone' => '0933333333',
            'phone_normalized' => '0933333333',
        ]);
        $custVipManual = Customer::create([
            'customer_name' => 'Khách D (Đã gán Vàng tay, không bị hạ hạng)',
            'customer_phone' => '0934444444',
            'phone_normalized' => '0934444444',
            'customer_group_id' => $gold->id,
        ]);

        $item = Product::factory()->create([
            'product_price' => 1000000,
            'product_quantity' => 100,
        ]);

        // Cust D already in Gold (10% default discount): Cashier WITHOUT pos_discount checks out 1,000,000 -> auto 10% off = 900,000!
        $vipCheckout = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => $custVipManual->id,
            'items' => [['product_id' => $item->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 900000]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $vipCheckout->assertStatus(201)
            ->assertJsonPath('discount_amount', 100000)
            ->assertJsonPath('total', 900000);

        // Cust A spends 6,000,000 VND (>= 5,000,000)
        $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => $custA->id,
            'items' => [['product_id' => $item->id, 'quantity' => 6]],
            'payments' => [['method' => 'cash', 'amount' => 6000000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        // Cust B spends 4,000,000 VND (>= 3,000,000 Dealer, but Dealer has auto_upgrade=false -> gets Silver)
        $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => $custB->id,
            'items' => [['product_id' => $item->id, 'quantity' => 4]],
            'payments' => [['method' => 'cash', 'amount' => 4000000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        // Cust C buys 5,000,000 VND then returns 1,000,000 VND -> net spend = 4,000,000 VND -> gets Silver, not Gold!
        $saleCRes = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => $custC->id,
            'items' => [['product_id' => $item->id, 'quantity' => 5]],
            'payments' => [['method' => 'cash', 'amount' => 5000000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);
        $saleC = Sale::with('saleDetails')->findOrFail($saleCRes->json('sale_id'));
        app(SaleReturnService::class)->createFromSale($saleC, [
            'refund_method' => 'Cash',
            'reason' => 'Trả bớt 1 sản phẩm',
            'items' => [['sale_detail_id' => $saleC->saleDetails->first()->id, 'quantity' => 1]],
        ], $admin);

        // Run nightly command loyalty:upgrade-groups
        Artisan::call('loyalty:upgrade-groups');

        $this->assertSame($gold->id, (int) $custA->fresh()->customer_group_id);
        $this->assertSame($silver->id, (int) $custB->fresh()->customer_group_id);
        $this->assertSame($silver->id, (int) $custC->fresh()->customer_group_id);
        $this->assertSame($gold->id, (int) $custVipManual->fresh()->customer_group_id);
        $this->assertNull(Customer::findOrFail(1)->customer_group_id);

        // Verify command is scheduled in Console\Kernel
        $events = collect(app(Schedule::class)->events());
        $hasUpgradeJob = $events->contains(
            static fn ($event): bool => str_contains((string) $event->command, 'loyalty:upgrade-groups')
        );
        $this->assertTrue($hasUpgradeJob, 'Expected loyalty:upgrade-groups to be registered in Kernel schedule.');

        // Verify BIGINT schema for all new T24 monetary columns
        $database = DB::connection()->getDatabaseName();
        foreach ([
            ['settings', 'loyalty_earn_amount'],
            ['settings', 'loyalty_point_value'],
            ['sales', 'points_redeemed_amount'],
        ] as [$table, $col]) {
            $dataType = DB::table('information_schema.COLUMNS')
                ->where('TABLE_SCHEMA', $database)
                ->where('TABLE_NAME', $table)
                ->where('COLUMN_NAME', $col)
                ->value('DATA_TYPE');
            $this->assertSame('bigint', $dataType, "Expected {$table}.{$col} to be bigint");
        }
    }
}

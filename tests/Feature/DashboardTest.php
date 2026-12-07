<?php

namespace Tests\Feature;

use App\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Cashbook\Entities\CashVoucherType;
use Modules\Cashbook\Services\CashbookService;
use Modules\People\Entities\Customer;
use Modules\People\Services\DebtService;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\CashShift;
use Modules\Sale\Entities\Promotion;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\Voucher;
use Modules\SalesReturn\Services\SaleReturnService;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DashboardService::clearCache();
        parent::tearDown();
    }

    public function test_mysql_strict_mode_and_only_full_group_by_are_enabled_on_database_connection(): void
    {
        $this->assertTrue((bool) config('database.connections.mysql.strict'));

        $row = DB::selectOne('SELECT @@SESSION.sql_mode AS sql_mode');
        $sqlMode = (string) ($row->sql_mode ?? '');

        $this->assertStringContainsString('ONLY_FULL_GROUP_BY', $sqlMode);
        $this->assertStringContainsString('STRICT_TRANS_TABLES', $sqlMode);
    }

    public function test_today_vs_yesterday_cards_compute_net_revenue_gross_profit_from_cost_price_cashbook_cash_and_new_customers(): void
    {
        $admin = $this->createAdminUser(['name' => 'Quản lý Dashboard']);
        $this->actingAs($admin);

        // Create baseline product before yesterday with initial cost 40,000, selling price 100,000
        Carbon::setTestNow(Carbon::create(2026, 12, 10, 9, 0, 0));
        $coffee = Product::factory()->create([
            'product_name' => 'Cà phê Arabica Cầu Đất',
            'product_code' => 'CF-ARABICA',
            'product_cost' => 40000,
            'product_price' => 100000,
            'product_quantity' => 100,
            'product_stock_alert' => 5,
            'product_unit' => 'Gói',
        ]);

        // --- YESTERDAY (2026-12-14) ---
        // 1 new customer, 2 POS orders:
        // Order Y1: 2 Gói @ 100,000 = 200,000 Cash (COGS = 2 * 40,000 = 80,000)
        // Order Y2: 2 Gói @ 100,000 = 200,000 Bank Transfer (COGS = 2 * 40,000 = 80,000)
        // Yesterday totals: net_revenue = 400,000; orders = 2; gross_profit = 240,000; cash_collected = 200,000; new_customers = 1
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 10, 30, 0));
        $custYesterday = Customer::create([
            'customer_name' => 'Khách Hôm Qua',
            'customer_phone' => '0901111222',
            'phone_normalized' => '0901111222',
        ]);

        $this->postJson(route('app.pos.checkout'), [
            'customer_id' => $custYesterday->id,
            'items' => [['product_id' => $coffee->id, 'quantity' => 2]],
            'payment_method' => 'cash',
            'paid_amount' => 250000, // 50k change -> Cashbook receipt must be net 200,000!
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        $this->postJson(route('app.pos.checkout'), [
            'customer_id' => $custYesterday->id,
            'items' => [['product_id' => $coffee->id, 'quantity' => 2]],
            'payment_method' => 'bank_transfer',
            'paid_amount' => 200000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        // --- TODAY (2026-12-15) ---
        // Product cost at morning sale time is 50,000 (selling 100,000)
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 9, 15, 0));
        $coffee->update(['product_cost' => 50000]);

        $custToday1 = Customer::create([
            'customer_name' => 'Khách Mới Hôm Nay 1',
            'customer_phone' => '0902222333',
            'phone_normalized' => '0902222333',
        ]);
        $custToday2 = Customer::create([
            'customer_name' => 'Khách Mới Hôm Nay 2',
            'customer_phone' => '0903333444',
            'phone_normalized' => '0903333444',
        ]);

        // Order T1: 5 Gói @ 100,000 = 500,000 (paid 300,000 cash + 200,000 on credit), cost_price captured = 50,000
        $t1Res = $this->postJson(route('app.pos.checkout'), [
            'customer_id' => $custToday1->id,
            'items' => [['product_id' => $coffee->id, 'quantity' => 5]],
            'payments' => [
                ['method' => 'cash', 'amount' => 300000],
            ],
            'allow_debt' => true,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);
        $saleT1 = Sale::with('saleDetails')->findOrFail($t1Res->json('sale_id'));

        // Order T2: 2 Gói @ 100,000 = 200,000 bank_transfer, cost_price captured = 50,000
        $this->postJson(route('app.pos.checkout'), [
            'customer_id' => $custToday2->id,
            'items' => [['product_id' => $coffee->id, 'quantity' => 2]],
            'payment_method' => 'bank_transfer',
            'paid_amount' => 200000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        // Later today, product_cost changes to 80,000 — historical sale_details.cost_price (50,000) MUST still govern gross profit!
        $coffee->update(['product_cost' => 80000]);

        // Customer returns 1 Gói from Order T1 (refund 100,000 Cash):
        // -> Today Net Revenue = (500,000 + 200,000) - 100,000 = 600,000 (+50% vs 400,000)
        // -> Today Net COGS = (7 - 1) * 50,000 = 300,000
        // -> Today Gross Profit = 600,000 - 300,000 = 300,000 (+25% vs 240,000)
        app(SaleReturnService::class)->createFromSale($saleT1, [
            'refund_method' => 'Cash',
            'reason' => 'Khách đổi ý trả bớt 1 gói',
            'items' => [
                [
                    'sale_detail_id' => $saleT1->saleDetails->first()->id,
                    'quantity' => 1,
                ],
            ],
        ], $admin);

        // Customer T1 pays 50,000 debt in Cash today (+ internal transfer 90,000 from Bank to Cash which MUST NOT count as revenue/receipt)
        app(DebtService::class)->collectCustomerDebt($custToday1, [
            'amount' => 50000,
            'payment_method' => 'Cash',
            'note' => 'Thu nợ tiền mặt hôm nay',
        ], $admin);

        $cashAcc = CashAccount::where('code', CashAccount::CODE_CASH_MAIN)->firstOrFail();
        $bankAcc = CashAccount::where('code', CashAccount::CODE_BANK_MAIN)->firstOrFail();
        app(CashbookService::class)->transfer([
            'from_account_id' => $bankAcc->id,
            'to_account_id' => $cashAcc->id,
            'amount' => 90000,
            'note' => 'Rút tiền ngân hàng nhập quỹ tiền mặt',
        ]);

        // Today Cash Collected from Cashbook = 300,000 (Order T1 cash receipt) + 50,000 (Debt collection cash receipt) = 350,000 (+75% vs 200,000)
        DashboardService::clearCache();

        $res = $this->get(route('home'));
        $res->assertOk();

        $cards = $res->viewData('today_cards');
        $this->assertArrayHasKey('net_revenue', $cards);
        $this->assertArrayHasKey('orders_count', $cards);
        $this->assertArrayHasKey('gross_profit', $cards);
        $this->assertArrayHasKey('cash_collected', $cards);
        $this->assertArrayHasKey('new_customers', $cards);

        $this->assertSame(600000, $cards['net_revenue']['today']);
        $this->assertSame(400000, $cards['net_revenue']['yesterday']);
        $this->assertSame('↑', $cards['net_revenue']['arrow']);
        $this->assertSame(50.0, $cards['net_revenue']['percent']);

        $this->assertSame(2, $cards['orders_count']['today']);
        $this->assertSame(2, $cards['orders_count']['yesterday']);
        $this->assertSame('↑', $cards['orders_count']['arrow']);
        $this->assertSame(0.0, $cards['orders_count']['percent']);

        $this->assertSame(300000, $cards['gross_profit']['today']);
        $this->assertSame(240000, $cards['gross_profit']['yesterday']);
        $this->assertSame('↑', $cards['gross_profit']['arrow']);
        $this->assertSame(25.0, $cards['gross_profit']['percent']);

        $this->assertSame(350000, $cards['cash_collected']['today']);
        $this->assertSame(200000, $cards['cash_collected']['yesterday']);
        $this->assertSame('↑', $cards['cash_collected']['arrow']);
        $this->assertSame(75.0, $cards['cash_collected']['percent']);

        $this->assertSame(2, $cards['new_customers']['today']);
        $this->assertSame(1, $cards['new_customers']['yesterday']);
        $this->assertSame('↑', $cards['new_customers']['arrow']);
        $this->assertSame(100.0, $cards['new_customers']['percent']);

        $res->assertSee('Doanh thu thuần')
            ->assertSee('Lãi gộp')
            ->assertSee('Tiền mặt thực thu')
            ->assertSee('Khách hàng mới')
            ->assertSee('↑ +50%')
            ->assertSee('↑ +25%')
            ->assertSee('↑ +75%');
    }

    public function test_top_10_monthly_tables_and_all_5_attention_warnings_are_accurate(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        Carbon::setTestNow(Carbon::create(2026, 12, 18, 15, 0, 0));

        // 1. Seed 12 products and sell varying quantities in December 2026 (plus 1 sale in November 2026 that must be excluded)
        $products = [];
        for ($i = 1; $i <= 12; $i++) {
            $products[$i] = Product::factory()->create([
                'product_name' => sprintf('Sản phẩm Tháng %02d', $i),
                'product_code' => sprintf('SPT-%02d', $i),
                'product_cost' => 10000,
                'product_price' => 20000,
                'product_quantity' => 200,
                'product_stock_alert' => 5,
            ]);
        }

        // Low stock (qty = 3 <= alert 5) & Out of stock (qty = 0)
        Product::factory()->create([
            'product_name' => 'Hàng Sắp Hết Cảnh Báo',
            'product_code' => 'LOW-WARN',
            'product_quantity' => 3,
            'product_stock_alert' => 5,
        ]);
        Product::factory()->create([
            'product_name' => 'Hàng Hết Sạch',
            'product_code' => 'OUT-WARN',
            'product_quantity' => 0,
            'product_stock_alert' => 5,
        ]);

        // Seed 11 named customers buying in December 2026 (customer i buys i units of product i)
        $customers = [];
        for ($i = 1; $i <= 11; $i++) {
            $customers[$i] = Customer::create([
                'customer_name' => sprintf('Khách VIP %02d', $i),
                'customer_phone' => sprintf('09180000%02d', $i),
                'phone_normalized' => sprintf('09180000%02d', $i),
            ]);

            $this->postJson(route('app.pos.checkout'), [
                'customer_id' => $customers[$i]->id,
                'items' => [['product_id' => $products[$i]->id, 'quantity' => $i]],
                'payment_method' => 'cash',
                'paid_amount' => $i * 20000,
                'client_uuid' => (string) Str::uuid(),
            ])->assertStatus(201);
        }

        // Product 12 sold 15 units to Walk-in customer (id = 1): Product 12 must be #1 in Top Products, but Walk-in id=1 MUST NOT appear in Top Customers!
        $this->postJson(route('app.pos.checkout'), [
            'customer_id' => 1,
            'items' => [['product_id' => $products[12]->id, 'quantity' => 15]],
            'payment_method' => 'cash',
            'paid_amount' => 15 * 20000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        // Historical November order (out of current month) for Product 1 (100 units) -> MUST NOT enter December Top 10!
        Carbon::setTestNow(Carbon::create(2026, 11, 20, 10, 0, 0));
        $this->postJson(route('app.pos.checkout'), [
            'customer_id' => $customers[1]->id,
            'items' => [['product_id' => $products[1]->id, 'quantity' => 100]],
            'payment_method' => 'cash',
            'paid_amount' => 100 * 20000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        // Overdue credit sale created 15 days ago for customer with credit_limit_days = 7 -> triggers Both Overdue Debt & Unpaid Orders!
        Carbon::setTestNow(Carbon::create(2026, 12, 3, 11, 0, 0));
        $overdueCustomer = Customer::create([
            'customer_name' => 'Khách Nợ Quá Hạn',
            'customer_phone' => '0988777666',
            'phone_normalized' => '0988777666',
            'credit_limit_days' => 7,
            'credit_limit_mode' => 'warn',
        ]);
        $this->postJson(route('app.pos.checkout'), [
            'customer_id' => $overdueCustomer->id,
            'items' => [['product_id' => $products[5]->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 10000]],
            'allow_debt' => true,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        // Return to current time (2026-12-18 15:00)
        Carbon::setTestNow(Carbon::create(2026, 12, 18, 15, 0, 0));

        // Open shift running for 14 hours -> triggers Open Shifts warning (count=1, long_open_count=1)
        CashShift::create([
            'user_id' => $admin->id,
            'opened_at' => now()->subHours(14),
            'opening_cash' => 500000 * 100,
            'status' => 'open',
        ]);

        // 1 Promotion expiring in 3 days + 1 Voucher expiring in 5 days + 1 Voucher expiring in 20 days (ignored)
        Promotion::create([
            'name' => 'KM Cuối Tuần Sắp Hết',
            'type' => Promotion::TYPE_ORDER_DISCOUNT,
            'rules' => ['tiers' => [['min_order_amount' => 100000, 'discount_type' => 'amount', 'discount_value' => 10000]]],
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->addDays(3),
            'is_active' => true,
        ]);
        Voucher::create([
            'code' => 'SAPHET5NGAY',
            'name' => 'Voucher 5 ngày',
            'discount_type' => Voucher::DISCOUNT_TYPE_AMOUNT,
            'discount_value' => 20000 * 100,
            'min_order_amount' => 100000 * 100,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(5),
            'is_active' => true,
        ]);
        Voucher::create([
            'code' => 'CONHAN20NGAY',
            'name' => 'Voucher còn dài hạn',
            'discount_type' => Voucher::DISCOUNT_TYPE_AMOUNT,
            'discount_value' => 20000 * 100,
            'min_order_amount' => 100000 * 100,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(20),
            'is_active' => true,
        ]);

        DashboardService::clearCache();

        $res = $this->get(route('home'));
        $res->assertOk();

        $topProducts = $res->viewData('top_products');
        $this->assertCount(10, $topProducts);
        $this->assertSame('Sản phẩm Tháng 12', $topProducts[0]['product_name']);
        $this->assertSame(15, $topProducts[0]['quantity']);
        $topProductNames = array_column($topProducts, 'product_name');
        $this->assertNotContains('Sản phẩm Tháng 01', $topProductNames);

        $topCustomers = $res->viewData('top_customers');
        $this->assertCount(10, $topCustomers);
        $this->assertSame('Khách VIP 11', $topCustomers[0]['customer_name']);
        $this->assertSame(220000, $topCustomers[0]['total_spent']);
        $topCustomerIds = array_column($topCustomers, 'customer_id');
        $this->assertNotContains(1, $topCustomerIds);

        $attention = $res->viewData('attention');
        $this->assertSame(1, $attention['stock']['low_stock_count']);
        $this->assertSame(1, $attention['stock']['out_of_stock_count']);
        $this->assertSame(1, $attention['overdue_debts']['count']);
        $this->assertSame(30000, $attention['overdue_debts']['total_amount']);
        $this->assertSame(1, $attention['open_shifts']['count']);
        $this->assertSame(1, $attention['open_shifts']['long_open_count']);
        $this->assertSame(1, $attention['unpaid_orders']['count']);
        $this->assertSame(30000, $attention['unpaid_orders']['total_due_amount']);
        $this->assertSame(2, $attention['expiring_offers']['count']);
        $this->assertSame(1, $attention['expiring_offers']['promotions_count']);
        $this->assertSame(1, $attention['expiring_offers']['vouchers_count']);

        // Verify direct links render properly
        $res->assertSee(route('debts.index'), false)
            ->assertSee(route('cash-shifts.index'), false)
            ->assertSee(route('sales.index', ['due_only' => 1]), false)
            ->assertSee(route('promotions.index'), false)
            ->assertSee(route('vouchers.index'), false);
    }

    public function test_cashier_never_sees_profit_on_html_or_chart_api_and_60s_cache_isolates_roles_and_legacy_charts_pass_strict_sql(): void
    {
        $admin = $this->createAdminUser();
        $cashier = $this->createCashierUser();

        $item = Product::factory()->create([
            'product_name' => 'Trà Đào Cam Sả',
            'product_cost' => 17000,
            'product_price' => 49000,
            'product_quantity' => 50,
        ]);

        // Order produces revenue = 98,000 and distinctive gross_profit = (49,000 - 17,000) * 2 = 64,000
        $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $item->id, 'quantity' => 2]],
            'payment_method' => 'cash',
            'paid_amount' => 98000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        DashboardService::clearCache();

        // 1. Admin warms both summary and 7/30-day chart caches first
        $adminHome = $this->actingAs($admin)->get(route('home'));
        $adminHome->assertOk()
            ->assertSee('Lãi gộp')
            ->assertSee('64.000');
        $this->assertSame(1, $adminHome->viewData('today_cards')['orders_count']['today']);

        $adminChart30 = $this->actingAs($admin)->getJson(route('dashboard.chart-data', ['days' => 30]));
        $adminChart30->assertOk()
            ->assertJsonPath('days', 30);
        $this->assertCount(30, $adminChart30->json('labels'));
        $this->assertArrayHasKey('gross_profit', $adminChart30->json());

        // 2. Cashier immediately hits /home and /dashboard/chart-data while Admin cache is warm -> ZERO profit leaked!
        $cashierHome = $this->actingAs($cashier)->get(route('home'));
        $cashierHome->assertOk()
            ->assertDontSee('Lãi gộp')
            ->assertDontSee('today-card-gross_profit')
            ->assertDontSee('64.000');
        $this->assertArrayNotHasKey('gross_profit', $cashierHome->viewData('today_cards'));

        $cashierChart7 = $this->actingAs($cashier)->getJson(route('dashboard.chart-data', ['days' => 7]));
        $cashierChart7->assertOk()->assertJsonPath('days', 7);
        $this->assertArrayNotHasKey('gross_profit', $cashierChart7->json());

        $cashierChart30 = $this->actingAs($cashier)->getJson(route('dashboard.chart-data', ['days' => 30]));
        $cashierChart30->assertOk()->assertJsonPath('days', 30);
        $this->assertArrayNotHasKey('gross_profit', $cashierChart30->json());

        // 3. Verify 60-second cache holds within TTL, then refreshes after 61 seconds
        $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $item->id, 'quantity' => 1]],
            'payment_method' => 'cash',
            'paid_amount' => 49000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        $cachedHome = $this->actingAs($admin)->get(route('home'));
        $this->assertSame(1, $cachedHome->viewData('today_cards')['orders_count']['today']);

        $this->travel(61)->seconds();

        $refreshedHome = $this->actingAs($admin)->get(route('home'));
        $this->assertSame(2, $refreshedHome->viewData('today_cards')['orders_count']['today']);

        // 4. Verify all legacy chart routes also pass under DB_STRICT=true / ONLY_FULL_GROUP_BY
        $this->actingAs($admin)->getJson(route('sales-purchases.chart'))->assertOk();
        $this->actingAs($admin)->postJson(route('sales.chart'), ['picker_value' => 'Monthly'])->assertOk();
        $this->actingAs($admin)->postJson(route('sales.chart'), ['picker_value' => 'Yearly'])->assertOk();
        $this->actingAs($admin)->getJson(route('current-month.chart'))->assertOk();
        $this->actingAs($admin)->getJson(route('payment-flow.chart'))->assertOk();
    }
}

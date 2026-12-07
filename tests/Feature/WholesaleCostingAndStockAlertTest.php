<?php

namespace Tests\Feature;

use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\People\Entities\Customer;
use Modules\People\Entities\CustomerGroup;
use Modules\People\Entities\Supplier;
use Modules\Product\Entities\PriceList;
use Modules\Product\Entities\PriceListItem;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\Sale\Entities\Sale;
use Tests\TestCase;

class WholesaleCostingAndStockAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_t21_new_monetary_columns_are_bigint(): void
    {
        $database = DB::connection()->getDatabaseName();
        $expectedBigInt = [
            'customer_groups' => ['min_spend'],
            'price_list_items' => ['price'],
            'sale_details' => ['cost_price'],
        ];

        foreach ($expectedBigInt as $table => $columns) {
            foreach ($columns as $column) {
                $dataType = DB::table('information_schema.COLUMNS')
                    ->where('TABLE_SCHEMA', $database)
                    ->where('TABLE_NAME', $table)
                    ->where('COLUMN_NAME', $column)
                    ->value('DATA_TYPE');

                $this->assertSame('bigint', $dataType, "Expected {$table}.{$column} to be bigint.");
            }
        }
    }

    public function test_weighted_average_cost_across_three_consecutive_purchases_and_fixed_cost_mode(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        $supplier = Supplier::create([
            'supplier_name' => 'NCC Nguyên Liệu Pha Chế',
            'supplier_email' => 'ncc-wac@nhadom.local',
            'supplier_phone' => '0909555666',
        ]);

        // Start with 0 stock, initial placeholder cost 12,000 VND
        $product = Product::factory()->create([
            'product_name' => 'Hạt cà phê Robusta đặc biệt',
            'product_code' => 'ROBUSTA-WAC',
            'product_cost' => 12000,
            'product_price' => 45000,
            'product_quantity' => 0,
            'product_unit' => 'Kg',
        ]);

        // Purchase 1: 10 Kg @ 10,000 VND (old_qty = 0 -> new_cost = 10,000)
        $this->performCompletedPurchase($supplier, $product, 10, 10000);
        $this->assertSame(10, (int) $product->fresh()->product_quantity);
        $this->assertSame(10000, (int) round($product->fresh()->product_cost));

        // Purchase 2: 10 Kg @ 20,000 VND -> (10*10,000 + 10*20,000) / 20 = 15,000
        $this->performCompletedPurchase($supplier, $product, 10, 20000);
        $this->assertSame(20, (int) $product->fresh()->product_quantity);
        $this->assertSame(15000, (int) round($product->fresh()->product_cost));

        // Purchase 3: 10 Kg @ 24,000 VND -> (20*15,000 + 10*24,000) / 30 = 540,000 / 30 = 18,000
        $this->performCompletedPurchase($supplier, $product, 10, 24000);
        $this->assertSame(30, (int) $product->fresh()->product_quantity);
        $this->assertSame(18000, (int) round($product->fresh()->product_cost));

        // Switch costing_method to 'fixed' via Settings endpoint (verifies settings cache invalidation)
        $this->patch(route('settings.pos.update'), [
            'require_shift' => 0,
            'allow_negative_stock' => 1,
            'costing_method' => 'fixed',
        ])->assertRedirect(route('settings.index'));

        $this->assertSame('fixed', settings()->costing_method);

        // Purchase 4 in 'fixed' mode: 10 Kg @ 36,000 VND -> stock becomes 40, but product_cost stays 18,000!
        $this->performCompletedPurchase($supplier, $product, 10, 36000);
        $this->assertSame(40, (int) $product->fresh()->product_quantity);
        $this->assertSame(18000, (int) round($product->fresh()->product_cost));
    }

    public function test_sale_details_cost_price_captures_exact_cost_at_sale_time_and_remains_immutable_after_later_purchases(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        $supplier = Supplier::create([
            'supplier_name' => 'NCC Sữa Tươi',
            'supplier_phone' => '0909777888',
        ]);

        // Base unit 'Hộp' costs 15,000 VND, sells at 22,000 VND; conversion unit 'Thùng' = 12 Hộp
        $milk = Product::factory()->create([
            'product_name' => 'Sữa tươi nguyên kem 1L',
            'product_code' => 'SUA-1L',
            'product_cost' => 15000,
            'product_price' => 22000,
            'product_quantity' => 36,
            'product_unit' => 'Hộp',
        ]);

        $cartonUnit = ProductUnit::create([
            'product_id' => $milk->id,
            'unit_name' => 'Thùng',
            'ratio' => 12,
            'price' => 250000,
        ]);

        // Sell 2 Thùng (= 24 Hộp): cost_price per Thùng must be 15,000 * 12 = 180,000 VND (stored as 18,000,000 BIGINT)
        $checkoutRes = $this->postJson(route('app.pos.checkout'), [
            'items' => [
                [
                    'product_id' => $milk->id,
                    'product_unit_id' => $cartonUnit->id,
                    'quantity' => 2,
                ],
            ],
            'payment_method' => 'cash',
            'paid_amount' => 500000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        $sale = Sale::with('saleDetails')->findOrFail($checkoutRes->json('sale_id'));
        $detail = $sale->saleDetails->firstOrFail();

        $this->assertSame(180000, (int) round($detail->cost_price));
        $this->assertDatabaseHas('sale_details', [
            'id' => $detail->id,
            'cost_price' => 180000 * 100,
        ]);

        // Remaining stock = 12 Hộp @ 15,000. Now purchase 12 Hộp @ 25,000 -> new weighted cost = 20,000 VND
        $this->performCompletedPurchase($supplier, $milk, 12, 25000);
        $this->assertSame(20000, (int) round($milk->fresh()->product_cost));

        // Historical sale_details.cost_price MUST remain 180,000 VND!
        $this->assertSame(180000, (int) round($detail->fresh()->cost_price));
    }

    public function test_wholesale_price_lists_apply_strictly_by_customer_group_validity_window_and_min_quantity(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        $dealerGroup = CustomerGroup::create([
            'name' => 'Đại lý cấp 1',
            'code' => 'DAI_LY_1',
        ]);
        $vipGroup = CustomerGroup::create([
            'name' => 'Khách VIP Lẻ',
            'code' => 'VIP_LE',
        ]);

        $dealerCustomer = Customer::create([
            'customer_name' => 'Đại lý Minh Phát',
            'customer_phone' => '0908111222',
            'phone_normalized' => '0908111222',
            'customer_group_id' => $dealerGroup->id,
        ]);

        $vipCustomer = Customer::create([
            'customer_name' => 'Chị Hạnh VIP',
            'customer_phone' => '0908333444',
            'phone_normalized' => '0908333444',
            'customer_group_id' => $vipGroup->id,
        ]);

        $tea = Product::factory()->create([
            'product_name' => 'Trà Ô Long Thượng Hạng',
            'product_code' => 'OLONG-VIP',
            'product_cost' => 30000,
            'product_price' => 50000, // Retail = 50,000 VND
            'product_quantity' => 100,
        ]);

        // Active wholesale price list for Đại lý cấp 1: qty >= 1 => 42,000; qty >= 10 => 38,000
        $activeList = PriceList::create([
            'name' => 'Bảng giá Đại lý Q4',
            'customer_group_id' => $dealerGroup->id,
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->addDays(10),
            'priority' => 10,
            'is_active' => true,
        ]);
        PriceListItem::create([
            'price_list_id' => $activeList->id,
            'product_id' => $tea->id,
            'min_quantity' => 1,
            'price' => 42000,
        ]);
        PriceListItem::create([
            'price_list_id' => $activeList->id,
            'product_id' => $tea->id,
            'min_quantity' => 10,
            'price' => 38000,
        ]);

        // Expired price list with even lower price (32,000) -> MUST NOT be applied!
        $expiredList = PriceList::create([
            'name' => 'Bảng giá Khuyến mãi Hết Hạn',
            'customer_group_id' => $dealerGroup->id,
            'starts_at' => now()->subDays(20),
            'ends_at' => now()->subDay(),
            'priority' => 99,
            'is_active' => true,
        ]);
        PriceListItem::create([
            'price_list_id' => $expiredList->id,
            'product_id' => $tea->id,
            'min_quantity' => 1,
            'price' => 32000,
        ]);

        // 1. POS Quote API verifies wholesale flags
        $this->postJson(route('app.pos.pricing.quote'), [
            'customer_id' => $dealerCustomer->id,
            'items' => [['product_id' => $tea->id, 'quantity' => 10]],
        ])->assertOk()
            ->assertJsonPath('data.0.is_wholesale', true)
            ->assertJsonPath('data.0.unit_price', 38000)
            ->assertJsonPath('data.0.price_list_name', 'Bảng giá Đại lý Q4');

        // 2. Walk-in customer (id = 1) buying 10 units -> gets retail 50,000 (total = 500,000)
        $walkInSale = $this->postJson(route('app.pos.checkout'), [
            'customer_id' => 1,
            'items' => [['product_id' => $tea->id, 'quantity' => 10]],
            'payment_method' => 'cash',
            'paid_amount' => 500000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);
        $this->assertSame(500000, (int) $walkInSale->json('total'));

        // 3. Other group customer (VIP_LE) buying 10 units -> gets retail 50,000 (total = 500,000)
        $vipSale = $this->postJson(route('app.pos.checkout'), [
            'customer_id' => $vipCustomer->id,
            'items' => [['product_id' => $tea->id, 'quantity' => 10]],
            'payment_method' => 'cash',
            'paid_amount' => 500000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);
        $this->assertSame(500000, (int) $vipSale->json('total'));

        // 4. Dealer customer buying 4 units -> server recalculates tier 1 (42,000 * 4 = 168,000), ignoring forged client price!
        $dealerTier1 = $this->postJson(route('app.pos.checkout'), [
            'customer_id' => $dealerCustomer->id,
            'items' => [
                ['product_id' => $tea->id, 'quantity' => 4, 'price' => 1000, 'unit_price' => 1000],
            ],
            'payment_method' => 'cash',
            'paid_amount' => 168000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);
        $this->assertSame(168000, (int) $dealerTier1->json('total'));

        // 5. Dealer customer buying 12 units -> server recalculates tier 2 (38,000 * 12 = 456,000), ignoring expired 32,000 list!
        $dealerTier2 = $this->postJson(route('app.pos.checkout'), [
            'customer_id' => $dealerCustomer->id,
            'items' => [
                ['product_id' => $tea->id, 'quantity' => 12],
            ],
            'payment_method' => 'cash',
            'paid_amount' => 456000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);
        $this->assertSame(456000, (int) $dealerTier2->json('total'));
    }

    public function test_low_stock_and_out_of_stock_filters_and_dashboard_warning_counts_are_accurate(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        // 1 healthy product (qty 25 > alert 5)
        Product::factory()->create([
            'product_name' => 'SP Đủ Tồn Kho',
            'product_code' => 'STK-HEALTHY',
            'product_quantity' => 25,
            'product_stock_alert' => 5,
        ]);

        // 2 low-stock products (0 < qty <= alert)
        Product::factory()->create([
            'product_name' => 'SP Sắp Hết 1',
            'product_code' => 'STK-LOW-1',
            'product_quantity' => 5,
            'product_stock_alert' => 5,
        ]);
        Product::factory()->create([
            'product_name' => 'SP Sắp Hết 2',
            'product_code' => 'STK-LOW-2',
            'product_quantity' => 2,
            'product_stock_alert' => 5,
        ]);

        // 2 out-of-stock products (qty <= 0)
        Product::factory()->create([
            'product_name' => 'SP Hết Hàng 0',
            'product_code' => 'STK-OUT-0',
            'product_quantity' => 0,
            'product_stock_alert' => 5,
        ]);
        $negProduct = Product::factory()->create([
            'product_name' => 'SP Âm Tồn',
            'product_code' => 'STK-OUT-NEG',
            'product_quantity' => 1,
            'product_stock_alert' => 5,
        ]);
        app(\Modules\Product\Services\StockService::class)->move(
            product: $negProduct,
            quantityDelta: -3,
            type: \Modules\Product\Entities\StockMovement::TYPE_SALE,
            note: 'Bán âm tồn test cảnh báo'
        );

        // 1. Dashboard /home shows exact counts and links
        $homeRes = $this->get(route('home'));
        $homeRes->assertOk()
            ->assertViewHas('low_stock_count', 2)
            ->assertViewHas('out_of_stock_count', 2)
            ->assertSee('Sản phẩm sắp hết hàng')
            ->assertSee('Sản phẩm đã hết hàng')
            ->assertSee('stock_filter=low', false)
            ->assertSee('stock_filter=out', false);

        // 2. DataTables AJAX JSON on /products?stock_filter=low returns only the 2 low-stock products
        $lowJson = $this->getJson(route('products.index', ['stock_filter' => 'low']), [
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $lowJson->assertOk();
        $lowNames = collect($lowJson->json('data'))->pluck('product_name')->all();
        $this->assertCount(2, $lowNames);
        $this->assertContains('SP Sắp Hết 1', $lowNames);
        $this->assertContains('SP Sắp Hết 2', $lowNames);

        // 3. DataTables AJAX JSON on /products?stock_filter=out returns only the 2 out-of-stock products
        $outJson = $this->getJson(route('products.index', ['stock_filter' => 'out']), [
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $outJson->assertOk();
        $outNames = collect($outJson->json('data'))->pluck('product_name')->all();
        $this->assertCount(2, $outNames);
        $this->assertContains('SP Hết Hàng 0', $outNames);
        $this->assertContains('SP Âm Tồn', $outNames);
    }

    private function performCompletedPurchase(Supplier $supplier, Product $product, int $qty, int $unitPriceVnd): void
    {
        Cart::instance('purchase')->destroy();
        Cart::instance('purchase')->add([
            'id' => $product->id,
            'name' => $product->product_name,
            'qty' => $qty,
            'price' => $unitPriceVnd,
            'weight' => 1,
            'options' => [
                'code' => $product->product_code,
                'unit_price' => $unitPriceVnd,
                'sub_total' => $qty * $unitPriceVnd,
                'product_discount' => 0,
                'product_discount_type' => 'fixed',
                'product_tax' => 0,
            ],
        ]);

        $this->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'reference' => 'PR',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => $qty * $unitPriceVnd,
            'paid_amount' => $qty * $unitPriceVnd,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'date' => now()->format('Y-m-d'),
            'note' => 'Nhập hàng test giá vốn bình quân',
        ])->assertRedirect(route('purchases.index'));
    }
}

<?php

namespace Tests\Feature;

use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Adjustment\Entities\Adjustment;
use Modules\People\Entities\Supplier;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\StockMovement;
use Modules\Product\Services\StockService;
use Modules\Sale\Entities\Sale;
use Modules\Setting\Entities\Setting;
use Tests\TestCase;

class StockCardAndStockServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_movements_unit_cost_is_bigint_and_product_creation_records_single_opening_movement(): void
    {
        $admin = $this->createAdminUser(['name' => 'Quản kho Minh']);
        $this->actingAs($admin);

        $database = DB::connection()->getDatabaseName();
        $dataType = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', $database)
            ->where('TABLE_NAME', 'stock_movements')
            ->where('COLUMN_NAME', 'unit_cost')
            ->value('DATA_TYPE');

        $this->assertSame('bigint', $dataType);

        // 1. Created via Product::factory() -> observer records 1 opening movement
        $factoryProduct = Product::factory()->create([
            'product_quantity' => 25,
            'product_cost' => 15000,
        ]);

        $this->assertSame(1, StockMovement::where('product_id', $factoryProduct->id)->count());
        $factoryMovement = StockMovement::where('product_id', $factoryProduct->id)->firstOrFail();
        $this->assertSame(StockMovement::TYPE_OPENING, $factoryMovement->type);
        $this->assertSame(25, $factoryMovement->quantity);
        $this->assertSame(0, $factoryMovement->quantity_before);
        $this->assertSame(25, $factoryMovement->quantity_after);
        $this->assertSame(15000, (int) $factoryMovement->unit_cost);
        $this->assertSame(
            (int) $factoryProduct->fresh()->product_quantity,
            (int) StockMovement::where('product_id', $factoryProduct->id)->sum('quantity')
        );

        // 2. Created via ProductController@store -> controller records 1 opening movement (not duplicated by observer)
        $category = Category::factory()->create();
        $this->post(route('products.store'), [
            'product_name' => 'Trà Ô Long đóng chai',
            'product_code' => 'OLONG-01',
            'category_id' => $category->id,
            'product_unit' => 'Chai',
            'product_quantity' => 40,
            'product_cost' => 8000,
            'product_price' => 15000,
        ])->assertRedirect(route('products.index'));

        $ctrlProduct = Product::where('product_code', 'OLONG-01')->firstOrFail();
        $this->assertSame(40, (int) $ctrlProduct->product_quantity);
        $this->assertSame(1, StockMovement::where('product_id', $ctrlProduct->id)->count());
        $this->assertSame(
            40,
            (int) StockMovement::where('product_id', $ctrlProduct->id)->sum('quantity')
        );
    }

    public function test_all_stock_flows_record_accurate_movements_and_keep_ledger_sum_equal_to_product_quantity(): void
    {
        $admin = $this->createAdminUser(['name' => 'Admin Kho']);
        $this->actingAs($admin);

        $supplier = Supplier::create([
            'supplier_name' => 'NCC Đồ Uống Sài Gòn',
            'supplier_email' => 'ncc@nhadom.local',
            'supplier_phone' => '0909123456',
            'city' => 'TP.HCM',
            'country' => 'Việt Nam',
            'address' => 'Quận 1',
        ]);

        // Start with 20 opening units
        $product = Product::factory()->create([
            'product_name' => 'Sữa tươi thanh trùng',
            'product_code' => 'SUA-01',
            'product_cost' => 20000,
            'product_price' => 32000,
            'product_quantity' => 20,
            'product_unit' => 'Hộp',
        ]);
        $this->assertLedgerMatchesStock($product, 20);

        // 1. Purchase (+15) -> 35
        Cart::instance('purchase')->destroy();
        Cart::instance('purchase')->add([
            'id' => $product->id,
            'name' => $product->product_name,
            'qty' => 15,
            'price' => 21000,
            'weight' => 1,
            'options' => [
                'code' => $product->product_code,
                'unit_price' => 21000,
                'sub_total' => 315000,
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
            'total_amount' => 315000,
            'paid_amount' => 315000,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'date' => now()->format('Y-m-d'),
            'note' => 'Nhập lô mới',
        ])->assertRedirect(route('purchases.index'));
        $this->assertLedgerMatchesStock($product, 35);

        // 2. Purchase Return (-5) -> 30
        Cart::instance('purchase_return')->destroy();
        Cart::instance('purchase_return')->add([
            'id' => $product->id,
            'name' => $product->product_name,
            'qty' => 5,
            'price' => 21000,
            'weight' => 1,
            'options' => [
                'code' => $product->product_code,
                'unit_price' => 21000,
                'sub_total' => 105000,
                'product_discount' => 0,
                'product_discount_type' => 'fixed',
                'product_tax' => 0,
            ],
        ]);

        $this->post(route('purchase-returns.store'), [
            'supplier_id' => $supplier->id,
            'reference' => 'PRRN',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 105000,
            'paid_amount' => 105000,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'date' => now()->format('Y-m-d'),
            'note' => 'Trả hộp móp',
        ])->assertRedirect(route('purchase-returns.index'));
        $this->assertLedgerMatchesStock($product, 30);

        // 3. POS Sale (-6) -> 24
        $saleRes = $this->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 6],
            ],
            'payment_method' => 'cash',
            'paid_amount' => 192000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);
        $this->assertLedgerMatchesStock($product, 24);

        // 4. Invoice-linked Sale Return (+2) -> 26
        $sale = Sale::with('saleDetails')->findOrFail($saleRes->json('sale_id'));
        $saleDetail = $sale->saleDetails->firstOrFail();

        $this->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $sale->id,
            'refund_method' => 'Cash',
            'reason' => 'Khách đổi ý trả bớt 2 hộp',
            'items' => [
                ['sale_detail_id' => $saleDetail->id, 'quantity' => 2],
            ],
        ])->assertStatus(201);
        $this->assertLedgerMatchesStock($product, 26);

        // 5. Adjustment store (+4 -> 30), then destroy (-4 -> 26)
        $this->post(route('adjustments.store'), [
            'reference' => 'ADJ',
            'date' => now()->format('Y-m-d'),
            'note' => 'Bù hàng khuyến mãi',
            'product_ids' => [$product->id],
            'quantities' => [4],
            'types' => ['add'],
        ])->assertRedirect(route('adjustments.index'));
        $this->assertLedgerMatchesStock($product, 30);

        $adjustment = Adjustment::latest('id')->firstOrFail();
        $this->delete(route('adjustments.destroy', $adjustment->id))
            ->assertRedirect(route('adjustments.index'));
        $this->assertLedgerMatchesStock($product, 26);

        // 6. StockService::setTo (stocktake -> 22)
        $stockService = app(StockService::class);
        $stocktakeMove = $stockService->setTo(
            product: $product,
            targetQuantity: 22,
            type: StockMovement::TYPE_STOCKTAKE,
            note: 'Kiểm kê cuối tháng',
            userId: $admin->id
        );
        $this->assertSame(-4, $stocktakeMove->quantity);
        $this->assertSame(26, $stocktakeMove->quantity_before);
        $this->assertSame(22, $stocktakeMove->quantity_after);
        $this->assertLedgerMatchesStock($product, 22);

        $recordedTypes = StockMovement::where('product_id', $product->id)
            ->pluck('type')
            ->unique()
            ->values()
            ->all();

        foreach ([
            StockMovement::TYPE_OPENING,
            StockMovement::TYPE_PURCHASE,
            StockMovement::TYPE_PURCHASE_RETURN,
            StockMovement::TYPE_SALE,
            StockMovement::TYPE_SALE_RETURN,
            StockMovement::TYPE_ADJUSTMENT,
            StockMovement::TYPE_STOCKTAKE,
        ] as $expectedType) {
            $this->assertContains($expectedType, $recordedTypes);
        }
    }

    public function test_stock_service_uses_for_update_row_lock_and_prevents_overselling_last_unit(): void
    {
        $this->actingAsAdmin();
        Setting::query()->update(['allow_negative_stock' => false]);

        $product = Product::factory()->create([
            'product_name' => 'Bánh Croissant bơ Pháp',
            'product_price' => 35000,
            'product_quantity' => 1,
        ]);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $firstSale = $this->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payment_method' => 'cash',
            'paid_amount' => 35000,
            'client_uuid' => (string) Str::uuid(),
        ]);
        $firstSale->assertStatus(201);

        $queries = collect(DB::getQueryLog())->pluck('query')->map(fn ($q) => strtolower($q));
        DB::disableQueryLog();

        $hasForUpdateLock = $queries->contains(
            fn (string $sql) => str_contains($sql, 'products') && str_contains($sql, 'for update')
        );
        $this->assertTrue($hasForUpdateLock, 'Expected SELECT ... FOR UPDATE row lock on products table.');

        // Second request attempting to buy the already-depleted unit is rejected cleanly with 422
        $secondSale = $this->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payment_method' => 'cash',
            'paid_amount' => 35000,
            'client_uuid' => (string) Str::uuid(),
        ]);
        $secondSale->assertStatus(422)->assertJsonValidationErrors(['items']);

        $this->assertLedgerMatchesStock($product, 0);
    }

    public function test_backfill_opening_command_reconciles_legacy_products_and_is_idempotent(): void
    {
        $this->seedBaselineData();
        $category = Category::factory()->create();

        // Simulate legacy product inserted directly into DB before T16 without stock_movements
        $legacyId = DB::table('products')->insertGetId([
            'category_id' => $category->id,
            'product_name' => 'Cà phê rang xay cũ',
            'product_code' => 'LEGACY-CF-99',
            'product_barcode_symbology' => 'C128',
            'product_quantity' => 37,
            'product_cost' => 95000 * 100,
            'product_price' => 145000 * 100,
            'product_unit' => 'Gói',
            'product_stock_alert' => 5,
            'created_at' => now()->subDays(10),
            'updated_at' => now()->subDays(10),
        ]);

        // Also simulate a product that had -3 sale movement recorded before opening backfill (current stock = 17, missing +20 opening)
        $partialId = DB::table('products')->insertGetId([
            'category_id' => $category->id,
            'product_name' => 'Trà sen túi lọc',
            'product_code' => 'LEGACY-TRA-88',
            'product_barcode_symbology' => 'C128',
            'product_quantity' => 17,
            'product_cost' => 30000 * 100,
            'product_price' => 55000 * 100,
            'product_unit' => 'Hộp',
            'product_stock_alert' => 3,
            'created_at' => now()->subDays(5),
            'updated_at' => now(),
        ]);

        StockMovement::create([
            'product_id' => $partialId,
            'type' => StockMovement::TYPE_SALE,
            'quantity' => -3,
            'quantity_before' => 20,
            'quantity_after' => 17,
            'unit_cost' => 30000 * 100,
            'note' => 'Đơn bán trước backfill',
            'created_at' => now()->subDay(),
        ]);

        Artisan::call('stock:backfill-opening');

        $this->assertSame(37, (int) StockMovement::where('product_id', $legacyId)->sum('quantity'));
        $this->assertSame(1, StockMovement::where('product_id', $legacyId)->count());

        $this->assertSame(17, (int) StockMovement::where('product_id', $partialId)->sum('quantity'));
        $this->assertSame(2, StockMovement::where('product_id', $partialId)->count());

        $countAfterFirstRun = StockMovement::count();

        // Second and third runs must be 100% idempotent
        Artisan::call('stock:backfill-opening');
        Artisan::call('stock:backfill-opening');

        $this->assertSame($countAfterFirstRun, StockMovement::count());
    }

    public function test_stock_card_page_enforces_permission_and_supports_vietnamese_display_and_filters(): void
    {
        $product = Product::factory()->create([
            'product_name' => 'Nước ép cam tươi',
            'product_code' => 'CAM-01',
            'product_quantity' => 12,
            'product_unit' => 'Chai',
        ]);

        // Cashier lacks access_products -> 403
        $this->actingAsCashier();
        $this->get(route('products.stock-card', $product->id))->assertStatus(403);
        $this->get(route('products.stock-card.index'))->assertStatus(403);

        // Admin can view and filter stock card
        $admin = $this->createAdminUser(['name' => 'Chị Mai Quản Lý']);
        $this->actingAs($admin);

        app(StockService::class)->move(
            product: $product,
            quantityDelta: -2,
            type: StockMovement::TYPE_SALE,
            note: 'Bán lẻ tại quầy',
            userId: $admin->id
        );

        $this->get(route('products.stock-card', $product->id))
            ->assertOk()
            ->assertSee('Thẻ kho')
            ->assertSee('Nước ép cam tươi')
            ->assertSee('Tồn đầu kỳ')
            ->assertSee('Bán hàng')
            ->assertSee('Bán lẻ tại quầy')
            ->assertSee('Chị Mai Quản Lý');

        // Filter by type=sale -> shows Bán lẻ tại quầy, hides Tồn kho đầu kỳ note
        $this->get(route('products.stock-card', ['product' => $product->id, 'type' => 'sale']))
            ->assertOk()
            ->assertSee('Bán lẻ tại quầy')
            ->assertDontSee('Tồn kho đầu kỳ');
    }

    private function assertLedgerMatchesStock(Product $product, int $expectedQuantity): void
    {
        $freshQty = (int) $product->fresh()->product_quantity;
        $ledgerSum = (int) StockMovement::where('product_id', $product->id)->sum('quantity');

        $this->assertSame($expectedQuantity, $freshQty);
        $this->assertSame($freshQty, $ledgerSum);
    }
}

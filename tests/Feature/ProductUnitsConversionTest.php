<?php

namespace Tests\Feature;

use App\Http\Livewire\ProductCart;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\People\Entities\Supplier;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\Product\Entities\StockMovement;
use Modules\Product\Support\StockUnitFormatter;
use Modules\Purchase\Entities\Purchase;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Services\PosCatalogService;
use Tests\TestCase;

class ProductUnitsConversionTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_units_price_is_bigint_and_form_manages_conversion_units_and_validates_barcodes(): void
    {
        $this->actingAsAdmin();

        $database = DB::connection()->getDatabaseName();
        $dataType = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', $database)
            ->where('TABLE_NAME', 'product_units')
            ->where('COLUMN_NAME', 'price')
            ->value('DATA_TYPE');
        $this->assertSame('bigint', $dataType);

        $category = Category::factory()->create();

        $this->post(route('products.store'), [
            'product_name' => 'Bia Sài Gòn Lager',
            'product_code' => 'BIA-SG-01',
            'product_barcode' => '8930000000001',
            'category_id' => $category->id,
            'product_unit' => 'Lon',
            'product_quantity' => 71,
            'product_cost' => 9500,
            'product_price' => 12000,
            'units_submitted' => 1,
            'units' => [
                [
                    'is_base' => 1,
                    'unit_name' => 'Lon',
                    'ratio' => 1,
                    'price' => 12000,
                    'barcode' => '8930000000001',
                    'is_default_sale' => 1,
                    'is_default_purchase' => 0,
                ],
                [
                    'unit_name' => 'Lốc',
                    'ratio' => 6,
                    'price' => 70000,
                    'barcode' => '8930000000006',
                    'is_default_sale' => 0,
                    'is_default_purchase' => 0,
                ],
                [
                    'unit_name' => 'Thùng',
                    'ratio' => 24,
                    'price' => 265000,
                    'barcode' => '8930000000024',
                    'is_default_sale' => 0,
                    'is_default_purchase' => 1,
                ],
            ],
        ])->assertRedirect(route('products.index'));

        $product = Product::with('units')->where('product_code', 'BIA-SG-01')->firstOrFail();
        $this->assertCount(3, $product->units);
        $this->assertSame('2 thùng 3 lốc 5 lon', $product->formatted_stock);

        $thung = $product->units->firstWhere('ratio', 24);
        $this->assertNotNull($thung);
        $this->assertSame('Thùng', $thung->unit_name);
        $this->assertSame(265000, (int) $thung->price);
        $this->assertTrue($thung->is_default_purchase);
        $this->assertDatabaseHas('product_units', [
            'id' => $thung->id,
            'price' => 26500000,
            'barcode' => '8930000000024',
        ]);

        // Show page & stock card display mixed formatted stock
        $this->get(route('products.show', $product->id))
            ->assertOk()
            ->assertSee('2 thùng 3 lốc 5 lon');

        $this->get(route('products.stock-card', $product->id))
            ->assertOk()
            ->assertSee('2 thùng 3 lốc 5 lon');

        // Duplicate barcode on another product must fail with 422
        $dupRes = $this->from(route('products.create'))->post(route('products.store'), [
            'product_name' => 'Nước ngọt trùng mã',
            'product_code' => 'DUP-01',
            'category_id' => $category->id,
            'product_unit' => 'Lon',
            'product_cost' => 5000,
            'product_price' => 8000,
            'units_submitted' => 1,
            'units' => [
                ['is_base' => 1, 'unit_name' => 'Lon', 'ratio' => 1, 'price' => 8000],
                ['unit_name' => 'Thùng', 'ratio' => 24, 'price' => 180000, 'barcode' => '8930000000024'],
            ],
        ]);
        $dupRes->assertRedirect(route('products.create'));
        $dupRes->assertSessionHasErrors(['units.1.barcode']);

        // ratio < 1 must fail validation
        $badRatioRes = $this->from(route('products.create'))->post(route('products.store'), [
            'product_name' => 'Sai hệ số',
            'product_code' => 'BAD-RATIO',
            'category_id' => $category->id,
            'product_unit' => 'Lon',
            'product_cost' => 5000,
            'product_price' => 8000,
            'units_submitted' => 1,
            'units' => [
                ['unit_name' => 'Thùng', 'ratio' => 0, 'price' => 180000],
            ],
        ]);
        $badRatioRes->assertSessionHasErrors(['units.0.ratio']);
    }

    public function test_stock_unit_formatter_handles_mixed_zero_negative_and_single_unit_quantities(): void
    {
        $units = [
            ['unit_name' => 'Lon', 'ratio' => 1],
            ['unit_name' => 'Lốc', 'ratio' => 6],
            ['unit_name' => 'Thùng', 'ratio' => 24],
        ];

        $this->assertSame('2 thùng 3 lốc 5 lon', StockUnitFormatter::format(71, $units, 'Lon'));
        $this->assertSame('2 thùng', StockUnitFormatter::format(48, $units, 'Lon'));
        $this->assertSame('1 lốc 2 lon', StockUnitFormatter::format(8, $units, 'Lon'));
        $this->assertSame('0 lon', StockUnitFormatter::format(0, $units, 'Lon'));
        $this->assertSame('-1 thùng 1 lon', StockUnitFormatter::format(-25, $units, 'Lon'));
        $this->assertSame('15 lon', StockUnitFormatter::format(15, [['unit_name' => 'Lon', 'ratio' => 1]], 'Lon'));
    }

    public function test_pos_sale_purchase_and_return_by_carton_apply_exact_unit_ratio_through_stock_service(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        $product = Product::factory()->create([
            'product_name' => 'Nước tăng lực Redbull',
            'product_code' => 'REDBULL-01',
            'product_barcode' => '8931110000001',
            'product_unit' => 'Lon',
            'product_cost' => 9000,
            'product_price' => 13000,
            'product_quantity' => 50,
        ]);

        $locUnit = ProductUnit::create([
            'product_id' => $product->id,
            'unit_name' => 'Lốc',
            'ratio' => 6,
            'price' => 75000,
            'barcode' => '8931110000006',
        ]);

        $thungUnit = ProductUnit::create([
            'product_id' => $product->id,
            'unit_name' => 'Thùng',
            'ratio' => 24,
            'price' => 280000,
            'barcode' => '8931110000024',
            'is_default_purchase' => true,
        ]);

        $lonUnit = $product->units()->where('ratio', 1)->firstOrFail();

        PosCatalogService::clearAllCache();
        $catalogRes = $this->getJson(route('app.pos.products'))->assertOk();
        $catalogProduct = collect($catalogRes->json('data'))->firstWhere('id', $product->id);
        $this->assertNotNull($catalogProduct);
        $this->assertCount(3, $catalogProduct['units']);
        $this->assertSame('2 thùng 2 lon', $catalogProduct['formatted_stock']);

        // 1. Sell 1 Thùng (24) + 2 Lon (2) in one POS checkout -> total 280,000 + 26,000 = 306,000; stock 50 - 26 = 24
        $checkoutRes = $this->postJson(route('app.pos.checkout'), [
            'items' => [
                [
                    'product_id' => $product->id,
                    'product_unit_id' => $thungUnit->id,
                    'quantity' => 1,
                ],
                [
                    'product_id' => $product->id,
                    'product_unit_id' => $lonUnit->id,
                    'quantity' => 2,
                ],
            ],
            'payment_method' => 'cash',
            'paid_amount' => 306000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201)->assertJson([
            'total' => 306000,
            'change' => 0,
        ]);

        $this->assertSame(24, (int) $product->fresh()->product_quantity);
        $this->assertSame(24, (int) StockMovement::where('product_id', $product->id)->sum('quantity'));

        $sale = Sale::with('saleDetails')->findOrFail($checkoutRes->json('sale_id'));
        $thungDetail = $sale->saleDetails->firstWhere('product_unit_id', $thungUnit->id);
        $this->assertNotNull($thungDetail);
        $this->assertSame('Thùng', $thungDetail->unit_name);
        $this->assertSame(24, (int) $thungDetail->unit_ratio);
        $this->assertSame(1, (int) $thungDetail->quantity);
        $this->assertSame(280000, (int) $thungDetail->unit_price);

        // Receipt shows explicit unit names ("1 Thùng", "2 Lon")
        $this->get(route('sales.receipt', ['sale' => $sale->id, 'size' => 'k80']))
            ->assertOk()
            ->assertSee('1 Thùng')
            ->assertSee('2 Lon');

        // Verify -24 StockMovement was recorded for the carton line
        $this->assertTrue(
            StockMovement::where('product_id', $product->id)
                ->where('type', StockMovement::TYPE_SALE)
                ->where('quantity', -24)
                ->exists()
        );

        // 2. Return 1 Thùng from that invoice -> restores +24 base units -> stock 24 + 24 = 48
        $this->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $sale->id,
            'refund_method' => 'Cash',
            'reason' => 'Khách trả lại nguyên 1 thùng',
            'items' => [
                ['sale_detail_id' => $thungDetail->id, 'quantity' => 1],
            ],
        ])->assertStatus(201)->assertJson([
            'total_refund' => 280000,
        ]);

        $this->assertSame(48, (int) $product->fresh()->product_quantity);
        $this->assertSame(48, (int) StockMovement::where('product_id', $product->id)->sum('quantity'));

        // 3. Purchase 2 Thùng (ratio = 24) via Livewire ProductCart + PurchaseController -> stock +48 -> 96
        $supplier = Supplier::create([
            'supplier_name' => 'Đại lý Redbull Miền Nam',
            'supplier_email' => 'redbull@nhadom.local',
            'supplier_phone' => '0909888777',
            'city' => 'TP.HCM',
            'country' => 'Việt Nam',
            'address' => 'Quận 3',
        ]);

        Cart::instance('purchase')->destroy();
        $cartComponent = Livewire::test(ProductCart::class, ['cartInstance' => 'purchase'])
            ->call('productSelected', ['id' => $product->id]);

        $firstRowId = Cart::instance('purchase')->content()->first()->rowId;
        $cartComponent->call('changeUnit', $firstRowId, $thungUnit->id);
        $updatedRowId = Cart::instance('purchase')->content()->first()->rowId;
        $cartComponent->call('increment', $updatedRowId, $product->id);

        $cartTotal = (int) round((float) Cart::instance('purchase')->total());
        $this->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'reference' => 'PR',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => $cartTotal,
            'paid_amount' => $cartTotal,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'date' => now()->format('Y-m-d'),
            'note' => 'Nhập 2 thùng Redbull',
        ])->assertRedirect(route('purchases.index'));

        $this->assertSame(96, (int) $product->fresh()->product_quantity);
        $this->assertSame(96, (int) StockMovement::where('product_id', $product->id)->sum('quantity'));

        $purchase = Purchase::with('purchaseDetails')->latest('id')->firstOrFail();
        $pDetail = $purchase->purchaseDetails->firstOrFail();
        $this->assertSame('Thùng', $pDetail->unit_name);
        $this->assertSame(24, (int) $pDetail->unit_ratio);
        $this->assertSame(2, (int) $pDetail->quantity);
        $this->assertNotNull($locUnit->id);
    }
}

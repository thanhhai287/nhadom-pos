<?php

namespace Tests\Feature;

use App\Http\Livewire\ProductCart;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\People\Entities\Supplier;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductVariant;
use Modules\Product\Entities\StockMovement;
use Modules\Product\Services\ProductVariantService;
use Modules\Product\Services\StockService;
use Modules\Purchase\Entities\Purchase;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Services\PosCatalogService;
use Tests\TestCase;

class ProductVariantsTest extends TestCase
{
    use RefreshDatabase;

    public function test_variant_monetary_columns_are_bigint_and_product_form_creates_combinations_and_syncs_parent_stock(): void
    {
        $this->actingAsAdmin();

        $database = DB::connection()->getDatabaseName();
        foreach (['price', 'cost'] as $col) {
            $dataType = DB::table('information_schema.COLUMNS')
                ->where('TABLE_SCHEMA', $database)
                ->where('TABLE_NAME', 'product_variants')
                ->where('COLUMN_NAME', $col)
                ->value('DATA_TYPE');
            $this->assertSame('bigint', $dataType, "Expected product_variants.{$col} to be bigint");
        }

        // Cartesian generator service check: 2 colors × 2 sizes = 4 combinations
        $combos = app(ProductVariantService::class)->generateCombinations([
            ['name' => 'Màu sắc', 'values' => 'Đỏ, Xanh'],
            ['name' => 'Size', 'values' => ['M', 'XL']],
        ]);
        $this->assertCount(4, $combos);
        $this->assertSame('Đỏ / M', $combos[0]['variant_label']);
        $this->assertSame(['Màu sắc' => 'Đỏ', 'Size' => 'XL'], $combos[1]['attributes']);

        $category = Category::factory()->create(['category_name' => 'Thời trang']);

        $this->post(route('products.store'), [
            'product_name' => 'Áo thun Polo Cotton',
            'product_code' => 'POLO-01',
            'category_id' => $category->id,
            'product_unit' => 'Áo',
            'product_cost' => 110000,
            'product_price' => 195000,
            'variants_submitted' => 1,
            'has_variants' => 1,
            'variant_attributes' => [
                ['name' => 'Màu sắc', 'values' => 'Đỏ, Xanh'],
                ['name' => 'Size', 'values' => 'M, XL'],
            ],
            'variants' => [
                [
                    'variant_label' => 'Đỏ / M',
                    'sku' => 'POLO-01-DO-M',
                    'barcode' => '8937770001',
                    'attributes' => ['Màu sắc' => 'Đỏ', 'Size' => 'M'],
                    'cost' => 110000,
                    'price' => 195000,
                    'quantity' => 10,
                    'is_active' => 1,
                ],
                [
                    'variant_label' => 'Đỏ / XL',
                    'sku' => 'POLO-01-DO-XL',
                    'barcode' => '8937770002',
                    'attributes' => ['Màu sắc' => 'Đỏ', 'Size' => 'XL'],
                    'cost' => 115000,
                    'price' => 210000,
                    'quantity' => 8,
                    'is_active' => 1,
                ],
                [
                    'variant_label' => 'Xanh / M',
                    'sku' => 'POLO-01-XANH-M',
                    'barcode' => '8937770003',
                    'attributes' => ['Màu sắc' => 'Xanh', 'Size' => 'M'],
                    'cost' => 110000,
                    'price' => 195000,
                    'quantity' => 12,
                    'is_active' => 1,
                ],
                [
                    'variant_label' => 'Xanh / XL',
                    'sku' => 'POLO-01-XANH-XL',
                    'barcode' => '8937770004',
                    'attributes' => ['Màu sắc' => 'Xanh', 'Size' => 'XL'],
                    'cost' => 115000,
                    'price' => 210000,
                    'quantity' => 5,
                    'is_active' => 0, // inactive variant
                ],
            ],
        ])->assertRedirect(route('products.index'));

        $product = Product::with(['productAttributes.values', 'variants'])
            ->where('product_code', 'POLO-01')
            ->firstOrFail();

        $this->assertCount(2, $product->productAttributes);
        $this->assertCount(4, $product->variants);

        // Parent product_quantity === SUM(variants.quantity) === 10 + 8 + 12 + 5 = 35
        $this->assertSame(35, (int) $product->product_quantity);
        $this->assertSame(35, (int) $product->variants->sum('quantity'));
        $this->assertSame(35, (int) StockMovement::where('product_id', $product->id)->sum('quantity'));

        $doXl = $product->variants->firstWhere('sku', 'POLO-01-DO-XL');
        $this->assertNotNull($doXl);
        $this->assertSame(210000, (int) $doXl->price);
        $this->assertSame(8, (int) StockMovement::where('variant_id', $doXl->id)->sum('quantity'));
        $this->assertDatabaseHas('product_variants', [
            'id' => $doXl->id,
            'price' => 21000000,
            'cost' => 11500000,
        ]);

        // Duplicate SKU on another product must fail validation
        $dupSkuRes = $this->from(route('products.create'))->post(route('products.store'), [
            'product_name' => 'Áo sơ mi trùng SKU',
            'product_code' => 'SOMI-DUP',
            'category_id' => $category->id,
            'product_cost' => 100000,
            'product_price' => 180000,
            'variants_submitted' => 1,
            'has_variants' => 1,
            'variants' => [
                [
                    'variant_label' => 'Trắng / M',
                    'sku' => 'POLO-01-DO-XL',
                    'cost' => 100000,
                    'price' => 180000,
                    'quantity' => 3,
                    'is_active' => 1,
                ],
            ],
        ]);
        $dupSkuRes->assertSessionHasErrors(['variants.0.sku']);

        // POS catalog returns ONLY active variants (3 active out of 4)
        PosCatalogService::clearAllCache();
        $catalogRes = $this->getJson(route('app.pos.products'))->assertOk();
        $catalogItem = collect($catalogRes->json('data'))->firstWhere('id', $product->id);
        $this->assertTrue($catalogItem['has_variants']);
        $this->assertCount(3, $catalogItem['variants']);
    }

    public function test_pos_sale_purchase_and_return_by_variant_enforce_variant_selection_and_keep_stock_invariants(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        $category = Category::factory()->create();
        $this->post(route('products.store'), [
            'product_name' => 'Áo khoác Hoodie',
            'product_code' => 'HOODIE-01',
            'category_id' => $category->id,
            'product_unit' => 'Áo',
            'product_cost' => 180000,
            'product_price' => 320000,
            'variants_submitted' => 1,
            'has_variants' => 1,
            'variant_attributes' => [
                ['name' => 'Màu sắc', 'values' => 'Đen, Kem'],
                ['name' => 'Size', 'values' => 'L'],
            ],
            'variants' => [
                [
                    'variant_label' => 'Đen / L',
                    'sku' => 'HOODIE-DEN-L',
                    'barcode' => '8938881111',
                    'attributes' => ['Màu sắc' => 'Đen', 'Size' => 'L'],
                    'cost' => 180000,
                    'price' => 320000,
                    'quantity' => 10,
                    'is_active' => 1,
                ],
                [
                    'variant_label' => 'Kem / L',
                    'sku' => 'HOODIE-KEM-L',
                    'barcode' => '8938882222',
                    'attributes' => ['Màu sắc' => 'Kem', 'Size' => 'L'],
                    'cost' => 185000,
                    'price' => 340000,
                    'quantity' => 6,
                    'is_active' => 1,
                ],
            ],
        ])->assertRedirect(route('products.index'));

        $product = Product::with('variants')->where('product_code', 'HOODIE-01')->firstOrFail();
        $denVariant = $product->variants->firstWhere('sku', 'HOODIE-DEN-L');
        $kemVariant = $product->variants->firstWhere('sku', 'HOODIE-KEM-L');

        // 1. Attempting POS checkout without variant_id returns 422 Vietnamese message
        $missingVariantRes = $this->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
            'payment_method' => 'cash',
            'paid_amount' => 400000,
            'client_uuid' => (string) Str::uuid(),
        ]);
        $missingVariantRes->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.variant_id']);

        // Calling StockService::move directly without variantId also throws 422 ValidationException
        $thrown = false;
        try {
            app(StockService::class)->move($product, -1, StockMovement::TYPE_SALE);
        } catch (ValidationException $e) {
            $thrown = isset($e->errors()['variant_id']);
        }
        $this->assertTrue($thrown, 'Expected StockService::move without variantId on variant product to throw ValidationException');

        // 2. POS checkout selling 2 × Đen/L (320k) + 1 × Kem/L (340k) = 980,000
        $saleRes = $this->postJson(route('app.pos.checkout'), [
            'items' => [
                [
                    'product_id' => $product->id,
                    'variant_id' => $denVariant->id,
                    'quantity' => 2,
                ],
                [
                    'product_id' => $product->id,
                    'variant_id' => $kemVariant->id,
                    'quantity' => 1,
                ],
            ],
            'payment_method' => 'cash',
            'paid_amount' => 1000000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201)->assertJson([
            'total' => 980000,
            'change' => 20000,
        ]);

        // Đen/L: 10 - 2 = 8; Kem/L: 6 - 1 = 5; Parent total: 16 - 3 = 13
        $this->assertSame(8, (int) $denVariant->fresh()->quantity);
        $this->assertSame(5, (int) $kemVariant->fresh()->quantity);
        $this->assertSame(13, (int) $product->fresh()->product_quantity);
        $this->assertVariantAndParentLedgerInvariants($product);

        $sale = Sale::with('saleDetails')->findOrFail($saleRes->json('sale_id'));
        $denDetail = $sale->saleDetails->firstWhere('variant_id', $denVariant->id);
        $this->assertNotNull($denDetail);
        $this->assertSame('Đen / L', $denDetail->variant_label);
        $this->assertSame('HOODIE-DEN-L', $denDetail->product_code);

        // Receipt K80 and A4 render variant_label
        $this->get(route('sales.receipt', ['sale' => $sale->id, 'size' => 'k80']))
            ->assertOk()
            ->assertSee('Đen / L')
            ->assertSee('Kem / L');

        $this->get(route('sales.receipt', ['sale' => $sale->id, 'size' => 'a4']))
            ->assertOk()
            ->assertSee('Đen / L');

        // 3. Return 1 × Đen/L from that invoice -> Đen/L becomes 8 + 1 = 9, Parent becomes 14
        $this->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $sale->id,
            'refund_method' => 'Cash',
            'reason' => 'Khách đổi size nên trả lại 1 áo Đen/L',
            'items' => [
                ['sale_detail_id' => $denDetail->id, 'quantity' => 1],
            ],
        ])->assertStatus(201)->assertJson([
            'total_refund' => 320000,
        ]);

        $this->assertSame(9, (int) $denVariant->fresh()->quantity);
        $this->assertSame(5, (int) $kemVariant->fresh()->quantity);
        $this->assertSame(14, (int) $product->fresh()->product_quantity);
        $this->assertVariantAndParentLedgerInvariants($product);

        // 4. Purchase 4 × Kem/L via Livewire ProductCart + PurchaseController -> Kem/L becomes 5 + 4 = 9, Parent becomes 18
        $supplier = Supplier::create([
            'supplier_name' => 'Xưởng May Sài Gòn',
            'supplier_email' => 'xuongmay@nhadom.local',
            'supplier_phone' => '0909333444',
            'city' => 'TP.HCM',
            'country' => 'Việt Nam',
            'address' => 'Tân Bình',
        ]);

        Cart::instance('purchase')->destroy();
        $cartLivewire = Livewire::test(ProductCart::class, ['cartInstance' => 'purchase'])
            ->call('productSelected', ['id' => $product->id]);

        $rowId = Cart::instance('purchase')->content()->first()->rowId;
        $cartLivewire->call('changeVariant', $rowId, $kemVariant->id);
        $rowIdAfter = Cart::instance('purchase')->content()->first()->rowId;
        $cartLivewire
            ->set("quantity.{$rowIdAfter}", 4)
            ->call('updateQuantity', $rowIdAfter, $product->id);

        $purchaseTotal = (int) round((float) Cart::instance('purchase')->total());
        $this->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'reference' => 'PR',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => $purchaseTotal,
            'paid_amount' => $purchaseTotal,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'date' => now()->format('Y-m-d'),
            'note' => 'Nhập bổ sung Hoodie Kem L',
        ])->assertRedirect(route('purchases.index'));

        $this->assertSame(9, (int) $denVariant->fresh()->quantity);
        $this->assertSame(9, (int) $kemVariant->fresh()->quantity);
        $this->assertSame(18, (int) $product->fresh()->product_quantity);
        $this->assertVariantAndParentLedgerInvariants($product);

        $purchase = Purchase::with('purchaseDetails')->latest('id')->firstOrFail();
        $pDetail = $purchase->purchaseDetails->firstOrFail();
        $this->assertSame($kemVariant->id, (int) $pDetail->variant_id);
        $this->assertSame('Kem / L', $pDetail->variant_label);

        // Stock card page shows variant breakdown and filters by variant_id
        $this->get(route('products.stock-card', ['product' => $product->id, 'variant_id' => $kemVariant->id]))
            ->assertOk()
            ->assertSee('Kem / L')
            ->assertSee('Nhập bổ sung Hoodie Kem L');
    }

    private function assertVariantAndParentLedgerInvariants(Product $product): void
    {
        $freshProduct = $product->fresh(['variants']);
        $variantsSum = 0;

        foreach ($freshProduct->variants as $variant) {
            /** @var ProductVariant $variant */
            $vLedger = (int) StockMovement::where('product_id', $freshProduct->id)
                ->where('variant_id', $variant->id)
                ->sum('quantity');

            $this->assertSame(
                (int) $variant->quantity,
                $vLedger,
                "Expected variant {$variant->variant_label} ledger sum ({$vLedger}) to match quantity ({$variant->quantity})"
            );
            $variantsSum += (int) $variant->quantity;
        }

        $totalProductLedger = (int) StockMovement::where('product_id', $freshProduct->id)->sum('quantity');
        $this->assertSame($variantsSum, (int) $freshProduct->product_quantity);
        $this->assertSame((int) $freshProduct->product_quantity, $totalProductLedger);
    }
}

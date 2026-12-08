<?php

namespace Tests\Feature\Fixes;

use App\Http\Livewire\ProductCart;
use App\Http\Livewire\SearchProduct;
use App\Models\User;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Adjustment\Entities\Stocktake;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Supplier;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductVariant;
use Modules\Product\Entities\StockMovement;
use Modules\Product\Exports\ProductsExport;
use Modules\Product\Services\StockService;
use Modules\Purchase\Entities\Purchase;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\Sale\Entities\Sale;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnPayment;
use Modules\Setting\Entities\Setting;
use Tests\TestCase;

class InventoryFixesTest extends TestCase
{
    use RefreshDatabase;

    // ---------------------------------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------------------------------

    private function userWithPermissions(array $permissions): User
    {
        $this->seedBaselineData();

        $user = User::factory()->create(['is_active' => 1]);
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function makeCustomer(array $attributes = []): Customer
    {
        return Customer::create(array_merge([
            'customer_name' => 'Khách hàng ' . Str::random(5),
            'customer_phone' => '09' . random_int(10000000, 99999999),
        ], $attributes));
    }

    private function makeSupplier(): Supplier
    {
        return Supplier::create([
            'supplier_name' => 'Nhà cung cấp ' . Str::random(4),
            'supplier_email' => Str::random(6) . '@ncc.local',
            'supplier_phone' => '0909' . random_int(100000, 999999),
            'city' => 'TP.HCM',
            'country' => 'Việt Nam',
            'address' => 'Quận 1',
        ]);
    }

    private function disallowNegativeStock(): void
    {
        Setting::query()->update(['allow_negative_stock' => false]);
        Cache::forget('settings');
    }

    private function fillCart(string $instance, Product $product, int $qty, int $unitPriceVnd, array $extraOptions = []): void
    {
        Cart::instance($instance)->destroy();
        Cart::instance($instance)->add([
            'id' => $product->id,
            'name' => $product->product_name,
            'qty' => $qty,
            'price' => $unitPriceVnd,
            'weight' => 1,
            'options' => array_merge([
                'code' => $product->product_code,
                'unit_price' => $unitPriceVnd,
                'sub_total' => $qty * $unitPriceVnd,
                'product_discount' => 0,
                'product_discount_type' => 'fixed',
                'product_tax' => 0,
                'stock' => (int) $product->product_quantity,
                'unit' => $product->product_unit,
            ], $extraOptions),
        ]);
    }

    private function documentPayload(Supplier $supplier, int $totalVnd, string $status, int $paidVnd = 0): array
    {
        return [
            'supplier_id' => $supplier->id,
            'reference' => 'PR',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => $totalVnd,
            'paid_amount' => $paidVnd,
            'status' => $status,
            'payment_method' => 'Cash',
            'date' => now()->format('Y-m-d'),
            'note' => 'Kiểm thử',
        ];
    }

    private function createVariantProduct(string $code, int $variantQty): array
    {
        $category = Category::factory()->create();

        $this->post(route('products.store'), [
            'product_name' => 'Áo biến thể ' . $code,
            'product_code' => $code,
            'category_id' => $category->id,
            'product_unit' => 'Áo',
            'product_cost' => 100000,
            'product_price' => 200000,
            'variants_submitted' => 1,
            'has_variants' => 1,
            'variant_attributes' => [['name' => 'Size', 'values' => 'M']],
            'variants' => [[
                'variant_label' => 'M',
                'sku' => $code . '-M',
                'attributes' => ['Size' => 'M'],
                'cost' => 100000,
                'price' => 200000,
                'quantity' => $variantQty,
                'is_active' => 1,
            ]],
        ])->assertRedirect(route('products.index'));

        $product = Product::where('product_code', $code)->firstOrFail();
        $variant = ProductVariant::where('product_id', $product->id)->firstOrFail();

        return [$product, $variant, $category];
    }

    // ---------------------------------------------------------------------------------------------
    // 1, 2, 8. Sale returns: legacy routes, refund waterfall, deletion and manual payments
    // ---------------------------------------------------------------------------------------------

    public function test_legacy_sale_return_create_update_routes_that_trusted_client_money_are_removed(): void
    {
        $this->actingAsAdmin();

        $this->post('/sale-returns', ['total_amount' => 999999, 'paid_amount' => 999999])->assertStatus(405);
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('sale-returns.store'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('sale-returns.edit'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('sale-returns.update'));
        $this->assertSame(0, SaleReturn::count());
    }

    public function test_return_on_credit_sale_reduces_debt_first_then_refunds_cash_capped_at_amount_paid(): void
    {
        $this->actingAsAdmin();
        $customer = $this->makeCustomer();
        $product = Product::factory()->create(['product_price' => 100000, 'product_quantity' => 10]);

        // 200,000 sale: 50,000 paid, 150,000 owed.
        $saleId = $this->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'customer_id' => $customer->id,
            'payments' => [['method' => 'cash', 'amount' => 50000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201)->json('sale_id');
        $sale = Sale::with('saleDetails')->findOrFail($saleId);
        $detailId = $sale->saleDetails->first()->id;
        $this->assertSame(150000, (int) $sale->due_amount);

        // Return 1 unit (100,000): fully absorbed by the debt, no money leaves the shop.
        $this->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $sale->id,
            'items' => [['sale_detail_id' => $detailId, 'quantity' => 1]],
            'refund_method' => 'Bank Transfer',
            'reason' => 'Trả 1 cái',
        ])->assertStatus(201)->assertJson([
            'total_refund' => 100000,
            'due_reduction' => 100000,
            'cash_refund' => 0,
        ]);

        $sale->refresh();
        $this->assertSame(50000, (int) $sale->due_amount);
        $this->assertSame('Partial', $sale->payment_status);

        // "Debt Credit" cannot be used when part of the refund would have to be paid out in money.
        $this->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $sale->id,
            'items' => [['sale_detail_id' => $detailId, 'quantity' => 1]],
            'refund_method' => 'Debt Credit',
            'reason' => 'Trừ nợ',
        ])->assertStatus(422);

        // Return the last unit (100,000): 50,000 clears the debt, cash refund capped at the 50,000 actually paid.
        $this->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $sale->id,
            'items' => [['sale_detail_id' => $detailId, 'quantity' => 1]],
            'refund_method' => 'Bank Transfer',
            'reason' => 'Trả nốt',
        ])->assertStatus(201)->assertJson([
            'total_refund' => 100000,
            'due_reduction' => 50000,
            'cash_refund' => 50000,
        ]);

        $sale->refresh();
        $this->assertSame(0, (int) $sale->due_amount);
        $this->assertSame('Paid', $sale->payment_status);
        $this->assertSame(50000, (int) round(SaleReturnPayment::query()->get()->sum('amount')));
        $this->assertSame(10, (int) $product->fresh()->product_quantity);
    }

    public function test_return_restores_redeemed_points_and_only_refunds_the_money_part_in_cash(): void
    {
        $this->actingAsAdmin();
        $customer = $this->makeCustomer(['points' => 50]);
        $product = Product::factory()->create(['product_price' => 100000, 'product_quantity' => 10]);

        // 100,000 = 20 points (20,000) + 80,000 cash.
        $saleId = $this->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'customer_id' => $customer->id,
            'payments' => [
                ['method' => 'points', 'amount' => 20000],
                ['method' => 'cash', 'amount' => 80000],
            ],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201)->json('sale_id');
        $sale = Sale::with('saleDetails')->findOrFail($saleId);
        $this->assertSame(20, (int) $sale->points_redeemed);

        $res = $this->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $sale->id,
            'items' => [['sale_detail_id' => $sale->saleDetails->first()->id, 'quantity' => 1]],
            'refund_method' => 'Cash',
            'reason' => 'Hàng lỗi',
        ])->assertStatus(201)->assertJson([
            'total_refund' => 100000,
            'due_reduction' => 0,
            'points_restored' => 20,
            'points_restored_amount' => 20000,
            'cash_refund' => 80000,
        ]);

        $this->assertDatabaseHas('loyalty_transactions', [
            'customer_id' => $customer->id,
            'type' => 'return_restore',
            'points' => 20,
            'reference_type' => SaleReturn::class,
            'reference_id' => $res->json('sale_return_id'),
        ]);

        // Full return: redeemed points come back and the points earned on the sale are taken back.
        $this->assertSame(50, (int) $customer->fresh()->points);
    }

    public function test_completed_sale_return_cannot_be_deleted_and_invoice_return_refunds_cannot_be_edited_manually(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->create(['product_price' => 100000, 'product_quantity' => 10]);

        $saleId = $this->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201)->json('sale_id');
        $sale = Sale::with('saleDetails')->findOrFail($saleId);

        $returnId = $this->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $sale->id,
            'items' => [['sale_detail_id' => $sale->saleDetails->first()->id, 'quantity' => 1]],
            'refund_method' => 'Cash',
            'reason' => 'Đổi ý',
        ])->assertStatus(201)->json('sale_return_id');
        $this->assertSame(10, (int) $product->fresh()->product_quantity);

        $this->delete(route('sale-returns.destroy', $returnId))->assertRedirect();
        $this->assertNotNull(SaleReturn::find($returnId), 'A completed return (stock + refund posted) must not be deleted.');
        $this->assertSame(10, (int) $product->fresh()->product_quantity);

        $paymentsBefore = SaleReturnPayment::count();
        $this->post(route('sale-return-payments.store'), [
            'date' => now()->format('Y-m-d'),
            'reference' => 'INV/X',
            'amount' => 50000,
            'sale_return_id' => $returnId,
            'payment_method' => 'Cash',
        ])->assertSessionHasErrors('amount');
        $this->assertSame($paymentsBefore, SaleReturnPayment::count());
    }

    // ---------------------------------------------------------------------------------------------
    // 3. Stocktake: counted state, deltas
    // ---------------------------------------------------------------------------------------------

    public function test_stocktake_balance_applies_only_counted_lines_as_deltas_and_keeps_sales_made_while_counting(): void
    {
        $this->actingAsAdmin();
        $counted = Product::factory()->create(['product_cost' => 15000, 'product_price' => 28000, 'product_quantity' => 20]);
        $notCounted = Product::factory()->create(['product_cost' => 5000, 'product_price' => 9000, 'product_quantity' => 8]);

        $this->post(route('stocktakes.store'), ['scope' => 'all'])->assertRedirect();
        $stocktake = Stocktake::latest('id')->firstOrFail();
        $countedItem = $stocktake->items()->where('product_id', $counted->id)->firstOrFail();
        $notCountedItem = $stocktake->items()->where('product_id', $notCounted->id)->firstOrFail();
        $this->assertFalse((bool) $countedItem->is_counted);

        $sell = function (Product $p, int $qty): void {
            $this->postJson(route('app.pos.checkout'), [
                'items' => [['product_id' => $p->id, 'quantity' => $qty]],
                'payments' => [['method' => 'cash', 'amount' => $qty * (int) round($p->product_price)]],
                'client_uuid' => (string) Str::uuid(),
            ])->assertStatus(201);
        };

        $sell($counted, 4);     // 20 -> 16 before counting
        $sell($notCounted, 3);  // 8 -> 5, this line is never counted

        // Shelf count = 15 while the system shows 16 -> 1 unit missing.
        $this->patchJson(route('stocktakes.items.update', [$stocktake->id, $countedItem->id]), [
            'counted_quantity' => 15,
        ])->assertOk()->assertJsonPath('item.is_counted', true);

        $sell($counted, 2);     // sold after counting, before balancing: 16 -> 14

        $this->postJson(route('stocktakes.balance', $stocktake->id))->assertOk();

        // Only the -1 difference is applied: 14 - 1 = 13 (the 2 later sales are kept).
        $this->assertSame(13, (int) $counted->fresh()->product_quantity);
        $this->assertSame(13, (int) StockMovement::where('product_id', $counted->id)->sum('quantity'));
        $this->assertSame(-1, (int) StockMovement::where('product_id', $counted->id)->where('type', StockMovement::TYPE_STOCKTAKE)->sum('quantity'));
        // The uncounted line does not reset stock to its stale prefill (8).
        $this->assertSame(5, (int) $notCounted->fresh()->product_quantity);
        $this->assertSame(0, StockMovement::where('product_id', $notCounted->id)->where('type', StockMovement::TYPE_STOCKTAKE)->count());
        $this->assertFalse((bool) $notCountedItem->fresh()->is_counted);
    }

    public function test_stocktake_with_no_counted_line_cannot_be_balanced_and_scan_on_prefilled_line_starts_from_zero(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->create(['product_code' => 'QUET-01', 'product_quantity' => 9]);

        $this->post(route('stocktakes.store'), ['scope' => 'all'])->assertRedirect();
        $stocktake = Stocktake::latest('id')->firstOrFail();

        $this->postJson(route('stocktakes.balance', $stocktake->id))->assertStatus(422);
        $this->assertSame(Stocktake::STATUS_DRAFT, $stocktake->fresh()->status);

        $this->postJson(route('stocktakes.scan', $stocktake->id), ['code' => 'QUET-01'])
            ->assertOk()
            ->assertJsonPath('item.counted_quantity', 1)
            ->assertJsonPath('item.is_counted', true);
    }

    // ---------------------------------------------------------------------------------------------
    // 4. Product edit form never writes stock
    // ---------------------------------------------------------------------------------------------

    public function test_product_and_variant_edit_with_stale_quantities_does_not_overwrite_stock(): void
    {
        $this->actingAsAdmin();
        [$product, $variant, $category] = $this->createVariantProduct('BT-STALE', 10);

        app(StockService::class)->move(
            product: $product,
            quantityDelta: -3,
            type: StockMovement::TYPE_SALE,
            reference: $product,
            note: 'Bán 3',
            variantId: $variant->id
        );
        $this->assertSame(7, (int) $variant->fresh()->quantity);

        // The edit form was opened before the sale and still shows quantity 10.
        $this->patch(route('products.update', $product->id), [
            'product_name' => $product->product_name,
            'product_code' => 'BT-STALE',
            'category_id' => $category->id,
            'product_unit' => 'Áo',
            'product_cost' => 100000,
            'product_price' => 200000,
            'product_quantity' => 999,
            'variants_submitted' => 1,
            'has_variants' => 1,
            'variant_attributes' => [['name' => 'Size', 'values' => 'M']],
            'variants' => [[
                'id' => $variant->id,
                'variant_label' => 'M',
                'sku' => 'BT-STALE-M',
                'attributes' => ['Size' => 'M'],
                'cost' => 100000,
                'price' => 200000,
                'quantity' => 10,
                'is_active' => 1,
            ]],
        ])->assertRedirect();

        $this->assertSame(7, (int) $variant->fresh()->quantity);
        $this->assertSame(7, (int) $product->fresh()->product_quantity);
        $this->assertSame(7, (int) StockMovement::where('variant_id', $variant->id)->sum('quantity'));
    }

    public function test_product_update_ignores_unvalidated_mass_assignment_fields(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->create(['product_quantity' => 12]);
        $originalCreatedAt = (string) $product->created_at;

        $this->patch(route('products.update', $product->id), [
            'product_name' => 'Tên mới',
            'product_code' => $product->product_code,
            'category_id' => $product->category_id,
            'product_cost' => 10000,
            'product_price' => 20000,
            'product_quantity' => 500,
            'created_at' => '2000-01-01 00:00:00',
        ])->assertRedirect();

        $fresh = $product->fresh();
        $this->assertSame('Tên mới', $fresh->product_name);
        $this->assertSame(12, (int) $fresh->product_quantity);
        $this->assertSame($originalCreatedAt, (string) $fresh->created_at);
    }

    // ---------------------------------------------------------------------------------------------
    // 5, 6. Purchases and purchase returns
    // ---------------------------------------------------------------------------------------------

    public function test_purchase_store_is_authorized_by_purchase_permission_not_sales_permission(): void
    {
        $supplier = $this->makeSupplier();
        $product = Product::factory()->create(['product_quantity' => 0]);

        $buyer = $this->userWithPermissions(['create_purchases', 'access_purchases']);
        $this->actingAs($buyer);
        $this->fillCart('purchase', $product, 2, 10000);
        $this->post(route('purchases.store'), $this->documentPayload($supplier, 20000, 'Completed'))
            ->assertRedirect(route('purchases.index'));
        $this->assertSame(2, (int) $product->fresh()->product_quantity);

        $seller = $this->userWithPermissions(['create_sales']);
        $this->actingAs($seller);
        $this->fillCart('purchase', $product, 2, 10000);
        $this->post(route('purchases.store'), $this->documentPayload($supplier, 20000, 'Completed'))
            ->assertStatus(403);
        $this->assertSame(2, (int) $product->fresh()->product_quantity);
    }

    public function test_purchase_totals_are_computed_on_server_and_paid_cannot_exceed_total(): void
    {
        $this->actingAsAdmin();
        $supplier = $this->makeSupplier();
        $product = Product::factory()->create(['product_quantity' => 0]);

        $this->fillCart('purchase', $product, 2, 10000);
        $this->post(route('purchases.store'), array_merge(
            $this->documentPayload($supplier, 1, 'Pending', 5000),
        ))->assertRedirect(route('purchases.index'));

        $purchase = Purchase::latest('id')->firstOrFail();
        $this->assertSame(20000, (int) round($purchase->total_amount));
        $this->assertSame(15000, (int) round($purchase->due_amount));
        $this->assertSame('Partial', $purchase->payment_status);

        $this->fillCart('purchase', $product, 2, 10000);
        $this->post(route('purchases.store'), $this->documentPayload($supplier, 20000, 'Pending', 25000))
            ->assertSessionHasErrors('paid_amount');
        $this->assertSame(1, Purchase::count());
    }

    public function test_deleting_completed_purchase_reverses_stock_and_average_cost_and_editing_it_does_not_drift_cost(): void
    {
        $this->actingAsAdmin();
        $supplier = $this->makeSupplier();
        $product = Product::factory()->create(['product_cost' => 10000, 'product_quantity' => 10]);

        // +10 @ 20,000 -> WAC (10×10,000 + 10×20,000) / 20 = 15,000
        $this->fillCart('purchase', $product, 10, 20000);
        $this->post(route('purchases.store'), $this->documentPayload($supplier, 200000, 'Completed', 200000))
            ->assertRedirect(route('purchases.index'));
        $purchase = Purchase::latest('id')->firstOrFail();
        $this->assertSame(20, (int) $product->fresh()->product_quantity);
        $this->assertSame(15000, (int) round($product->fresh()->product_cost));

        // Re-save the purchase unchanged: stock and average cost must stay exactly the same.
        $this->get(route('purchases.edit', $purchase->id))->assertOk();
        $this->patch(route('purchases.update', $purchase->id), $this->documentPayload($supplier, 200000, 'Completed', 200000))
            ->assertRedirect(route('purchases.index'));
        $this->assertSame(20, (int) $product->fresh()->product_quantity);
        $this->assertSame(15000, (int) round($product->fresh()->product_cost));

        $this->delete(route('purchases.destroy', $purchase->id))->assertRedirect(route('purchases.index'));
        $this->assertNull(Purchase::find($purchase->id));
        $this->assertSame(10, (int) $product->fresh()->product_quantity);
        $this->assertSame(10000, (int) round($product->fresh()->product_cost));
        $this->assertSame(10, (int) StockMovement::where('product_id', $product->id)->sum('quantity'));
    }

    public function test_purchase_return_respects_negative_stock_setting_and_deleting_it_restocks(): void
    {
        $this->actingAsAdmin();
        $supplier = $this->makeSupplier();
        $product = Product::factory()->create(['product_quantity' => 10]);

        $this->fillCart('purchase_return', $product, 3, 10000);
        $this->post(route('purchase-returns.store'), $this->documentPayload($supplier, 30000, 'Completed'))
            ->assertRedirect(route('purchase-returns.index'));
        $return = PurchaseReturn::latest('id')->firstOrFail();
        $this->assertSame(7, (int) $product->fresh()->product_quantity);

        $this->delete(route('purchase-returns.destroy', $return->id))->assertRedirect(route('purchase-returns.index'));
        $this->assertNull(PurchaseReturn::find($return->id));
        $this->assertSame(10, (int) $product->fresh()->product_quantity);

        $this->disallowNegativeStock();
        $this->fillCart('purchase_return', $product, 15, 10000);
        $this->post(route('purchase-returns.store'), $this->documentPayload($supplier, 150000, 'Completed'))
            ->assertSessionHasErrors();
        $this->assertSame(10, (int) $product->fresh()->product_quantity);
        $this->assertSame(0, PurchaseReturn::count());
    }

    public function test_purchase_return_edit_keeps_variant_and_unit_of_each_line(): void
    {
        $this->actingAsAdmin();
        $supplier = $this->makeSupplier();
        [$product, $variant] = $this->createVariantProduct('BT-TRA', 6);

        $this->fillCart('purchase_return', $product, 1, 100000, ['variant_id' => $variant->id]);
        $this->post(route('purchase-returns.store'), $this->documentPayload($supplier, 100000, 'Pending'))
            ->assertRedirect(route('purchase-returns.index'));
        $return = PurchaseReturn::with('purchaseReturnDetails')->latest('id')->firstOrFail();
        $this->assertSame($variant->id, (int) $return->purchaseReturnDetails->first()->variant_id);

        $this->get(route('purchase-returns.edit', $return->id))->assertOk();
        $options = Cart::instance('purchase_return')->content()->first()->options;
        $this->assertSame($variant->id, (int) $options->variant_id);
        $this->assertSame(1, (int) $options->unit_ratio);
    }

    // ---------------------------------------------------------------------------------------------
    // 15. Adjustments
    // ---------------------------------------------------------------------------------------------

    public function test_adjustment_validates_lines_and_respects_negative_stock_setting(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->create(['product_quantity' => 2]);

        $base = ['reference' => 'ADJ', 'date' => now()->format('Y-m-d')];

        $this->post(route('adjustments.store'), $base + [
            'product_ids' => [$product->id], 'quantities' => [0], 'types' => ['add'],
        ])->assertSessionHasErrors('quantities.0');
        $this->post(route('adjustments.store'), $base + [
            'product_ids' => [$product->id], 'quantities' => [1], 'types' => ['steal'],
        ])->assertSessionHasErrors('types.0');
        $this->post(route('adjustments.store'), $base + [
            'product_ids' => [$product->id, $product->id], 'quantities' => [1, 1], 'types' => ['add', 'add'],
        ])->assertSessionHasErrors('product_ids.0');

        $this->disallowNegativeStock();
        $this->post(route('adjustments.store'), $base + [
            'product_ids' => [$product->id], 'quantities' => [5], 'types' => ['sub'],
        ])->assertSessionHasErrors();

        $this->assertSame(2, (int) $product->fresh()->product_quantity);
        $this->assertSame(0, DB::table('adjustments')->count());
    }

    // ---------------------------------------------------------------------------------------------
    // 7, 9. Cost leaks, import/export
    // ---------------------------------------------------------------------------------------------

    public function test_stocktake_json_hides_cost_without_cost_permission(): void
    {
        $counter = $this->userWithPermissions(['access_stocktakes', 'create_stocktakes']);
        $this->actingAs($counter);
        Product::factory()->create(['product_code' => 'GIAVON-01', 'product_cost' => 12345, 'product_quantity' => 3]);

        $this->post(route('stocktakes.store'), ['scope' => 'empty'])->assertRedirect();
        $stocktake = Stocktake::latest('id')->firstOrFail();

        $res = $this->postJson(route('stocktakes.scan', $stocktake->id), ['code' => 'GIAVON-01'])->assertOk();
        $this->assertArrayNotHasKey('unit_cost', $res->json('item'));
        $this->assertArrayNotHasKey('difference_value', $res->json('item'));
        $this->assertStringNotContainsString('12345', $res->getContent());
        $this->assertStringNotContainsString('12.345', $this->get(route('stocktakes.show', $stocktake->id))->assertOk()->getContent());
    }

    public function test_search_product_event_payload_contains_no_cost(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->create(['product_name' => 'Bánh tráng trộn', 'product_cost' => 54321]);

        $component = Livewire::test(SearchProduct::class)->call('selectProduct', $product->id);
        $component->assertEmitted('productSelected', function ($event, $params) use ($product) {
            $payload = $params[0];

            return (int) $payload['id'] === $product->id
                && !array_key_exists('product_cost', $payload)
                && !str_contains(json_encode($payload), '54321');
        });
    }

    public function test_product_cart_instance_cannot_be_tampered_or_used_without_permission(): void
    {
        $this->actingAsAdmin();
        Livewire::test(ProductCart::class, ['cartInstance' => 'sale'])
            ->set('cart_instance', 'purchase')
            ->assertForbidden();

        $cashier = $this->createCashierUser();
        $this->actingAs($cashier);
        Livewire::test(ProductCart::class, ['cartInstance' => 'purchase'])->assertForbidden();
    }

    public function test_product_datatable_cannot_search_by_cost_column(): void
    {
        $this->actingAsAdmin();
        Product::factory()->create(['product_name' => 'Nước mắm Phú Quốc', 'product_cost' => 777777]);

        $query = [
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => '777777', 'regex' => 'false'],
            'columns' => [
                ['data' => 'product_name', 'name' => 'product_name', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                ['data' => 'product_cost', 'name' => 'product_cost', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ],
        ];

        $res = $this->getJson(route('products.index', $query), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertSame(0, (int) $res->json('recordsFiltered'));
    }

    public function test_products_export_neutralizes_formula_cells(): void
    {
        $this->seedBaselineData();
        $product = Product::factory()->create([
            'product_name' => '=HYPERLINK("http://evil.test","Bấm")',
            'product_note' => '@SUM(1+1)',
        ]);

        $row = (new ProductsExport([], false))->map($product->load('category'));

        $this->assertSame('\'=HYPERLINK("http://evil.test","Bấm")', $row[2]);
        $this->assertSame("'@SUM(1+1)", end($row));
    }

    public function test_excel_import_ignores_cost_without_permission_and_rejects_bad_barcodes(): void
    {
        $importer = $this->userWithPermissions(['access_products', 'create_products']);
        $this->actingAs($importer);
        Category::factory()->create(['category_name' => 'Đồ khô']);
        Product::factory()->create(['product_code' => 'CO-SAN', 'product_barcode' => '8930000000999', 'product_cost' => 40000]);

        $service = app(\Modules\Product\Services\ProductExcelService::class);
        $headings = ['Mã sản phẩm', 'Mã vạch', 'Tên sản phẩm', 'Danh mục', 'Đơn vị tính', 'Giá vốn', 'Giá bán', 'Tồn đầu kỳ', 'Cảnh báo tồn', 'Ghi chú'];

        $preview = $service->preview($this->xlsx($headings, [
            ['MOI-01', '8930000000001', 'Hạt điều', 'Đồ khô', 'Gói', 99999, 150000, 5, 1, ''],
            ['CO-SAN', '', 'Sản phẩm có sẵn', 'Đồ khô', 'Gói', 1, 60000, 0, 1, ''],
        ]), $importer->id);
        $this->assertTrue($preview['cost_ignored']);
        $this->assertSame([], $preview['errors']);
        $this->assertNull($preview['valid_rows'][0]['product_cost']);

        $service->commit($preview['token'], null, 'update', $importer->id);
        $this->assertSame(0, (int) round(Product::where('product_code', 'MOI-01')->firstOrFail()->product_cost));
        $this->assertSame(40000, (int) round(Product::where('product_code', 'CO-SAN')->firstOrFail()->product_cost));

        // Duplicate barcode inside the file and against another product's barcode, plus over-long fields.
        $bad = $service->preview($this->xlsx($headings, [
            ['A-01', '8930000000555', 'A', 'Đồ khô', 'Gói', 0, 1000, 0, 0, ''],
            ['A-02', '8930000000555', 'B', 'Đồ khô', 'Gói', 0, 1000, 0, 0, ''],
            ['A-03', '8930000000999', 'C', 'Đồ khô', 'Gói', 0, 1000, 0, 0, ''],
            ['A-04', '', 'D', 'Đồ khô', str_repeat('x', 256), 0, 1000, 0, 0, str_repeat('n', 1001)],
        ]), $importer->id);
        $errorRows = collect($bad['errors'])->pluck('row')->all();
        $this->assertSame([3, 4, 5], $errorRows);
    }

    private function xlsx(array $headings, array $rows): \Illuminate\Http\UploadedFile
    {
        $export = new class($headings, $rows) implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\WithHeadings {
            public function __construct(private readonly array $h, private readonly array $r)
            {
            }

            public function headings(): array
            {
                return $this->h;
            }

            public function array(): array
            {
                return $this->r;
            }
        };

        $path = tempnam(sys_get_temp_dir(), 'inv_fix_') . '.xlsx';
        file_put_contents($path, \Maatwebsite\Excel\Facades\Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX));

        return new \Illuminate\Http\UploadedFile($path, 'import.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    // ---------------------------------------------------------------------------------------------
    // 10, 12. Permissions and PDF routes
    // ---------------------------------------------------------------------------------------------

    public function test_pdf_routes_require_module_permission(): void
    {
        $this->seedBaselineData();
        $outsider = User::factory()->create(['is_active' => 1]);
        $this->actingAs($outsider);

        $this->get(route('purchases.pdf', 999999))->assertStatus(403);
        $this->get(route('purchase-returns.pdf', 999999))->assertStatus(403);
        $this->get(route('sale-returns.pdf', 999999))->assertStatus(403);
    }

    public function test_purchase_return_delete_button_uses_seeded_permission_name(): void
    {
        $blade = file_get_contents(base_path('Modules/PurchasesReturn/Resources/views/partials/actions.blade.php'));
        $this->assertStringContainsString("@can('delete_purchase_returns')", $blade);
        $this->assertStringNotContainsString("@can('delete_purchase_return')", $blade);
    }

    // ---------------------------------------------------------------------------------------------
    // 13. Inventory history is never cascade-deleted
    // ---------------------------------------------------------------------------------------------

    public function test_product_with_history_cannot_be_deleted_and_history_fks_restrict(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->create(['product_quantity' => 0]);
        app(StockService::class)->move(product: $product, quantityDelta: 5, type: StockMovement::TYPE_OPENING, reference: $product, note: 'Tồn đầu');

        $this->delete(route('products.destroy', $product->id))->assertRedirect();
        $this->assertNotNull(Product::find($product->id));
        $this->assertSame(1, StockMovement::where('product_id', $product->id)->count());

        $fresh = Product::factory()->create(['product_quantity' => 0]);
        $this->delete(route('products.destroy', $fresh->id))->assertRedirect();
        $this->assertNull(Product::find($fresh->id));

        foreach (['stock_movements', 'stocktake_items', 'stock_write_off_items'] as $table) {
            $rule = DB::table('information_schema.REFERENTIAL_CONSTRAINTS as rc')
                ->join('information_schema.KEY_COLUMN_USAGE as k', function ($join) {
                    $join->on('k.CONSTRAINT_NAME', '=', 'rc.CONSTRAINT_NAME')
                        ->on('k.CONSTRAINT_SCHEMA', '=', 'rc.CONSTRAINT_SCHEMA');
                })
                ->where('rc.CONSTRAINT_SCHEMA', DB::connection()->getDatabaseName())
                ->where('k.TABLE_NAME', $table)
                ->where('k.COLUMN_NAME', 'product_id')
                ->value('rc.DELETE_RULE');
            $this->assertSame('RESTRICT', $rule, "{$table}.product_id must be ON DELETE RESTRICT");
        }
    }

    // ---------------------------------------------------------------------------------------------
    // 14. Legacy product_discount_amount (INT, raw VND) -> BIGINT ×100
    // ---------------------------------------------------------------------------------------------

    public function test_legacy_int_discount_column_is_converted_to_bigint_cents_once(): void
    {
        $migration = require base_path('Modules/Product/Database/Migrations/2026_12_08_130003_convert_legacy_product_discount_amount_to_bigint_cents.php');
        $dataType = fn () => strtolower((string) DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', 'products')
            ->where('COLUMN_NAME', 'product_discount_amount')
            ->value('DATA_TYPE'));

        // Fresh schema: already BIGINT -> no-op.
        $this->assertSame('bigint', $dataType());

        // MySQL DDL commits implicitly, so this test manages its own rows and restores the schema itself.
        $ids = [];
        $categoryId = null;
        try {
            DB::statement('ALTER TABLE products MODIFY product_discount_amount INT NULL DEFAULT NULL');

            $categoryId = DB::table('categories')->insertGetId([
                'category_code' => 'LEGACY-' . Str::random(4),
                'category_name' => 'Legacy',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            foreach ([['LEG-1', 15000], ['LEG-2', 0], ['LEG-3', null]] as [$code, $discount]) {
                $ids[$code] = DB::table('products')->insertGetId([
                    'category_id' => $categoryId,
                    'product_name' => $code,
                    'product_code' => $code,
                    'product_quantity' => 0,
                    'product_cost' => 0,
                    'product_price' => 0,
                    'product_stock_alert' => 0,
                    'product_discount_amount' => $discount,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $migration->up();
            $this->assertSame('bigint', $dataType());
            $this->assertSame(1500000, (int) DB::table('products')->where('id', $ids['LEG-1'])->value('product_discount_amount'));
            $this->assertSame(15000, (int) round(Product::findOrFail($ids['LEG-1'])->product_discount_amount));
            $this->assertSame(0, (int) DB::table('products')->where('id', $ids['LEG-2'])->value('product_discount_amount'));
            $this->assertSame(0, (int) DB::table('products')->where('id', $ids['LEG-3'])->value('product_discount_amount'));

            // Second run is a no-op (no double ×100).
            $migration->up();
            $this->assertSame(1500000, (int) DB::table('products')->where('id', $ids['LEG-1'])->value('product_discount_amount'));
            $this->assertFalse(Schema::hasColumn('products', 'product_discount_amount_cents_tmp'));
        } finally {
            if ($dataType() !== 'bigint') {
                DB::statement('ALTER TABLE products MODIFY product_discount_amount BIGINT NOT NULL DEFAULT 0');
            }
            if (Schema::hasColumn('products', 'product_discount_amount_cents_tmp')) {
                DB::statement('ALTER TABLE products DROP COLUMN product_discount_amount_cents_tmp');
            }
            DB::table('products')->whereIn('id', array_values($ids))->delete();
            if ($categoryId !== null) {
                DB::table('categories')->where('id', $categoryId)->delete();
            }
            // Re-open a real transaction so RefreshDatabase can roll back as usual.
            if (!DB::getPdo()->inTransaction()) {
                DB::getPdo()->beginTransaction();
            }
        }
    }
}

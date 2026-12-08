<?php

namespace Tests\Feature\Fixes;

use App\Models\User;
use App\Http\Livewire\ProductCart;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\Product\Entities\ProductVariant;
use Modules\Product\Entities\StockMovement;
use Modules\Sale\Entities\CashShift;
use Modules\Sale\Entities\Promotion;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\Sale\Entities\Voucher;
use Modules\Sale\Services\PosCatalogService;
use Modules\Setting\Entities\Setting;
use Tests\TestCase;

class SalesFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        \Carbon\CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    // ---------------------------------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------------------------------

    private function makeCustomer(array $attributes = []): Customer
    {
        return Customer::create(array_merge([
            'customer_name' => 'Khách ' . Str::random(5),
            'customer_phone' => '09' . random_int(10000000, 99999999),
            'points' => 0,
        ], $attributes));
    }

    private function makeSaleRow(array $attributes = []): Sale
    {
        return Sale::create(array_merge([
            'date' => now()->format('Y-m-d H:i:s'),
            'customer_id' => 1,
            'customer_name' => 'Khách lẻ',
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100000 * 100,
            'paid_amount' => 0,
            'due_amount' => 100000 * 100,
            'status' => 'Completed',
            'payment_status' => 'Unpaid',
            'payment_method' => 'Credit',
        ], $attributes));
    }

    private function checkout(array $payload): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('app.pos.checkout'), array_merge([
            'client_uuid' => (string) Str::uuid(),
        ], $payload));
    }

    // ---------------------------------------------------------------------------------------------
    // #1 Legacy client-trusting POS checkout is retired
    // ---------------------------------------------------------------------------------------------

    public function test_legacy_livewire_pos_store_route_is_retired_and_creates_nothing(): void
    {
        $this->actingAsCashier();
        Product::factory()->create(['product_price' => 50000, 'product_quantity' => 10]);

        $this->postJson(route('app.pos.store'), [
            'total_amount' => 1,
            'paid_amount' => 1,
            'note' => 'giá giả mạo',
        ])->assertStatus(410);

        $this->post(route('app.pos.store'), ['total_amount' => 1, 'paid_amount' => 1])->assertStatus(410);

        $this->assertSame(0, Sale::count());
    }

    // ---------------------------------------------------------------------------------------------
    // #3 POS catalog never exposes cost
    // ---------------------------------------------------------------------------------------------

    public function test_pos_catalog_payload_contains_no_cost_fields(): void
    {
        $this->actingAsCashier();

        $product = Product::factory()->create([
            'product_price' => 120000,
            'product_cost' => 70000,
            'product_quantity' => 0,
        ]);
        ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'AO-DO-M-' . Str::random(4),
            'variant_label' => 'Đỏ / M',
            'attributes' => ['Màu' => 'Đỏ', 'Size' => 'M'],
            'price' => 130000,
            'cost' => 77000,
            'quantity' => 5,
            'is_active' => true,
        ]);
        PosCatalogService::clearAllCache();

        $response = $this->getJson(route('app.pos.products'))->assertOk();
        $catalogProduct = collect($response->json('data'))->firstWhere('id', $product->id);
        $this->assertNotNull($catalogProduct);
        $this->assertNotEmpty($catalogProduct['variants']);

        $keys = [];
        array_walk_recursive($catalogProduct, static function ($value, $key) use (&$keys) {
            $keys[] = (string) $key;
        });
        foreach ($catalogProduct['variants'] as $variant) {
            $keys = array_merge($keys, array_keys($variant));
        }

        foreach ($keys as $key) {
            $this->assertStringNotContainsStringIgnoringCase('cost', $key);
        }
        $this->assertStringNotContainsString('77000', json_encode($catalogProduct['variants']));
    }

    // ---------------------------------------------------------------------------------------------
    // #4 Customer row is locked before any consistent read (credit-limit race)
    // ---------------------------------------------------------------------------------------------

    public function test_checkout_locks_customer_row_first_in_the_transaction(): void
    {
        $cashier = $this->createCashierUser();
        $this->actingAs($cashier);
        $customer = $this->makeCustomer();
        $product = Product::factory()->create(['product_price' => 30000, 'product_quantity' => 10]);

        $log = [];
        Event::listen(TransactionBeginning::class, static function () use (&$log) {
            $log[] = 'BEGIN';
        });
        DB::listen(static function ($query) use (&$log) {
            $log[] = strtolower($query->sql);
        });

        $this->checkout([
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 30000]],
        ])->assertStatus(201);

        $firstLockIndex = null;
        foreach ($log as $i => $entry) {
            if ($entry !== 'BEGIN' && str_contains($entry, 'for update')) {
                $firstLockIndex = $i;
                break;
            }
        }
        $this->assertNotNull($firstLockIndex);

        $beginIndex = null;
        for ($i = $firstLockIndex; $i >= 0; $i--) {
            if ($log[$i] === 'BEGIN') {
                $beginIndex = $i;
                break;
            }
        }
        $this->assertNotNull($beginIndex);

        $firstQueryInTx = $log[$beginIndex + 1];
        $this->assertStringContainsString('from `customers`', $firstQueryInTx);
        $this->assertStringContainsString('for update', $firstQueryInTx);
    }

    // ---------------------------------------------------------------------------------------------
    // #5 Offline-synced sales are booked at the time they were sold
    // ---------------------------------------------------------------------------------------------

    public function test_offline_sync_uses_offline_sold_at_for_dates_and_the_shift_open_at_that_time(): void
    {
        $now = Carbon::parse('2026-12-08 10:00:00', 'Asia/Ho_Chi_Minh');
        Carbon::setTestNow($now);
        \Carbon\CarbonImmutable::setTestNow($now);

        $cashier = $this->createCashierUser();
        $this->actingAs($cashier);
        $product = Product::factory()->create(['product_price' => 40000, 'product_quantity' => 50]);

        $pastShift = CashShift::create([
            'user_id' => $cashier->id,
            'opened_at' => '2026-12-06 07:00:00',
            'closed_at' => '2026-12-06 18:00:00',
            'opening_cash' => 0,
            'status' => 'closed',
        ]);
        $currentShift = CashShift::create([
            'user_id' => $cashier->id,
            'opened_at' => '2026-12-08 08:00:00',
            'opening_cash' => 0,
            'status' => 'open',
        ]);

        // 01:30 UTC = 08:30 Asia/Ho_Chi_Minh, inside the past shift — but that shift is CLOSED (already
        // counted/reported), so the sale keeps its real date yet goes to the cashier's current open shift.
        $res = $this->checkout([
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 40000]],
            'is_offline_sync' => true,
            'offline_sold_at' => '2026-12-06T01:30:00+00:00',
        ])->assertStatus(201);

        $sale = Sale::findOrFail($res->json('sale_id'));
        $this->assertSame('2026-12-06 08:30:00', (string) $sale->getRawOriginal('date'));
        $this->assertSame('2026-12-06 08:30:00', $sale->created_at->format('Y-m-d H:i:s'));
        $this->assertSame($currentShift->id, (int) $sale->cash_shift_id);
        $this->assertNotSame($pastShift->id, (int) $sale->cash_shift_id);

        $payment = SalePayment::where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame('2026-12-06 08:30:00', (string) $payment->getRawOriginal('date'));

        $voucher = CashVoucher::where('reference_type', $payment->getMorphClass())
            ->where('reference_id', $payment->id)
            ->firstOrFail();
        $this->assertSame($currentShift->id, (int) $voucher->cash_shift_id);

        // Sold offline earlier TODAY while the current shift was already open → that (open) shift.
        $today = $this->checkout([
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 40000]],
            'is_offline_sync' => true,
            'offline_sold_at' => '2026-12-08T09:15:00+07:00',
        ])->assertStatus(201);
        $todaySale = Sale::findOrFail($today->json('sale_id'));
        $this->assertSame('2026-12-08 09:15:00', (string) $todaySale->getRawOriginal('date'));
        $this->assertSame($currentShift->id, (int) $todaySale->cash_shift_id);

        // Too old (> 7 days) → ignored, booked now in the current shift
        $old = $this->checkout([
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 40000]],
            'is_offline_sync' => true,
            'offline_sold_at' => '2026-11-28T10:00:00+07:00',
        ])->assertStatus(201);
        $oldSale = Sale::findOrFail($old->json('sale_id'));
        $this->assertSame('2026-12-08 10:00:00', (string) $oldSale->getRawOriginal('date'));
        $this->assertSame($currentShift->id, (int) $oldSale->cash_shift_id);

        // Not an offline sync → offline_sold_at ignored
        $online = $this->checkout([
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 40000]],
            'offline_sold_at' => '2026-12-06T01:30:00+00:00',
        ])->assertStatus(201);
        $this->assertSame('2026-12-08 10:00:00', (string) Sale::findOrFail($online->json('sale_id'))->getRawOriginal('date'));

        // Invalid value → 422
        $this->checkout([
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 40000]],
            'is_offline_sync' => true,
            'offline_sold_at' => 'không-phải-ngày',
        ])->assertStatus(422)->assertJsonValidationErrors(['offline_sold_at']);
    }

    // ---------------------------------------------------------------------------------------------
    // #6 client_uuid idempotency under a concurrent duplicate (unique violation → replay)
    // ---------------------------------------------------------------------------------------------

    public function test_concurrent_duplicate_client_uuid_replays_the_winning_sale_instead_of_500(): void
    {
        $this->actingAsCashier();
        $product = Product::factory()->create(['product_price' => 25000, 'product_quantity' => 10]);
        $uuid = (string) Str::uuid();

        $thrown = false;
        $winnerId = null;

        Sale::creating(static function (Sale $sale) use (&$thrown, $uuid) {
            if (!$thrown && $sale->client_uuid === $uuid) {
                $thrown = true;
                throw new QueryException(
                    'mysql',
                    'insert into `sales` (...) values (...)',
                    [],
                    new \PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '{$uuid}' for key 'sales_client_uuid_unique'")
                );
            }
        });

        // Simulates the concurrent request that committed the same client_uuid first.
        Event::listen(TransactionRolledBack::class, static function () use (&$thrown, &$winnerId, $uuid) {
            if ($thrown && $winnerId === null) {
                $winnerId = DB::table('sales')->insertGetId([
                    'date' => now()->format('Y-m-d H:i:s'),
                    'reference' => 'SL-WINNER',
                    'client_uuid' => $uuid,
                    'customer_id' => 1,
                    'customer_name' => 'Khách lẻ',
                    'total_amount' => 25000 * 100,
                    'paid_amount' => 25000 * 100,
                    'due_amount' => 0,
                    'status' => 'Completed',
                    'payment_status' => 'Paid',
                    'payment_method' => 'Cash',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        $res = $this->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 25000]],
            'client_uuid' => $uuid,
        ]);

        $res->assertStatus(201)->assertJsonPath('sale_id', $winnerId);
        $this->assertSame(1, Sale::where('client_uuid', $uuid)->count());
        $this->assertSame(10, (int) $product->fresh()->product_quantity);
    }

    // ---------------------------------------------------------------------------------------------
    // #7 Request bounds
    // ---------------------------------------------------------------------------------------------

    public function test_checkout_request_rejects_overflowing_quantities_and_amounts(): void
    {
        $this->actingAsCashier();
        $product = Product::factory()->create(['product_price' => 25000, 'product_quantity' => 10]);

        $this->checkout([
            'items' => [['product_id' => $product->id, 'quantity' => 100001]],
            'payments' => [['method' => 'cash', 'amount' => 25000]],
        ])->assertStatus(422)->assertJsonValidationErrors(['items.0.quantity']);

        $this->checkout([
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 92233720368547758]],
        ])->assertStatus(422)->assertJsonValidationErrors(['payments.0.amount']);

        $this->checkout([
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'discount' => ['type' => 'amount', 'value' => 1e15]]],
            'payments' => [['method' => 'cash', 'amount' => 25000]],
        ])->assertStatus(422)->assertJsonValidationErrors(['items.0.discount.value']);

        $this->assertSame(0, Sale::count());
    }

    // ---------------------------------------------------------------------------------------------
    // #2 Destroy = full reversal; refused when returns exist
    // ---------------------------------------------------------------------------------------------

    public function test_deleting_a_sale_fully_reverses_stock_units_variants_points_and_promotion_counters(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        Setting::query()->update(['loyalty_enabled' => true, 'loyalty_allow_on_discounted_orders' => true]);
        Cache::forget('settings');

        $customer = $this->makeCustomer(['points' => 50]);

        $plain = Product::factory()->create(['product_price' => 100000, 'product_quantity' => 20]);
        $boxed = Product::factory()->create(['product_price' => 20000, 'product_quantity' => 100, 'product_unit' => 'Lon']);
        $box = ProductUnit::create([
            'product_id' => $boxed->id,
            'unit_name' => 'Thùng',
            'ratio' => 12,
            'price' => 200000,
        ]);
        $shirt = Product::factory()->create(['product_price' => 50000, 'product_quantity' => 0]);
        $variant = ProductVariant::create([
            'product_id' => $shirt->id,
            'sku' => 'SHIRT-XL-' . Str::random(4),
            'variant_label' => 'Trắng / XL',
            'price' => 50000,
            'cost' => 30000,
            'quantity' => 0,
            'is_active' => true,
        ]);
        app(\Modules\Product\Services\StockService::class)->move(
            product: $shirt,
            quantityDelta: 10,
            type: StockMovement::TYPE_OPENING,
            variantId: $variant->id
        );

        $this->postJson(route('vouchers.store'), [
            'code' => 'XOA10',
            'name' => 'Giảm 10k',
            'discount_type' => 'amount',
            'discount_value' => 10000,
            'is_stackable' => true,
            'is_active' => true,
        ])->assertStatus(201);
        $voucher = Voucher::where('code', 'XOA10')->firstOrFail();

        $promo = Promotion::create([
            'name' => 'Giảm 5k đơn từ 100k',
            'type' => Promotion::TYPE_ORDER_DISCOUNT,
            'rules' => ['min_order_amount' => 100000, 'discount_type' => 'amount', 'discount_value' => 5000],
            'is_stackable' => true,
            'auto_apply' => true,
            'is_active' => true,
        ]);

        $res = $this->checkout([
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $plain->id, 'quantity' => 1],
                ['product_id' => $boxed->id, 'product_unit_id' => $box->id, 'quantity' => 1],
                ['product_id' => $shirt->id, 'variant_id' => $variant->id, 'quantity' => 2],
            ],
            'voucher_code' => 'xoa10',
            'payments' => [
                ['method' => 'points', 'amount' => 20000],
                ['method' => 'cash', 'amount' => 500000],
            ],
        ])->assertStatus(201);

        $saleId = (int) $res->json('sale_id');
        $this->assertSame(19, (int) $plain->fresh()->product_quantity);
        $this->assertSame(88, (int) $boxed->fresh()->product_quantity);
        $this->assertSame(8, (int) $variant->fresh()->quantity);
        $this->assertSame(1, (int) $voucher->fresh()->used_count);
        $this->assertSame(1, (int) $promo->fresh()->used_count);
        $this->assertGreaterThan(0, (int) $res->json('points_earned'));
        $this->assertNotSame(50, (int) $customer->fresh()->points);
        $this->assertGreaterThan(0, CashVoucher::count());

        $this->delete(route('sales.destroy', $saleId))->assertRedirect(route('sales.index'));

        $this->assertNull(Sale::find($saleId));
        $this->assertSame(20, (int) $plain->fresh()->product_quantity);
        $this->assertSame(100, (int) $boxed->fresh()->product_quantity);
        $this->assertSame(10, (int) $variant->fresh()->quantity);
        $this->assertSame(10, (int) $shirt->fresh()->product_quantity);
        $this->assertSame(50, (int) $customer->fresh()->points);
        $this->assertSame(0, (int) $voucher->fresh()->used_count);
        $this->assertSame(0, (int) $promo->fresh()->used_count);
        $this->assertSame(0, CashVoucher::count(), 'Receipts of the deleted sale must be voided.');
        $this->assertSame(0, (int) DB::table('voucher_usages')->where('sale_id', $saleId)->count());

        $net = (int) StockMovement::where('reference_type', (new Sale())->getMorphClass())
            ->where('reference_id', $saleId)
            ->sum('quantity');
        $this->assertSame(0, $net);
    }

    public function test_deleting_a_sale_with_sale_returns_is_refused_without_side_effects(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);
        $product = Product::factory()->create(['product_price' => 30000, 'product_quantity' => 10]);

        $saleId = (int) $this->checkout([
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 60000]],
        ])->assertStatus(201)->json('sale_id');

        DB::table('sale_returns')->insert([
            'date' => now()->format('Y-m-d'),
            'reference' => 'SLRN-TEST',
            'sale_id' => $saleId,
            'customer_id' => 1,
            'customer_name' => 'Khách lẻ',
            'total_amount' => 30000 * 100,
            'paid_amount' => 0,
            'due_amount' => 30000 * 100,
            'status' => 'Pending',
            'payment_status' => 'Unpaid',
            'payment_method' => 'Cash',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->deleteJson(route('sales.destroy', $saleId))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['sale_returns']);

        $this->delete(route('sales.destroy', $saleId))->assertRedirect();

        $this->assertNotNull(Sale::find($saleId));
        $this->assertSame(8, (int) $product->fresh()->product_quantity);
    }

    public function test_deleting_a_sale_drops_failed_einvoice_attempts_but_refuses_cancelled_or_issuing_ones(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        $insertInvoice = static function (int $saleId, string $status): int {
            return DB::table('e_invoices')->insertGetId([
                'sale_id' => $saleId,
                'provider' => 'fake',
                'idempotency_key' => 'test-' . Str::uuid(),
                'status' => $status,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        };

        $failedSale = $this->makeSaleRow(['user_id' => $admin->id]);
        $insertInvoice($failedSale->id, 'failed');
        $insertInvoice($failedSale->id, 'pending');
        $this->deleteJson(route('sales.destroy', $failedSale->id))->assertOk();
        $this->assertNull(Sale::find($failedSale->id));
        $this->assertSame(0, DB::table('e_invoices')->where('sale_id', $failedSale->id)->count());

        foreach (['cancelled', 'issuing'] as $status) {
            $sale = $this->makeSaleRow(['user_id' => $admin->id]);
            $insertInvoice($sale->id, $status);
            $this->deleteJson(route('sales.destroy', $sale->id))
                ->assertStatus(422)
                ->assertJsonValidationErrors(['e_invoice']);
            $this->assertNotNull(Sale::find($sale->id));
        }
    }

    // ---------------------------------------------------------------------------------------------
    // Admin "create sale" (Livewire cart): server-computed total, paid capped, stock/cashbook unchanged
    // ---------------------------------------------------------------------------------------------

    public function test_admin_sale_store_recomputes_total_from_session_cart_and_caps_paid_amount(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        $product = Product::factory()->create(['product_price' => 45000, 'product_quantity' => 20]);

        Cart::instance('sale')->destroy();
        $cart = Livewire::test(ProductCart::class, ['cartInstance' => 'sale'])
            ->call('productSelected', ['id' => $product->id]);
        $rowId = Cart::instance('sale')->content()->first()->rowId;
        // Users with create_sales may still edit the line price in the cart (intended feature).
        $cart->set("unit_price_input.{$rowId}", 40000)->call('updateUnitPrice', $rowId);
        $rowId = Cart::instance('sale')->content()->first()->rowId;
        $cart->set("quantity.{$rowId}", 3)->call('updateQuantity', $rowId, $product->id);
        $this->assertSame(120000, (int) round(Cart::instance('sale')->totalFloat()));

        $base = [
            'date' => now()->format('Y-m-d'),
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
        ];

        // Paid above the server total → rejected, nothing created, cart kept.
        $this->post(route('sales.store'), $base + ['total_amount' => 999999999, 'paid_amount' => 150000])
            ->assertSessionHasErrors(['paid_amount']);
        $this->post(route('sales.store'), $base + ['total_amount' => 1, 'paid_amount' => -1])
            ->assertSessionHasErrors(['paid_amount']);
        $this->assertSame(0, Sale::count());
        $this->assertGreaterThan(0, Cart::instance('sale')->count());

        // Forged total_amount is ignored; due / status derived on the server.
        $this->post(route('sales.store'), $base + ['total_amount' => 1, 'paid_amount' => 50000])
            ->assertRedirect(route('sales.index'));

        $sale = Sale::with(['saleDetails', 'salePayments'])->firstOrFail();
        $this->assertSame(120000, (int) $sale->total_amount);
        $this->assertSame(50000, (int) $sale->paid_amount);
        $this->assertSame(70000, (int) $sale->due_amount);
        $this->assertSame('Partial', $sale->payment_status);
        $this->assertSame(40000, (int) $sale->saleDetails->first()->price);
        $this->assertSame(3, (int) $sale->saleDetails->first()->quantity);

        // Stock and cashbook behave as before: StockService deduction + one cash receipt for the paid part.
        $this->assertSame(17, (int) $product->fresh()->product_quantity);
        $this->assertSame(-3, (int) StockMovement::where('reference_type', $sale->getMorphClass())->where('reference_id', $sale->id)->sum('quantity'));
        $this->assertCount(1, $sale->salePayments);
        $this->assertSame(50000, (int) $sale->salePayments->first()->amount);
        $this->assertSame(1, CashVoucher::where('reference_type', (new SalePayment())->getMorphClass())->count());

        // Empty cart → refused.
        $this->post(route('sales.store'), $base + ['total_amount' => 100, 'paid_amount' => 0])
            ->assertSessionHasErrors(['total_amount']);
        $this->assertSame(1, Sale::count());
    }

    // ---------------------------------------------------------------------------------------------
    // #2 Update/edit cannot change lines or money
    // ---------------------------------------------------------------------------------------------

    public function test_sale_update_only_changes_the_note_and_edit_page_shows_units_and_variants(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        $boxed = Product::factory()->create(['product_price' => 20000, 'product_quantity' => 100, 'product_unit' => 'Lon']);
        $box = ProductUnit::create(['product_id' => $boxed->id, 'unit_name' => 'Thùng', 'ratio' => 12, 'price' => 200000]);

        $saleId = (int) $this->checkout([
            'items' => [['product_id' => $boxed->id, 'product_unit_id' => $box->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 200000]],
        ])->assertStatus(201)->json('sale_id');

        $this->get(route('sales.edit', $saleId))
            ->assertOk()
            ->assertSee('1 Thùng')
            ->assertSee('data-testid="sale-edit-locked-notice"', false);

        $this->patch(route('sales.update', $saleId), [
            'customer_id' => 999,
            'total_amount' => 1,
            'paid_amount' => 1,
            'status' => 'Pending',
            'payment_method' => 'Cash',
            'reference' => 'HACKED',
            'note' => 'Khách hẹn lấy hóa đơn đỏ',
        ])->assertRedirect(route('sales.show', $saleId));

        $sale = Sale::with('saleDetails')->findOrFail($saleId);
        $this->assertSame('Khách hẹn lấy hóa đơn đỏ', $sale->note);
        $this->assertSame(200000, (int) $sale->total_amount);
        $this->assertSame('Completed', $sale->status);
        $this->assertSame(make_reference_id('SL', $saleId), $sale->reference);
        $this->assertCount(1, $sale->saleDetails);
        $this->assertSame((int) $box->id, (int) $sale->saleDetails->first()->product_unit_id);
        $this->assertSame(88, (int) $boxed->fresh()->product_quantity);
    }

    // ---------------------------------------------------------------------------------------------
    // #8 Sale payments: capped at due, recomputed, attributed to the collector's open shift
    // ---------------------------------------------------------------------------------------------

    public function test_sale_payments_are_capped_recomputed_and_use_the_collectors_current_shift(): void
    {
        $admin = $this->createAdminUser();
        $cashier = $this->createCashierUser();
        $customer = $this->makeCustomer();

        $oldShift = CashShift::create([
            'user_id' => $cashier->id,
            'opened_at' => now()->subDays(3),
            'closed_at' => now()->subDays(3)->addHours(8),
            'opening_cash' => 0,
            'status' => 'closed',
        ]);
        $adminShift = CashShift::create([
            'user_id' => $admin->id,
            'opened_at' => now()->subHour(),
            'opening_cash' => 0,
            'status' => 'open',
        ]);

        $sale = $this->makeSaleRow([
            'customer_id' => $customer->id,
            'customer_name' => $customer->customer_name,
            'user_id' => $cashier->id,
            'cash_shift_id' => $oldShift->id,
        ]);

        $this->actingAs($admin);
        $base = [
            'date' => now()->format('Y-m-d'),
            'reference' => 'INV/' . $sale->reference,
            'sale_id' => $sale->id,
            'payment_method' => 'Cash',
        ];

        $this->post(route('sale-payments.store'), $base + ['amount' => 150000])->assertSessionHasErrors(['amount']);
        $this->post(route('sale-payments.store'), $base + ['amount' => 0])->assertSessionHasErrors(['amount']);
        $this->post(route('sale-payments.store'), array_merge($base, ['amount' => 1000, 'payment_method' => 'Points']))
            ->assertSessionHasErrors(['payment_method']);
        $this->assertSame(0, SalePayment::count());

        $this->post(route('sale-payments.store'), $base + ['amount' => 40000])->assertSessionHasNoErrors();
        $sale->refresh();
        $this->assertSame(40000, (int) $sale->paid_amount);
        $this->assertSame(60000, (int) $sale->due_amount);
        $this->assertSame('Partial', $sale->payment_status);

        $first = SalePayment::where('sale_id', $sale->id)->firstOrFail();
        $voucher = CashVoucher::where('reference_type', $first->getMorphClass())->where('reference_id', $first->id)->firstOrFail();
        $this->assertSame($adminShift->id, (int) $voucher->cash_shift_id);

        $this->post(route('sale-payments.store'), $base + ['amount' => 60001])->assertSessionHasErrors(['amount']);
        $this->post(route('sale-payments.store'), $base + ['amount' => 60000])->assertSessionHasNoErrors();
        $sale->refresh();
        $this->assertSame(0, (int) $sale->due_amount);
        $this->assertSame('Paid', $sale->payment_status);

        $second = SalePayment::where('sale_id', $sale->id)->latest('id')->firstOrFail();
        $this->delete(route('sale-payments.destroy', $second->id))->assertRedirect();
        $sale->refresh();
        $this->assertSame(40000, (int) $sale->paid_amount);
        $this->assertSame(60000, (int) $sale->due_amount);
        $this->assertSame('Partial', $sale->payment_status);
        $this->assertNull(CashVoucher::where('reference_type', $second->getMorphClass())->where('reference_id', $second->id)->first());

        // Update keeps the cap (due 60,000 + this payment 40,000 = max 100,000)
        $this->patch(route('sale-payments.update', $first->id), $base + ['amount' => 100001])->assertSessionHasErrors(['amount']);
        $this->patch(route('sale-payments.update', $first->id), $base + ['amount' => 100000])->assertSessionHasNoErrors();
        $sale->refresh();
        $this->assertSame(0, (int) $sale->due_amount);
        $this->assertSame('Paid', $sale->payment_status);
        $voucher->refresh();
        $this->assertSame($adminShift->id, (int) $voucher->cash_shift_id);
        $this->assertSame(100000, (int) round($voucher->amount));
    }

    // ---------------------------------------------------------------------------------------------
    // #9 PDF routes gated; cashiers only open their own sale documents
    // ---------------------------------------------------------------------------------------------

    public function test_sale_documents_require_permission_and_cashiers_only_see_their_own(): void
    {
        $cashierA = $this->createCashierUser();
        $cashierB = $this->createCashierUser();
        $admin = $this->createAdminUser();
        $nobody = User::factory()->create(['is_active' => 1]);

        $saleOfB = $this->makeSaleRow(['user_id' => $cashierB->id]);

        $this->actingAs($nobody)->get(route('sales.pdf', $saleOfB->id))->assertForbidden();
        $this->actingAs($nobody)->get(route('sales.pos.pdf', $saleOfB->id))->assertForbidden();
        $this->actingAs($cashierA)->get(route('sales.pdf', $saleOfB->id))->assertForbidden();
        $this->actingAs($cashierA)->get(route('sales.pos.pdf', $saleOfB->id))->assertForbidden();

        $this->actingAs($cashierA)->get(route('sales.receipt', ['sale' => $saleOfB->id]))->assertForbidden();
        $this->actingAs($cashierB)->get(route('sales.receipt', ['sale' => $saleOfB->id]))->assertOk();
        $this->actingAs($admin)->get(route('sales.receipt', ['sale' => $saleOfB->id]))->assertOk();
    }

    // ---------------------------------------------------------------------------------------------
    // #10 Race-free sale reference derived from the inserted id
    // ---------------------------------------------------------------------------------------------

    public function test_sale_reference_is_derived_from_the_inserted_id_and_never_duplicates(): void
    {
        $this->createAdminUser();

        $base = (int) (Sale::max('id') ?? 0);
        // Out-of-order ids reproduce what MAX(id)+1 got wrong under concurrency.
        $a = $this->makeSaleRow(['id' => $base + 10]);
        $b = $this->makeSaleRow(['id' => $base + 6]);
        $c = $this->makeSaleRow();

        foreach ([$a, $b, $c] as $sale) {
            $this->assertSame(make_reference_id('SL', $sale->id), $sale->reference);
            $this->assertSame(make_reference_id('SL', $sale->id), Sale::findOrFail($sale->id)->reference);
        }

        $this->assertSame(3, Sale::query()->distinct()->count('reference'));
        $this->assertSame(0, Sale::query()->where('reference', 'like', 'SL-TMP-%')->count());
    }

    // ---------------------------------------------------------------------------------------------
    // #11 VietQR only while money is owed
    // ---------------------------------------------------------------------------------------------

    public function test_receipt_shows_vietqr_only_when_the_sale_still_has_due(): void
    {
        $this->actingAsAdmin();
        $this->patch(route('settings.vietqr.update'), [
            'vietqr_enabled' => '1',
            'bank_bin' => '970436',
            'bank_account_no' => '0123456789',
            'bank_account_name' => 'NHA DOM POS',
            'vietqr_template' => 'compact2',
        ]);
        Cache::forget('settings');

        $product = Product::factory()->create(['product_price' => 50000, 'product_quantity' => 10]);

        $paidId = $this->checkout([
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'bank_transfer', 'amount' => 50000]],
        ])->assertStatus(201)->json('sale_id');

        $this->get(route('sales.receipt', ['sale' => $paidId, 'size' => 'k80']))
            ->assertOk()
            ->assertDontSee('img.vietqr.io', false);

        $dueSale = $this->makeSaleRow(['user_id' => auth()->id()]);
        $this->get(route('sales.receipt', ['sale' => $dueSale->id, 'size' => 'k80']))
            ->assertOk()
            ->assertSee('img.vietqr.io', false);
    }

    // ---------------------------------------------------------------------------------------------
    // #12 Sales list / detail scoped to own sales without view_all_sales
    // ---------------------------------------------------------------------------------------------

    public function test_sales_index_and_detail_are_scoped_to_own_sales_without_view_all_sales(): void
    {
        $cashierA = $this->createCashierUser();
        $cashierB = $this->createCashierUser();
        $admin = $this->createAdminUser();

        $saleOfA = $this->makeSaleRow(['user_id' => $cashierA->id]);
        $saleOfB = $this->makeSaleRow(['user_id' => $cashierB->id]);

        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $asA = $this->actingAs($cashierA)->getJson(route('sales.index', ['due_only' => 1]), $ajax)->assertOk();
        $this->assertSame(1, (int) $asA->json('recordsTotal'));
        $this->assertSame([$saleOfA->id], collect($asA->json('data'))->pluck('id')->map(fn ($id) => (int) $id)->all());

        $asAdmin = $this->actingAs($admin)->getJson(route('sales.index', ['due_only' => 1]), $ajax)->assertOk();
        $this->assertSame(2, (int) $asAdmin->json('recordsTotal'));

        $this->actingAs($cashierA)->get(route('sales.show', $saleOfB->id))->assertForbidden();
        $this->actingAs($cashierA)->get(route('sales.show', $saleOfA->id))->assertOk();

        // Granting view_all_sales lifts the restriction.
        $cashierA->givePermissionTo('view_all_sales');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($cashierA->fresh())->get(route('sales.show', $saleOfB->id))->assertOk();
    }
}

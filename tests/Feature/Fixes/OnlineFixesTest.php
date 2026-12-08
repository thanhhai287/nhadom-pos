<?php

namespace Tests\Feature\Fixes;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Province;
use Modules\People\Entities\Ward;
use Modules\Product\Entities\Product;
use Modules\Sale\Contracts\EInvoiceProvider;
use Modules\Sale\Entities\BankTransaction;
use Modules\Sale\Entities\EInvoice;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\Sale\Entities\Shipment;
use Modules\Sale\Jobs\IssueEInvoiceJob;
use Modules\Sale\Services\EInvoice\ConfigurableHttpEInvoiceAdapter;
use Modules\Sale\Services\EInvoiceService;
use Modules\Sale\Services\OnlineOrderService;
use Modules\Sale\Services\ShippingService;
use Modules\Sale\Services\Webhooks\HmacBankWebhookAdapter;
use Tests\TestCase;

class OnlineFixesTest extends TestCase
{
    use RefreshDatabase;

    private const BANK_SECRET = 'fix-bank-hmac-secret';
    private const GHN_SECRET = 'FIX_GHN_WEBHOOK_SECRET';
    private const GHTK_SECRET = 'FIX_GHTK_WEBHOOK_SECRET';

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---------------------------------------------------------------- helpers

    private function postBankWebhook(array $payload, string $provider = 'hmac')
    {
        $body = (string) json_encode($payload);
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($provider === 'hmac') {
            $server['HTTP_X_BANK_SIGNATURE'] = hash_hmac('sha256', $body, self::BANK_SECRET);
        } else {
            $server['HTTP_AUTHORIZATION'] = 'Apikey ' . config("services.bank_webhook.providers.{$provider}.api_key");
        }

        return $this->call('POST', route('webhooks.bank.handle', ['provider' => $provider]), [], [], [], $server, $body);
    }

    private function posCheckout(Customer $customer, Product $product, array $payments, ?string $clientUuid = null)
    {
        return $this->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'customer_id' => $customer->id,
            'payments' => $payments,
            'client_uuid' => $clientUuid ?? (string) Str::uuid(),
        ])->assertStatus(201);
    }

    /**
     * @return array{0: Province, 1: Ward}
     */
    private function seedLocation(): array
    {
        $province = Province::firstOrCreate(['code' => '79'], ['name' => 'Thành phố Hồ Chí Minh']);
        $ward = Ward::firstOrCreate(['code' => '26734'], ['name' => 'Phường Bến Nghé', 'province_code' => $province->code]);

        return [$province, $ward];
    }

    private function orderPayload(Product $product, int $qty = 2, string $method = 'cod', array $extra = []): array
    {
        [$province, $ward] = $this->seedLocation();

        return array_merge([
            'website_url' => '',
            'customer_name' => 'Nguyễn Minh Khôi',
            'customer_phone' => '0912345678',
            'province_code' => $province->code,
            'ward_code' => $ward->code,
            'address_detail' => '68 Nguyễn Huệ',
            'payment_method' => $method,
            'items' => [['product_id' => $product->id, 'quantity' => $qty]],
        ], $extra);
    }

    private function onlineProduct(int $priceVnd = 180000): Product
    {
        return Product::factory()->create([
            'product_name' => 'Cà phê Cầu Đất ' . Str::random(4),
            'product_code' => 'FX-' . Str::upper(Str::random(8)),
            'product_cost' => 100000,
            'product_price' => $priceVnd,
            'product_quantity' => 100,
            'is_online' => true,
        ]);
    }

    private function makeShipment(Sale $sale, string $provider, string $tracking, string $status, int $codVnd): Shipment
    {
        return Shipment::create([
            'sale_id' => $sale->id,
            'provider' => $provider,
            'tracking_code' => $tracking,
            'status' => $status,
            'shipping_fee' => 0,
            'cod_amount' => $codVnd * 100,
            'fee_payer' => Shipment::FEE_PAYER_BUYER,
            'weight_grams' => 500,
            'receiver_name' => 'Nguyễn Minh Khôi',
            'receiver_phone' => '0912345678',
            'receiver_address' => '68 Nguyễn Huệ',
            'status_history' => [],
        ]);
    }

    private function postShippingWebhook(string $provider, array $payload)
    {
        $body = (string) json_encode($payload);
        $secret = $provider === 'ghn' ? self::GHN_SECRET : self::GHTK_SECRET;

        return $this->call('POST', '/webhooks/shipping/' . $provider, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SHIPPING_SIGNATURE' => hash_hmac('sha256', $body, $secret),
        ], $body);
    }

    private function configureEInvoice(): void
    {
        config([
            'services.einvoice.provider' => 'sandbox_http',
            'services.einvoice.base_url' => 'https://sandbox-einvoice.example.vn/api/v1',
            'services.einvoice.api_key' => 'KEY_123',
            'services.einvoice.secret' => 'SECRET_456',
            'services.einvoice.template_code' => '1/001',
            'services.einvoice.series' => 'C26TAA',
        ]);
    }

    private function completedPosSale(): Sale
    {
        $product = Product::factory()->create(['product_price' => 50000, 'product_quantity' => 50]);
        $res = $this->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payment_method' => 'cash',
            'paid_amount' => 50000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        return Sale::findOrFail($res->json('sale_id'));
    }

    // ------------------------------------------------- 1. split bank + credit

    public function test_bank_webhook_confirms_pos_transfer_of_split_bank_and_credit_sale_without_erasing_debt(): void
    {
        config(['services.bank_webhook.providers.hmac.secret' => self::BANK_SECRET]);
        $this->actingAsAdmin();
        $customer = Customer::factory()->create(['customer_name' => 'Lê Văn Nợ']);
        $product = Product::factory()->create(['product_price' => 120000, 'product_quantity' => 10]);

        // 60k by bank transfer at the POS + 60k on credit (amounts deliberately equal: worst case)
        $checkout = $this->posCheckout($customer, $product, [['method' => 'bank_transfer', 'amount' => 60000]]);
        $sale = Sale::findOrFail($checkout->json('sale_id'));
        $ref = $sale->payment_ref;
        $this->assertSame(60000, (int) $sale->due_amount);

        $this->postBankWebhook(['external_id' => 'TX-SPLIT-1', 'amount' => 60000, 'content' => 'CK ' . $ref])
            ->assertOk()->assertJson(['matched' => true, 'matched_sale_id' => $sale->id]);

        $sale->refresh();
        $this->assertNotNull($sale->bank_confirmed_at);
        $this->assertSame(60000, (int) $sale->due_amount, 'Debt must not be erased by the POS transfer confirmation');
        $this->assertSame('Partial', $sale->payment_status);
        $this->assertSame(1, SalePayment::where('sale_id', $sale->id)->count());
        $this->assertSame(60000 * 100, (int) $customer->fresh()->getRawOriginal('debt_amount'));

        // Later the customer pays the debt by transfer with the same memo -> recorded once, sale settled
        $this->postBankWebhook(['external_id' => 'TX-SPLIT-2', 'amount' => 60000, 'content' => 'tra no ' . $ref])
            ->assertOk()->assertJson(['matched' => true]);

        $sale->refresh();
        $this->assertSame(0, (int) $sale->due_amount);
        $this->assertSame('Paid', $sale->payment_status);
        $this->assertSame(2, SalePayment::where('sale_id', $sale->id)->count());
        $this->assertSame(120000 * 100, (int) SalePayment::where('sale_id', $sale->id)->sum('amount'));
        $this->assertSame(0, (int) $customer->fresh()->getRawOriginal('debt_amount'));

        // A third transfer cannot over-pay
        $this->postBankWebhook(['external_id' => 'TX-SPLIT-3', 'amount' => 60000, 'content' => $ref])
            ->assertOk()->assertJson(['matched' => false]);
        $this->assertSame(2, SalePayment::where('sale_id', $sale->id)->count());
    }

    public function test_bank_webhook_confirms_pos_transfer_when_transfer_and_debt_amounts_differ(): void
    {
        config(['services.bank_webhook.providers.hmac.secret' => self::BANK_SECRET]);
        $this->actingAsAdmin();
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['product_price' => 120000, 'product_quantity' => 10]);

        $sale = Sale::findOrFail($this->posCheckout($customer, $product, [['method' => 'bank_transfer', 'amount' => 70000]])->json('sale_id'));

        $this->postBankWebhook(['external_id' => 'TX-DIFF-1', 'amount' => 70000, 'content' => $sale->payment_ref])
            ->assertOk()->assertJson(['matched' => true]);

        $sale->refresh();
        $this->assertNotNull($sale->bank_confirmed_at);
        $this->assertSame(50000, (int) $sale->due_amount);
        $this->assertSame(1, SalePayment::where('sale_id', $sale->id)->count());
    }

    // ------------------------------------------- 2. batch items / direction

    public function test_bank_webhook_processes_every_item_and_skips_outgoing_transfers(): void
    {
        config(['services.bank_webhook.providers.hmac.secret' => self::BANK_SECRET]);
        $this->actingAsAdmin();
        $customer = Customer::factory()->create();
        $p1 = Product::factory()->create(['product_price' => 120000, 'product_quantity' => 10]);
        $p2 = Product::factory()->create(['product_price' => 80000, 'product_quantity' => 10]);
        $sale1 = Sale::findOrFail($this->posCheckout($customer, $p1, [])->json('sale_id'));
        $sale2 = Sale::findOrFail($this->posCheckout($customer, $p2, [])->json('sale_id'));

        // Only outgoing transfers -> acknowledged, nothing stored
        $this->postBankWebhook(['data' => [
            ['id' => 'OUT-1', 'transferType' => 'out', 'transferAmount' => 120000, 'content' => $sale1->payment_ref],
        ]])->assertOk()->assertJson(['status' => 'ignored']);
        $this->assertSame(0, BankTransaction::count());

        $this->postBankWebhook(['error' => 0, 'data' => [
            ['id' => 'OUT-2', 'transferType' => 'out', 'transferAmount' => 120000, 'content' => $sale1->payment_ref],
            ['id' => 'CASSO-NEG', 'amount' => -120000, 'description' => $sale1->payment_ref],
            ['id' => 'IN-1', 'transferType' => 'in', 'transferAmount' => 120000, 'content' => $sale1->payment_ref],
            ['id' => 'IN-2', 'amount' => 80000, 'description' => 'CK ' . $sale2->payment_ref],
        ]])->assertOk()->assertJsonCount(2, 'results');

        $this->assertSame(['IN-1', 'IN-2'], BankTransaction::orderBy('id')->pluck('external_id')->all());
        $this->assertSame('Paid', $sale1->fresh()->payment_status);
        $this->assertSame('Paid', $sale2->fresh()->payment_status);
    }

    public function test_payos_signature_uses_sorted_data_query_string(): void
    {
        $this->seedBaselineData();
        config(['services.bank_webhook.providers.payos.secret' => 'payos-checksum']);
        $data = ['orderCode' => 123, 'amount' => 3000, 'description' => 'VQRIO123', 'reference' => 'TF230204212323', 'currency' => 'VND', 'counterAccountName' => null];
        $this->assertSame(
            'amount=3000&counterAccountName=&currency=VND&description=VQRIO123&orderCode=123&reference=TF230204212323',
            HmacBankWebhookAdapter::payOsQueryString($data)
        );

        $body = ['code' => '00', 'desc' => 'success', 'success' => true, 'data' => $data,
            'signature' => hash_hmac('sha256', HmacBankWebhookAdapter::payOsQueryString($data), 'payos-checksum')];
        $this->postJson(route('webhooks.bank.handle', ['provider' => 'payos']), $body)->assertOk();
        $this->assertSame('TF230204212323', BankTransaction::firstOrFail()->external_id);

        $body['signature'] = hash_hmac('sha256', (string) json_encode($body), 'payos-checksum');
        $this->postJson(route('webhooks.bank.handle', ['provider' => 'payos']), $body)->assertStatus(401);
    }

    // ------------------------------------- 3. external_id unique per provider

    public function test_same_external_id_from_two_providers_is_stored_twice_but_deduplicated_per_provider(): void
    {
        $this->seedBaselineData();
        config([
            'services.bank_webhook.providers.hmac.secret' => self::BANK_SECRET,
            'services.bank_webhook.providers.sepay.api_key' => 'SEPAY_KEY_1',
        ]);

        $payload = ['external_id' => '100200300', 'amount' => 50000, 'content' => 'khong co ma'];
        $this->postBankWebhook($payload, 'hmac')->assertOk()->assertJson(['status' => 'processed']);
        $this->postBankWebhook($payload, 'sepay')->assertOk()->assertJson(['status' => 'processed']);
        $this->postBankWebhook($payload, 'sepay')->assertOk()->assertJson(['status' => 'duplicate']);

        $this->assertSame(2, BankTransaction::count());
        $this->assertTrue(DB::getSchemaBuilder()->hasIndex('bank_transactions', ['provider', 'external_id'], 'unique'));
        $this->assertFalse(DB::getSchemaBuilder()->hasIndex('bank_transactions', ['external_id'], 'unique'));
    }

    // ----------------------------------------- 4. revenue date on completion

    public function test_completing_online_order_books_sale_on_completion_date_and_keeps_placement_in_created_at(): void
    {
        $admin = $this->createAdminUser();
        $product = $this->onlineProduct();

        Carbon::setTestNow(Carbon::parse('2026-11-28 20:15:00', 'Asia/Ho_Chi_Minh'));
        $sale = app(OnlineOrderService::class)->placeOrder($this->orderPayload($product));

        Carbon::setTestNow(Carbon::parse('2026-12-08 09:30:00', 'Asia/Ho_Chi_Minh'));
        $this->actingAs($admin)->post(route('online-orders.complete', $sale->id), ['collect_payment' => 1])->assertRedirect();

        $sale->refresh();
        $this->assertSame('Completed', $sale->status);
        $this->assertSame('2026-12-08 09:30:00', Carbon::parse($sale->getRawOriginal('date'))->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-28 20:15:00', $sale->created_at->format('Y-m-d H:i:s'));
    }

    // -------------------------------------- 5. cancel with existing payments

    public function test_online_order_paid_by_bank_webhook_cannot_be_cancelled(): void
    {
        config(['services.bank_webhook.providers.hmac.secret' => self::BANK_SECRET]);
        $admin = $this->createAdminUser();
        $product = $this->onlineProduct();
        $sale = app(OnlineOrderService::class)->placeOrder($this->orderPayload($product, 2, 'vietqr'));

        $this->postBankWebhook(['external_id' => 'TX-ONLINE-1', 'amount' => 360000, 'content' => $sale->payment_ref])
            ->assertOk()->assertJson(['matched' => true]);
        $this->assertSame(1, SalePayment::where('sale_id', $sale->id)->count());

        $this->actingAs($admin)->from(route('online-orders.show', $sale->id))
            ->post(route('online-orders.cancel', $sale->id), ['reason' => 'Khách đổi ý'])
            ->assertRedirect()
            ->assertSessionHasErrors('status');

        $sale->refresh();
        $this->assertSame(Sale::STATUS_PENDING, $sale->status);
        $this->assertSame(1, SalePayment::where('sale_id', $sale->id)->count());
        $this->assertSame(360000, (int) $sale->paid_amount);
    }

    // ------------------------------------------ 6. public page leaks nothing

    public function test_public_order_page_hides_internal_note_and_cancel_reason(): void
    {
        $admin = $this->createAdminUser();
        $product = $this->onlineProduct();
        $sale = app(OnlineOrderService::class)->placeOrder($this->orderPayload($product, 1, 'vietqr', ['note' => 'Ghi chú riêng ABC']));

        $this->actingAs($admin)->post(route('online-orders.cancel', $sale->id), ['reason' => 'Khách bom hàng lần 3'])->assertRedirect();
        auth()->logout();

        $this->get(route('shop.orders.show', ['public_token' => $sale->public_order_token]))
            ->assertOk()
            ->assertDontSee('Khách bom hàng lần 3')
            ->assertDontSee('Lý do hủy')
            ->assertDontSee('Ghi chú riêng ABC')
            ->assertDontSee('data-testid="shop-order-vietqr"', false)
            ->assertSee('data-testid="shop-order-cancelled"', false);
    }

    // ------------------------------------------ 7. shipping state machine

    public function test_shipping_webhook_ignores_unknown_backward_and_cross_provider_events(): void
    {
        config([
            'services.shipping.ghn.webhook_secret' => self::GHN_SECRET,
            'services.shipping.ghtk.webhook_secret' => self::GHTK_SECRET,
        ]);
        $product = $this->onlineProduct();
        $service = app(OnlineOrderService::class);
        $sale = $service->confirmOrder($service->placeOrder($this->orderPayload($product)));
        $shipment = $this->makeShipment($sale, 'ghn', 'GHNSM001', Shipment::STATUS_READY_TO_PICK, 360000);

        // Unknown carrier status: ignored, NOT mapped to ready_to_pick
        $this->postShippingWebhook('ghn', ['OrderCode' => 'GHNSM001', 'Status' => 'delivering'])->assertOk()
            ->assertJsonPath('shipment_status', 'delivering');
        $this->postShippingWebhook('ghn', ['OrderCode' => 'GHNSM001', 'Status' => 'some_new_status'])->assertOk()
            ->assertJsonPath('status', 'ignored');
        $this->assertSame(Shipment::STATUS_DELIVERING, $shipment->fresh()->status);

        // Out-of-order older event cannot move it backwards
        $this->postShippingWebhook('ghn', ['OrderCode' => 'GHNSM001', 'Status' => 'picking'])->assertOk()
            ->assertJsonPath('status', 'ignored');
        $this->assertSame(Shipment::STATUS_DELIVERING, $shipment->fresh()->status);

        // Terminal state is final
        $this->postShippingWebhook('ghn', ['OrderCode' => 'GHNSM001', 'Status' => 'delivered'])->assertOk()
            ->assertJsonPath('shipment_status', 'delivered');
        $this->postShippingWebhook('ghn', ['OrderCode' => 'GHNSM001', 'Status' => 'return'])->assertOk()
            ->assertJsonPath('status', 'ignored');
        $this->postShippingWebhook('ghn', ['OrderCode' => 'GHNSM001', 'Status' => 'cancel'])->assertOk()
            ->assertJsonPath('status', 'ignored');
        $this->assertSame(Shipment::STATUS_DELIVERED, $shipment->fresh()->status);

        // Another carrier's webhook never touches a GHN shipment
        $other = $this->makeShipment($sale, 'ghn', 'GHNSM002', Shipment::STATUS_DELIVERING, 0);
        $this->postShippingWebhook('ghtk', ['label_id' => 'GHNSM002', 'status_id' => -1])->assertOk()
            ->assertJsonPath('matched', false);
        $this->assertSame(Shipment::STATUS_DELIVERING, $other->fresh()->status);

        $this->assertFalse(ShippingService::isAllowedStatusTransition('returned', 'delivering'));
        $this->assertTrue(ShippingService::isAllowedStatusTransition('return', 'delivering'));
    }

    // -------------------------------------------------- 8. COD caps

    public function test_cod_amount_is_capped_by_outstanding_due_and_online_cod_completion_uses_reconcile_date(): void
    {
        config(['services.bank_webhook.providers.hmac.secret' => self::BANK_SECRET]);
        $admin = $this->createAdminUser();
        $this->actingAs($admin);
        Http::fake();
        $service = app(OnlineOrderService::class);

        // Creating a shipment with COD above the amount owed is refused
        $saleA = $service->confirmOrder($service->placeOrder($this->orderPayload($this->onlineProduct())));
        $this->postJson(route('sales.shipments.store', $saleA->id), [
            'provider' => 'ghn',
            'cod_amount' => 999000,
        ])->assertStatus(422)->assertJsonValidationErrors(['cod_amount']);
        Http::assertNothingSent();

        // Order paid by bank transfer after the COD shipment was created -> reconcile records NO money,
        // but still closes the shipment out (order completed, reconciled, no receipt voucher).
        $saleB = $service->confirmOrder($service->placeOrder($this->orderPayload($this->onlineProduct(), 2, 'vietqr')));
        $shipmentB = $this->makeShipment($saleB, 'ghn', 'GHNCODB', Shipment::STATUS_DELIVERED, 360000);
        $this->postBankWebhook(['external_id' => 'TX-COD-B', 'amount' => 360000, 'content' => $saleB->payment_ref])
            ->assertOk()->assertJson(['matched' => true]);

        $this->actingAs($admin)->postJson(route('shipments.reconcile-cod', $shipmentB->id))
            ->assertOk()->assertJson(['cash_voucher_id' => null]);
        $this->assertSame(1, SalePayment::where('sale_id', $saleB->id)->count());
        $this->assertSame(360000 * 100, (int) SalePayment::where('sale_id', $saleB->id)->sum('amount'));
        $this->assertNotNull($shipmentB->fresh()->cod_reconciled_at);
        $this->assertNull($shipmentB->fresh()->cash_voucher_id);
        $this->assertSame('Completed', $saleB->fresh()->status);
        $this->assertSame('Paid', $saleB->fresh()->payment_status);
        // Second reconcile is still refused (idempotent)
        $this->actingAs($admin)->postJson(route('shipments.reconcile-cod', $shipmentB->id))->assertStatus(422);

        // Normal COD reconcile of an online order: completes it and books it on the reconcile date
        Carbon::setTestNow(Carbon::parse('2026-11-20 08:00:00', 'Asia/Ho_Chi_Minh'));
        $saleC = $service->confirmOrder($service->placeOrder($this->orderPayload($this->onlineProduct())));
        $shipmentC = $this->makeShipment($saleC, 'ghn', 'GHNCODC', Shipment::STATUS_DELIVERED, 360000);

        Carbon::setTestNow(Carbon::parse('2026-12-08 10:00:00', 'Asia/Ho_Chi_Minh'));
        $this->actingAs($admin)->postJson(route('shipments.reconcile-cod', $shipmentC->id))->assertOk();
        $saleC->refresh();
        $this->assertSame('Completed', $saleC->status);
        $this->assertSame('Paid', $saleC->payment_status);
        $this->assertSame('2026-12-08 10:00:00', Carbon::parse($saleC->getRawOriginal('date'))->format('Y-m-d H:i:s'));
        $this->assertSame(360000 * 100, (int) SalePayment::where('sale_id', $saleC->id)->sum('amount'));
    }

    // -------------------------------------------------- 9. e-invoice claim

    public function test_einvoice_issue_is_refused_while_another_attempt_holds_the_claim(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);
        $this->configureEInvoice();
        Http::fake();

        $sale = $this->completedPosSale();
        EInvoice::create([
            'sale_id' => $sale->id,
            'provider' => 'sandbox_http',
            'idempotency_key' => 'einvoice-sale-' . $sale->id,
            'status' => EInvoice::STATUS_ISSUING,
            'buyer_name' => EInvoice::DEFAULT_BUYER_NAME,
        ]);

        $this->postJson(route('einvoices.issue', $sale->id))->assertStatus(409);
        Http::assertNothingSent();
        $this->assertSame(1, EInvoice::where('sale_id', $sale->id)->count());

        // Abandoned (stale) claim is re-claimed with the SAME idempotency key
        EInvoice::where('sale_id', $sale->id)->update(['updated_at' => now()->subMinutes(30)]);
        Http::fake(['*' => Http::response(['status' => 'issued', 'data' => ['number' => '0000077', 'lookup_code' => 'LK77']], 200)]);
        $this->postJson(route('einvoices.issue', $sale->id))->assertOk()->assertJsonPath('status', 'issued');
        Http::assertSent(fn (HttpRequest $r): bool => $r->header('Idempotency-Key')[0] === 'einvoice-sale-' . $sale->id);
        $this->assertSame(1, EInvoice::where('sale_id', $sale->id)->count());
    }

    public function test_einvoice_reissue_after_cancel_sends_the_versioned_idempotency_key(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);
        $this->configureEInvoice();
        $sale = $this->completedPosSale();

        EInvoice::create([
            'sale_id' => $sale->id,
            'provider' => 'sandbox_http',
            'idempotency_key' => 'einvoice-sale-' . $sale->id,
            'status' => EInvoice::STATUS_CANCELLED,
            'number' => '0000001',
            'buyer_name' => EInvoice::DEFAULT_BUYER_NAME,
        ]);

        Http::fake(['*' => Http::response(['status' => 'issued', 'data' => ['number' => '0000002']], 200)]);
        $this->postJson(route('einvoices.issue', $sale->id))->assertOk();

        $expectedKey = 'einvoice-sale-' . $sale->id . '-v2';
        $this->assertSame($expectedKey, EInvoice::where('status', EInvoice::STATUS_ISSUED)->value('idempotency_key'));
        Http::assertSent(fn (HttpRequest $r): bool => $r->header('Idempotency-Key')[0] === $expectedKey
            && $r['idempotency_key'] === $expectedKey);
    }

    public function test_einvoice_provider_exception_releases_claim_and_sync_auto_issue_job_is_non_fatal(): void
    {
        $this->actingAsAdmin();
        $sale = $this->completedPosSale();

        $this->app->instance(EInvoiceProvider::class, new class extends ConfigurableHttpEInvoiceAdapter {
            public function issue(Sale $sale, ?string $idempotencyKey = null): \Modules\Sale\Support\EInvoiceProviderResult
            {
                throw new \RuntimeException('provider exploded');
            }
        });
        $this->app->forgetInstance(EInvoiceService::class);

        try {
            app(EInvoiceService::class)->issueForSale($sale);
            $this->fail('Exception expected');
        } catch (\RuntimeException $e) {
            $this->assertSame('provider exploded', $e->getMessage());
        }
        $this->assertSame(EInvoice::STATUS_FAILED, EInvoice::where('sale_id', $sale->id)->value('status'));

        // QUEUE_CONNECTION=sync (inline in the checkout / offline-sync request): must not throw
        IssueEInvoiceJob::dispatch($sale->id);
        $this->assertSame(EInvoice::STATUS_FAILED, EInvoice::where('sale_id', $sale->id)->value('status'));
    }

    // ------------------------------------------------ 10. FK restrict

    public function test_deleting_a_sale_with_e_invoices_is_restricted_by_the_database(): void
    {
        $this->actingAsAdmin();
        $sale = $this->completedPosSale();
        EInvoice::create([
            'sale_id' => $sale->id,
            'provider' => 'sandbox_http',
            'idempotency_key' => 'einvoice-sale-' . $sale->id,
            'status' => EInvoice::STATUS_ISSUED,
            'buyer_name' => EInvoice::DEFAULT_BUYER_NAME,
        ]);

        $rule = DB::table('information_schema.REFERENTIAL_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::connection()->getDatabaseName())
            ->where('CONSTRAINT_NAME', 'e_invoices_sale_id_foreign')
            ->value('DELETE_RULE');
        $this->assertSame('RESTRICT', $rule);

        $this->expectException(QueryException::class);
        DB::table('sales')->where('id', $sale->id)->delete();
    }

    // ------------------------------------------------ 11. storefront

    public function test_shop_listing_is_paginated_and_order_submit_is_idempotent(): void
    {
        $this->seedBaselineData();
        for ($i = 0; $i < 50; $i++) {
            $this->onlineProduct(10000 + $i);
        }

        $this->get(route('shop.index'))->assertOk()->assertSee('data-testid="shop-pagination"', false);
        $this->assertCount(2, $this->get(route('shop.index', ['page' => 2]))->viewData('products')->items());

        $product = Product::query()->where('is_online', true)->firstOrFail();
        $payload = $this->orderPayload($product, 1, 'cod', ['idempotency_key' => 'cart-attempt-1234abcd']);

        $first = $this->postJson(route('shop.orders.store'), $payload)->assertStatus(201);
        $second = $this->postJson(route('shop.orders.store'), $payload)->assertStatus(201);

        $this->assertSame($first->json('order.id'), $second->json('order.id'));
        $this->assertSame(1, Sale::where('channel', Sale::CHANNEL_ONLINE)->count());
        $this->assertSame(
            OnlineOrderService::clientUuidFromIdempotencyKey('cart-attempt-1234abcd'),
            Sale::firstOrFail()->client_uuid
        );

        $this->postJson(route('shop.orders.store'), array_merge($payload, ['idempotency_key' => 'cart-attempt-9999zzzz']))
            ->assertStatus(201);
        $this->assertSame(2, Sale::where('channel', Sale::CHANNEL_ONLINE)->count());
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Cashbook\Services\CashbookService;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Province;
use Modules\People\Entities\Ward;
use Modules\People\Services\DebtService;
use Modules\Product\Entities\Product;
use Modules\Sale\Contracts\ShippingProvider;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\Sale\Entities\Shipment;
use Modules\Sale\Services\OnlineOrderService;
use Modules\Sale\Services\Shipping\GhnShippingAdapter;
use Modules\Sale\Services\Shipping\GhtkShippingAdapter;
use Modules\Sale\Support\SensitiveDataMasker;
use Modules\Setting\Entities\Setting;
use Modules\User\Database\Seeders\SampleRolesSeeder;
use Modules\User\Entities\Role;
use Tests\TestCase;

class ShippingIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function configureFakeCarriers(): void
    {
        config([
            'services.shipping.default' => 'ghn',
            'services.shipping.ghn.base_url' => 'https://dev-online-gateway.ghn.vn',
            'services.shipping.ghn.token' => 'GHN_SANDBOX_SECRET_TOKEN_998877',
            'services.shipping.ghn.shop_id' => '195888',
            'services.shipping.ghn.from_district_id' => '1442',
            'services.shipping.ghn.from_ward_code' => '20101',
            'services.shipping.ghn.service_type_id' => 2,
            'services.shipping.ghn.webhook_secret' => 'GHN_WEBHOOK_HMAC_SECRET_112233',
            'services.shipping.ghtk.base_url' => 'https://services-staging.ghtklab.com',
            'services.shipping.ghtk.token' => 'GHTK_SANDBOX_SECRET_TOKEN_665544',
            'services.shipping.ghtk.pick_province' => 'TP. Hồ Chí Minh',
            'services.shipping.ghtk.pick_district' => 'Quận 1',
            'services.shipping.ghtk.pick_address' => '123 Lê Lợi, Phường Bến Nghé',
            'services.shipping.ghtk.pick_name' => 'Cửa hàng Nhà Đòm',
            'services.shipping.ghtk.pick_tel' => '0909123456',
            'services.shipping.ghtk.webhook_secret' => 'GHTK_WEBHOOK_HMAC_SECRET_445566',
        ]);
    }

    /**
     * @return array{0: Province, 1: Ward}
     */
    private function seedSampleLocation(): array
    {
        $province = Province::firstOrCreate(
            ['code' => '79'],
            ['name' => 'Thành phố Hồ Chí Minh']
        );
        $ward = Ward::firstOrCreate(
            ['code' => '26734'],
            [
                'name' => 'Phường Bến Nghé',
                'province_code' => $province->code,
            ]
        );

        return [$province, $ward];
    }

    private function createConfirmedOnlineCodOrder(int $quantity = 2, int $unitPriceVnd = 180000): Sale
    {
        [$province, $ward] = $this->seedSampleLocation();

        static $productSeq = 0;
        $productSeq++;

        $product = Product::factory()->create([
            'product_name' => 'Cà phê Đặc sản Cầu Đất 500g',
            'product_code' => sprintf('CF-CD-%05d', $productSeq),
            'product_cost' => 100000,
            'product_price' => $unitPriceVnd,
            'product_quantity' => 50,
            'is_online' => true,
        ]);

        $onlineOrderService = app(OnlineOrderService::class);
        $sale = $onlineOrderService->placeOrder([
            'website_url' => '',
            'customer_name' => 'Nguyễn Minh Khôi',
            'customer_phone' => '0912345678',
            'province_code' => $province->code,
            'ward_code' => $ward->code,
            'address_detail' => '68 Nguyễn Huệ',
            'payment_method' => 'cod',
            'note' => 'Gọi trước khi giao 15 phút',
            'items' => [
                ['product_id' => $product->id, 'quantity' => $quantity],
            ],
        ]);

        return $onlineOrderService->confirmOrder($sale);
    }

    public function test_unconfigured_ghn_and_ghtk_return_clear_vietnamese_error_and_make_zero_http_requests(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        config([
            'services.shipping.ghn.token' => '',
            'services.shipping.ghn.shop_id' => '',
            'services.shipping.ghtk.token' => '',
        ]);

        Http::fake();

        $sale = $this->createConfirmedOnlineCodOrder(1, 150000);

        foreach (['ghn', 'ghtk'] as $provider) {
            $quoteRes = $this->postJson(route('shipments.quote'), [
                'sale_id' => $sale->id,
                'provider' => $provider,
                'weight_grams' => 500,
            ]);
            $quoteRes->assertStatus(422)
                ->assertJsonPath('message', 'Chưa cấu hình tài khoản hãng vận chuyển');

            $createRes = $this->postJson(route('sales.shipments.store', $sale->id), [
                'provider' => $provider,
                'weight_grams' => 500,
            ]);
            $createRes->assertStatus(422)
                ->assertJsonValidationErrors(['shipping']);
            $this->assertStringContainsString(
                'Chưa cấu hình tài khoản hãng vận chuyển',
                (string) $createRes->json('errors.shipping.0')
            );
        }

        Http::assertNothingSent();
        $this->assertSame(0, Shipment::query()->count());
    }

    public function test_quote_and_create_shipment_for_ghn_and_ghtk_mask_tokens_and_store_bigint_cents(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);
        $this->configureFakeCarriers();

        $this->assertInstanceOf(GhnShippingAdapter::class, app(ShippingProvider::class));
        config(['services.shipping.default' => 'ghtk']);
        $this->assertInstanceOf(GhtkShippingAdapter::class, app(ShippingProvider::class));
        config(['services.shipping.default' => 'ghn']);

        Http::fake([
            'https://dev-online-gateway.ghn.vn/shiip/public-api/v2/shipping-order/fee' => Http::response([
                'code' => 200,
                'message' => 'Success',
                'data' => [
                    'total' => 32000,
                    'service_fee' => 32000,
                ],
            ], 200),
            'https://dev-online-gateway.ghn.vn/shiip/public-api/v2/shipping-order/create' => Http::response([
                'code' => 200,
                'message' => 'Success',
                'data' => [
                    'order_code' => 'GHN88990011',
                    'total_fee' => 32000,
                    'expected_delivery_time' => '2026-12-10T17:00:00Z',
                ],
                'api_token' => 'LEAKED_GHN_RESPONSE_TOKEN',
            ], 200),
            'https://services-staging.ghtklab.com/services/shipment/fee*' => Http::response([
                'success' => true,
                'message' => '',
                'fee' => [
                    'name' => 'area1',
                    'fee' => 28000,
                    'insurance_fee' => 0,
                    'delivery' => true,
                ],
            ], 200),
            'https://services-staging.ghtklab.com/services/shipment/order' => Http::response([
                'success' => true,
                'message' => 'Các đơn hàng đã được add vào hệ thống GHTK thành công.',
                'order' => [
                    'partner_id' => 'SL-GHTK',
                    'label' => 'S21999.MN1.01.778899',
                    'fee' => '28000',
                    'status_id' => 2,
                ],
                'secret_key' => 'LEAKED_GHTK_RESPONSE_SECRET',
            ], 200),
        ]);

        // 1. GHN Quote & Create Shipment (Order total = 2 * 180,000 = 360,000 VND)
        $ghnSale = $this->createConfirmedOnlineCodOrder(2, 180000);

        $ghnQuoteRes = $this->postJson(route('shipments.quote'), [
            'sale_id' => $ghnSale->id,
            'provider' => 'ghn',
            'weight_grams' => 600,
        ]);
        $ghnQuoteRes->assertOk()
            ->assertJsonPath('provider', 'ghn')
            ->assertJsonPath('shipping_fee', 32000);

        $ghnCreateRes = $this->postJson(route('sales.shipments.store', $ghnSale->id), [
            'provider' => 'ghn',
            'weight_grams' => 600,
        ]);
        $ghnCreateRes->assertStatus(201)
            ->assertJsonPath('shipment.provider', 'ghn')
            ->assertJsonPath('shipment.tracking_code', 'GHN88990011')
            ->assertJsonPath('shipment.status', 'ready_to_pick')
            ->assertJsonPath('shipment.shipping_fee', 32000)
            ->assertJsonPath('shipment.cod_amount', 360000);

        // Creating duplicate active shipment on same sale is blocked with 422
        $this->postJson(route('sales.shipments.store', $ghnSale->id), [
            'provider' => 'ghn',
            'weight_grams' => 600,
        ])->assertStatus(422)->assertJsonValidationErrors(['shipment']);

        $ghnShipment = Shipment::query()->where('tracking_code', 'GHN88990011')->firstOrFail();
        $this->assertSame(32000, (int) round((float) $ghnShipment->shipping_fee));
        $this->assertSame(360000, (int) round((float) $ghnShipment->cod_amount));

        // Raw DB checks: BIGINT × 100 & SensitiveDataMasker scrubbed Token!
        $rawGhnRow = DB::table('shipments')->where('id', $ghnShipment->id)->first();
        $this->assertSame(3200000, (int) $rawGhnRow->shipping_fee);
        $this->assertSame(36000000, (int) $rawGhnRow->cod_amount);
        $this->assertStringNotContainsString('GHN_SANDBOX_SECRET_TOKEN_998877', (string) $rawGhnRow->request_payload);
        $this->assertStringNotContainsString('LEAKED_GHN_RESPONSE_TOKEN', (string) $rawGhnRow->response_payload);
        $this->assertSame(SensitiveDataMasker::REDACTED, $ghnShipment->request_payload['headers']['Token']);
        $this->assertSame(SensitiveDataMasker::REDACTED, $ghnShipment->response_payload['api_token']);

        // 2. GHTK Quote & Create Shipment (Order total = 2 * 120,000 = 240,000 VND)
        $ghtkSale = $this->createConfirmedOnlineCodOrder(2, 120000);

        $ghtkQuoteRes = $this->postJson(route('sales.shipments.quote', $ghtkSale->id), [
            'provider' => 'ghtk',
            'weight_grams' => 800,
        ]);
        $ghtkQuoteRes->assertOk()
            ->assertJsonPath('provider', 'ghtk')
            ->assertJsonPath('shipping_fee', 28000);

        $ghtkCreateRes = $this->postJson(route('sales.shipments.store', $ghtkSale->id), [
            'provider' => 'ghtk',
            'weight_grams' => 800,
        ]);
        $ghtkCreateRes->assertStatus(201)
            ->assertJsonPath('shipment.provider', 'ghtk')
            ->assertJsonPath('shipment.tracking_code', 'S21999.MN1.01.778899')
            ->assertJsonPath('shipment.status', 'ready_to_pick')
            ->assertJsonPath('shipment.shipping_fee', 28000)
            ->assertJsonPath('shipment.cod_amount', 240000);

        $ghtkShipment = Shipment::query()->where('tracking_code', 'S21999.MN1.01.778899')->firstOrFail();
        $rawGhtkRow = DB::table('shipments')->where('id', $ghtkShipment->id)->first();
        $this->assertSame(2800000, (int) $rawGhtkRow->shipping_fee);
        $this->assertSame(24000000, (int) $rawGhtkRow->cod_amount);
        $this->assertStringNotContainsString('GHTK_SANDBOX_SECRET_TOKEN_665544', (string) $rawGhtkRow->request_payload);
        $this->assertStringNotContainsString('LEAKED_GHTK_RESPONSE_SECRET', (string) $rawGhtkRow->response_payload);
        $this->assertSame(SensitiveDataMasker::REDACTED, $ghtkShipment->request_payload['headers']['Token']);
        $this->assertSame(SensitiveDataMasker::REDACTED, $ghtkShipment->response_payload['secret_key']);

        // 3. Schema assertion: shipments.shipping_fee & shipments.cod_amount MUST be BIGINT
        $database = DB::connection()->getDatabaseName();
        foreach (['shipping_fee', 'cod_amount'] as $column) {
            $dataType = DB::table('information_schema.COLUMNS')
                ->where('TABLE_SCHEMA', $database)
                ->where('TABLE_NAME', 'shipments')
                ->where('COLUMN_NAME', $column)
                ->value('DATA_TYPE');

            $this->assertSame('bigint', $dataType, "Expected shipments.{$column} to be bigint, got {$dataType}");
        }
    }

    public function test_sync_cancel_shipping_label_a6_k80_and_permissions_work_end_to_end(): void
    {
        $admin = $this->createAdminUser();
        $this->seed(SampleRolesSeeder::class);
        $this->actingAs($admin);
        $this->configureFakeCarriers();

        Setting::query()->update([
            'company_name' => 'Đặc Sản Nhà Đòm',
            'company_phone' => '0909888777',
            'company_address' => '123 Lê Lợi, Quận 1, TP. Hồ Chí Minh',
        ]);
        Cache::forget('settings');

        Http::fake([
            'https://dev-online-gateway.ghn.vn/shiip/public-api/v2/shipping-order/create' => Http::response([
                'code' => 200,
                'data' => [
                    'order_code' => 'GHN77665544',
                    'total_fee' => 35000,
                ],
            ], 200),
            'https://dev-online-gateway.ghn.vn/shiip/public-api/v2/shipping-order/detail' => Http::response([
                'code' => 200,
                'data' => [
                    'order_code' => 'GHN77665544',
                    'status' => 'picking',
                    'total_fee' => 35000,
                    'cod_amount' => 300000,
                ],
            ], 200),
            'https://dev-online-gateway.ghn.vn/shiip/public-api/v2/switch-status/cancel' => Http::response([
                'code' => 200,
                'data' => [
                    ['order_code' => 'GHN77665544', 'result' => true, 'message' => 'OK'],
                ],
            ], 200),
        ]);

        $sale = $this->createConfirmedOnlineCodOrder(2, 150000); // 300,000 VND

        $createRes = $this->postJson(route('sales.shipments.store', $sale->id), [
            'provider' => 'ghn',
            'weight_grams' => 750,
        ])->assertStatus(201);

        $shipment = Shipment::findOrFail((int) $createRes->json('shipment.id'));

        // 1. Track / Sync status -> transitions ready_to_pick -> picking
        $this->postJson(route('shipments.sync', $shipment->id))
            ->assertOk()
            ->assertJsonPath('shipment.status', 'picking');
        $this->assertSame(Shipment::STATUS_PICKING, $shipment->fresh()->status);

        // 2. Render printable shipping label in A6 and K80 formats (200 OK with SVG barcode, QR, sender, receiver, COD)
        foreach (['a6', 'k80'] as $size) {
            $this->get(route('shipments.label', ['shipment' => $shipment->id, 'size' => $size]))
                ->assertOk()
                ->assertSee('GHN77665544')
                ->assertSee('Đặc Sản Nhà Đòm')
                ->assertSee('0909888777')
                ->assertSee('Nguyễn Minh Khôi')
                ->assertSee('0912345678')
                ->assertSee('300.000')
                ->assertSee('data-testid="shipment-label-barcode"', false)
                ->assertSee('data-testid="shipment-label-qr"', false)
                ->assertSee('<svg', false);
        }

        // 3. Admin pages /shipments, /online-orders/{sale}, /sales/{sale} render shipment panel cleanly
        $this->get(route('shipments.index'))
            ->assertOk()
            ->assertSee('GHN77665544')
            ->assertSee('Đang lấy hàng');

        $this->get(route('online-orders.show', $sale->id))
            ->assertOk()
            ->assertSee('data-testid="sale-shipping-panel"', false)
            ->assertSee('GHN77665544');

        $this->get(route('sales.show', $sale->id))
            ->assertOk()
            ->assertSee('data-testid="sale-shipping-panel"', false)
            ->assertSee('GHN77665544');

        // 4. Role & Permission checks: Quản lý has access_shipments & manage_shipments; Thu ngân has access_online_orders, manage_online_orders, access_shipments (no manage_shipments); Thủ kho gets 403
        $managerRole = Role::where('name', SampleRolesSeeder::ROLE_MANAGER)->firstOrFail();
        $this->assertTrue($managerRole->hasPermissionTo('access_online_orders'));
        $this->assertTrue($managerRole->hasPermissionTo('manage_online_orders'));
        $this->assertTrue($managerRole->hasPermissionTo('access_shipments'));
        $this->assertTrue($managerRole->hasPermissionTo('manage_shipments'));

        $cashierRole = Role::where('name', SampleRolesSeeder::ROLE_CASHIER)->firstOrFail();
        $this->assertTrue($cashierRole->hasPermissionTo('access_online_orders'));
        $this->assertTrue($cashierRole->hasPermissionTo('manage_online_orders'));
        $this->assertTrue($cashierRole->hasPermissionTo('access_shipments'));
        $this->assertFalse($cashierRole->hasPermissionTo('manage_shipments'));

        $cashierUser = User::factory()->create(['is_active' => 1]);
        $cashierUser->assignRole(SampleRolesSeeder::ROLE_CASHIER);
        $this->actingAs($cashierUser)->get(route('shipments.index'))->assertOk();
        $this->actingAs($cashierUser)->get(route('shipments.label', $shipment->id))->assertOk();
        $this->actingAs($cashierUser)->postJson(route('shipments.cancel', $shipment->id))->assertForbidden();

        $warehouseUser = User::factory()->create(['is_active' => 1]);
        $warehouseUser->assignRole(SampleRolesSeeder::ROLE_WAREHOUSE);
        $this->actingAs($warehouseUser)->get(route('shipments.index'))->assertForbidden();
        $this->actingAs($warehouseUser)->get(route('shipments.label', $shipment->id))->assertForbidden();

        // 5. Cancel shipment -> transitions picking -> cancelled
        $this->actingAs($admin)->postJson(route('shipments.cancel', $shipment->id), [
            'reason' => 'Đóng gói lại kiện hàng',
        ])->assertOk()
            ->assertJsonPath('shipment.status', 'cancelled');

        $this->assertSame(Shipment::STATUS_CANCELLED, $shipment->fresh()->status);
        $this->assertStringContainsString('Đóng gói lại kiện hàng', (string) $shipment->fresh()->note);
    }

    public function test_signed_webhook_transitions_delivering_to_delivered_rejects_bad_signature_401_and_reconciles_cod_to_cashbook_once(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);
        $this->configureFakeCarriers();

        Http::fake([
            'https://dev-online-gateway.ghn.vn/shiip/public-api/v2/shipping-order/create' => Http::response([
                'code' => 200,
                'data' => [
                    'order_code' => 'GHNCOD500K',
                    'total_fee' => 30000,
                ],
            ], 200),
            'https://services-staging.ghtklab.com/services/shipment/order' => Http::response([
                'success' => true,
                'order' => [
                    'label' => 'S99887.MN1.01.240K',
                    'fee' => '25000',
                    'status_id' => 2,
                ],
            ], 200),
        ]);

        // Order 1 (GHN, fee_payer = 'buyer'): 2 * 250,000 = 500,000 VND COD, shipping_fee = 30,000 VND paid by buyer
        $sale1 = $this->createConfirmedOnlineCodOrder(2, 250000);
        $res1 = $this->postJson(route('sales.shipments.store', $sale1->id), [
            'provider' => 'ghn',
            'fee_payer' => 'buyer',
            'weight_grams' => 500,
        ])->assertStatus(201);
        $shipment1 = Shipment::findOrFail((int) $res1->json('shipment.id'));

        // Attempting COD reconciliation BEFORE shipment is delivered -> 422!
        $this->postJson(route('shipments.reconcile-cod', $shipment1->id))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        // Logout to verify webhook works publicly without auth or CSRF session
        auth()->logout();

        $deliveringBody = (string) json_encode([
            'OrderCode' => 'GHNCOD500K',
            'Status' => 'delivering',
            'TotalFee' => 30000,
            'CODAmount' => 500000,
            'Time' => '2026-12-08T09:15:00+07:00',
        ]);

        // 1. Unknown provider -> 404
        $this->call('POST', '/webhooks/shipping/unknown', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], $deliveringBody)->assertStatus(404);

        // 2. Invalid / tampered HMAC signature -> 401 Unauthorized, status unchanged!
        $this->call('POST', '/webhooks/shipping/ghn', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SHIPPING_SIGNATURE' => 'invalid_signature_abc123',
        ], $deliveringBody)->assertStatus(401);

        $this->assertSame(Shipment::STATUS_READY_TO_PICK, $shipment1->fresh()->status);

        // 3. Valid HMAC signature: ready_to_pick -> delivering (200 processed)
        $validDeliveringSig = hash_hmac('sha256', $deliveringBody, 'GHN_WEBHOOK_HMAC_SECRET_112233');
        $wh1 = $this->call('POST', '/webhooks/shipping/ghn', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SHIPPING_SIGNATURE' => 'sha256=' . $validDeliveringSig,
        ], $deliveringBody);

        $wh1->assertOk()
            ->assertJsonPath('status', 'processed')
            ->assertJsonPath('duplicate', false)
            ->assertJsonPath('shipment_status', 'delivering');
        $this->assertSame(Shipment::STATUS_DELIVERING, $shipment1->fresh()->status);
        $historyCountAfterDelivering = count($shipment1->fresh()->status_history ?? []);

        // 4. Duplicate replay of exact same webhook -> idempotent 200 (duplicate = true, no duplicate history entry!)
        $wh1Dup = $this->call('POST', '/webhooks/shipping/ghn', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SHIPPING_SIGNATURE' => $validDeliveringSig,
        ], $deliveringBody);

        $wh1Dup->assertOk()
            ->assertJsonPath('status', 'duplicate')
            ->assertJsonPath('duplicate', true);
        $this->assertCount($historyCountAfterDelivering, $shipment1->fresh()->status_history ?? []);

        // 5. Valid HMAC signature: delivering -> delivered
        $deliveredBody = (string) json_encode([
            'OrderCode' => 'GHNCOD500K',
            'Status' => 'delivered',
            'TotalFee' => 30000,
            'CODAmount' => 500000,
            'Time' => '2026-12-08T14:30:00+07:00',
            'secret_token' => 'WEBHOOK_EMBEDDED_SECRET',
        ]);
        $validDeliveredSig = hash_hmac('sha256', $deliveredBody, 'GHN_WEBHOOK_HMAC_SECRET_112233');

        $this->call('POST', '/webhooks/shipping/ghn', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SHIPPING_SIGNATURE' => $validDeliveredSig,
        ], $deliveredBody)
            ->assertOk()
            ->assertJsonPath('status', 'processed')
            ->assertJsonPath('shipment_status', 'delivered');

        $shipment1->refresh();
        $this->assertSame(Shipment::STATUS_DELIVERED, $shipment1->status);
        $this->assertNotNull($shipment1->delivered_at);
        $this->assertSame(SensitiveDataMasker::REDACTED, $shipment1->response_payload['secret_token']);

        // 6. Reconcile COD into Cashbook -> updates Sale to Completed/Paid, creates 1 PT- voucher (+500,000 VND)
        $this->actingAs($admin);
        $cashbook = app(CashbookService::class);
        $bankMain = CashAccount::where('code', CashAccount::CODE_BANK_MAIN)->firstOrFail();

        $totalBalanceBefore = $cashbook->balance();
        $bankBalanceBefore = $cashbook->balance($bankMain->id);
        $vouchersBefore = CashVoucher::query()->count();
        $paymentsBefore = SalePayment::query()->count();

        $reconcileRes = $this->postJson(route('shipments.reconcile-cod', $shipment1->id), [
            'payment_method' => 'Bank Transfer',
            'note' => 'Đối soát phiên GHN chiều 08/12',
        ]);

        $reconcileRes->assertOk()
            ->assertJsonPath('sale_status', 'Completed')
            ->assertJsonPath('payment_status', 'Paid')
            ->assertJsonPath('cod_amount', 500000);

        $voucherCode = (string) $reconcileRes->json('cash_voucher_code');
        $this->assertStringStartsWith('PT-', $voucherCode);

        $sale1->refresh();
        $shipment1->refresh();

        $this->assertSame(Sale::STATUS_COMPLETED, $sale1->status);
        $this->assertSame('Paid', $sale1->payment_status);
        $this->assertSame(500000, (int) round((float) $sale1->paid_amount));
        $this->assertSame(0, (int) round((float) $sale1->due_amount));
        $this->assertNotNull($shipment1->cod_reconciled_at);
        $this->assertNotNull($shipment1->cash_voucher_id);

        $this->assertSame($paymentsBefore + 1, SalePayment::query()->count());
        $this->assertSame($vouchersBefore + 1, CashVoucher::query()->count());
        $this->assertSame($totalBalanceBefore + 500000, $cashbook->balance());
        $this->assertSame($bankBalanceBefore + 500000, $cashbook->balance($bankMain->id));

        // 7. Reconciling COD a 2nd time MUST return 422 and NEVER create duplicate voucher or payment!
        $this->postJson(route('shipments.reconcile-cod', $shipment1->id))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['shipment']);

        $this->assertSame($paymentsBefore + 1, SalePayment::query()->count());
        $this->assertSame($vouchersBefore + 1, CashVoucher::query()->count());
        $this->assertSame($totalBalanceBefore + 500000, $cashbook->balance());

        // 8. Order 2 (GHTK, default fee_payer = 'shop'): webhook status_id=5 (delivered) + Reconcile COD auto-records PT- 240k & PC- 25k (affects_pnl=true, fee_voucher_id linked)
        $sale2 = $this->createConfirmedOnlineCodOrder(2, 120000); // 240,000 VND
        $res2 = $this->postJson(route('sales.shipments.store', $sale2->id), [
            'provider' => 'ghtk',
            'fee_payer' => 'shop',
        ])->assertStatus(201);
        $shipment2 = Shipment::findOrFail((int) $res2->json('shipment.id'));

        auth()->logout();
        $ghtkDeliveredBody = (string) json_encode([
            'label_id' => 'S99887.MN1.01.240K',
            'status_id' => 5,
            'fee' => 25000,
            'pick_money' => 240000,
            'action_time' => '2026-12-08 16:00:00',
        ]);
        $ghtkSig = hash_hmac('sha256', $ghtkDeliveredBody, 'GHTK_WEBHOOK_HMAC_SECRET_445566');

        $this->call('POST', '/webhooks/shipping/ghtk', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_GHTK_SIGNATURE' => $ghtkSig,
        ], $ghtkDeliveredBody)->assertOk()->assertJsonPath('shipment_status', 'delivered');

        $this->actingAs($admin);
        $balanceBefore2 = $cashbook->balance();

        $rec2 = $this->postJson(route('shipments.reconcile-cod', $shipment2->id))->assertOk();

        $this->assertStringStartsWith('PT-', (string) $rec2->json('cash_voucher_code'));
        $this->assertStringStartsWith('PC-', (string) $rec2->json('fee_voucher_code'));

        $shipment2->refresh();
        $this->assertNotNull($shipment2->cash_voucher_id);
        $this->assertNotNull($shipment2->fee_voucher_id);

        $feeVoucher = CashVoucher::findOrFail((int) $rec2->json('fee_voucher_id'));
        $this->assertTrue((bool) $feeVoucher->affects_pnl);
        $this->assertSame(25000, (int) round((float) $feeVoucher->amount));
        $this->assertSame($balanceBefore2 + 240000 - 25000, $cashbook->balance());

        // Filter /shipments by provider, status, and cod_status
        $this->get(route('shipments.index', ['provider' => 'ghtk', 'status' => 'delivered', 'cod_status' => 'reconciled']))
            ->assertOk()
            ->assertSee('S99887.MN1.01.240K')
            ->assertSee((string) $rec2->json('fee_voucher_code'));
    }

    public function test_unconfirmed_pending_online_order_is_excluded_from_customer_debt_until_confirmed(): void
    {
        $this->seedBaselineData();
        $customer = Customer::factory()->create([
            'customer_name' => 'Khách Đặt Online COD',
            'customer_phone' => '0938112233',
        ]);

        $pendingOnlineSale = Sale::create([
            'date' => now()->format('Y-m-d H:i:s'),
            'channel' => Sale::CHANNEL_ONLINE,
            'customer_id' => $customer->id,
            'customer_name' => $customer->customer_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 420000 * 100,
            'paid_amount' => 0,
            'due_amount' => 420000 * 100,
            'status' => Sale::STATUS_PENDING,
            'payment_status' => 'Unpaid',
            'payment_method' => 'COD',
        ]);

        $debtService = app(DebtService::class);
        $this->assertSame(0, $debtService->syncCustomerDebt($customer->id));
        $this->assertSame(0, (int) round((float) $customer->fresh()->debt_amount));

        // Once confirmed, due_amount enters customer debt until paid/COD reconciled
        $pendingOnlineSale->update(['status' => Sale::STATUS_CONFIRMED]);
        $this->assertSame(420000, (int) round((float) $customer->fresh()->debt_amount));
    }
}

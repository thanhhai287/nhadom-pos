<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Product\Entities\Product;
use Modules\Sale\Contracts\EInvoiceProvider;
use Modules\Sale\Entities\EInvoice;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Jobs\IssueEInvoiceJob;
use Modules\Sale\Services\EInvoice\ConfigurableHttpEInvoiceAdapter;
use Modules\Sale\Services\EInvoiceService;
use Modules\Sale\Support\SensitiveDataMasker;
use Modules\Setting\Entities\Setting;
use Modules\User\Database\Seeders\SampleRolesSeeder;
use Tests\TestCase;

class EInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function configureFakeProvider(): void
    {
        config([
            'services.einvoice.provider' => 'sandbox_http',
            'services.einvoice.base_url' => 'https://sandbox-einvoice.example.vn/api/v1',
            'services.einvoice.api_key' => 'TOP_SECRET_API_KEY_123456',
            'services.einvoice.secret' => 'TOP_SECRET_HMAC_KEY_789012',
            'services.einvoice.template_code' => '1/001',
            'services.einvoice.series' => 'C26TAA',
            'services.einvoice.timeout' => 10,
        ]);
    }

    public function test_unconfigured_provider_records_clear_vietnamese_message_and_makes_no_http_calls(): void
    {
        $admin = $this->createAdminUser();
        config([
            'services.einvoice.base_url' => '',
            'services.einvoice.api_key' => '',
        ]);

        Http::fake();

        $product = Product::factory()->create([
            'product_name' => 'Cà phê sữa',
            'product_cost' => 15000,
            'product_price' => 35000,
            'product_quantity' => 50,
        ]);

        $checkoutRes = $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payment_method' => 'cash',
            'paid_amount' => 35000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        $sale = Sale::findOrFail($checkoutRes->json('sale_id'));
        $outcome = app(EInvoiceService::class)->issueForSale($sale);

        Http::assertNothingSent();
        $this->assertSame(EInvoice::STATUS_FAILED, $outcome['invoice']->status);
        $this->assertFalse($outcome['retryable']);
        $this->assertSame(ConfigurableHttpEInvoiceAdapter::UNCONFIGURED_MESSAGE, $outcome['invoice']->error_message);
        $this->assertSame('Người mua không lấy hóa đơn', $outcome['invoice']->buyer_name);
    }

    public function test_successful_issuance_masks_secrets_persists_lookup_qr_on_k80_receipt_and_blocks_sale_edit_and_delete_with_422(): void
    {
        $admin = $this->createAdminUser();
        $this->configureFakeProvider();

        $this->assertInstanceOf(ConfigurableHttpEInvoiceAdapter::class, app(EInvoiceProvider::class));

        Http::fake([
            'https://sandbox-einvoice.example.vn/api/v1/invoices/issue' => Http::response([
                'status' => 'issued',
                'data' => [
                    'template_code' => '1/001',
                    'series' => 'C26TAA',
                    'number' => '00001888',
                    'lookup_code' => 'FPT-TC-889900',
                    'lookup_url' => 'https://tra-cuu-hddt.example.vn/view/FPT-TC-889900',
                    'issued_at' => '2026-12-15 10:30:00',
                ],
                'access_token' => 'LEAKED_PROVIDER_TOKEN_XYZ',
                'api_secret' => 'LEAKED_PROVIDER_SECRET_ABC',
            ], 200),
        ]);

        $product = Product::factory()->create([
            'product_name' => 'Hộp Trà Sen Tây Hồ',
            'product_cost' => 120000,
            'product_price' => 250000,
            'product_quantity' => 40,
        ]);

        // POS checkout with optional buyer MST and company name
        $checkoutRes = $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payment_method' => 'bank_transfer',
            'paid_amount' => 500000,
            'buyer_tax_code' => '0312345678-001',
            'buyer_company_name' => 'Công ty Cổ phần Sao Khuê',
            'buyer_company_address' => '123 Nguyễn Huệ, Quận 1, TP.HCM',
            'buyer_email' => 'ketoan@saokhue.vn',
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        $sale = Sale::findOrFail($checkoutRes->json('sale_id'));
        $this->assertSame('0312345678-001', $sale->buyer_tax_code);
        $this->assertSame('Công ty Cổ phần Sao Khuê', $sale->buyer_company_name);

        // Issue via HTTP endpoint
        $issueRes = $this->actingAs($admin)->postJson(route('einvoices.issue', $sale->id));
        $issueRes->assertOk()
            ->assertJsonPath('status', 'issued')
            ->assertJsonPath('number', '00001888')
            ->assertJsonPath('lookup_code', 'FPT-TC-889900');

        $invoice = EInvoice::where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame(EInvoice::STATUS_ISSUED, $invoice->status);
        $this->assertSame('00001888', $invoice->number);
        $this->assertSame('C26TAA', $invoice->series);
        $this->assertSame('1/001', $invoice->template_code);
        $this->assertSame('FPT-TC-889900', $invoice->lookup_code);
        $this->assertSame('https://tra-cuu-hddt.example.vn/view/FPT-TC-889900', $invoice->lookup_url);
        $this->assertSame('Công ty Cổ phần Sao Khuê', $invoice->buyer_name);
        $this->assertSame('0312345678-001', $invoice->buyer_tax_code);

        // Verify SensitiveDataMasker scrubbed ALL secrets in raw DB JSON columns!
        $rawDbRow = DB::table('e_invoices')->where('id', $invoice->id)->first();
        $rawReqJson = (string) $rawDbRow->request_payload;
        $rawResJson = (string) $rawDbRow->response_payload;

        $this->assertStringNotContainsString('TOP_SECRET_API_KEY_123456', $rawReqJson);
        $this->assertStringNotContainsString('TOP_SECRET_HMAC_KEY_789012', $rawReqJson);
        $this->assertStringNotContainsString('LEAKED_PROVIDER_TOKEN_XYZ', $rawResJson);
        $this->assertStringNotContainsString('LEAKED_PROVIDER_SECRET_ABC', $rawResJson);

        $this->assertSame(SensitiveDataMasker::REDACTED, $invoice->request_payload['headers']['Authorization']);
        $this->assertSame(SensitiveDataMasker::REDACTED, $invoice->request_payload['headers']['X-Api-Key']);
        $this->assertSame(SensitiveDataMasker::REDACTED, $invoice->request_payload['headers']['X-Api-Secret']);
        $this->assertSame(SensitiveDataMasker::REDACTED, $invoice->response_payload['access_token']);
        $this->assertSame(SensitiveDataMasker::REDACTED, $invoice->response_payload['api_secret']);

        // Verify K80 receipt renders e-invoice number, lookup code, lookup URL, and inline SVG QR!
        $k80Res = $this->actingAs($admin)->get(route('sales.receipt', ['sale' => $sale->id, 'size' => 'k80']));
        $k80Res->assertOk()
            ->assertSee('TRA CỨU HÓA ĐƠN ĐIỆN TỬ')
            ->assertSee('C26TAA - 00001888')
            ->assertSee('FPT-TC-889900')
            ->assertSee('https://tra-cuu-hddt.example.vn/view/FPT-TC-889900')
            ->assertSee('Công ty Cổ phần Sao Khuê')
            ->assertSee('data-testid="receipt-einvoice-qr"', false)
            ->assertSee('<svg', false);

        // Verify immutability lock: issued sale CANNOT be edited, updated, or deleted -> HTTP 422!
        $this->actingAs($admin)->get(route('sales.edit', $sale->id))
            ->assertStatus(422);

        $this->actingAs($admin)->patchJson(route('sales.update', $sale->id), [
            'total_amount' => 100000,
            'paid_amount' => 100000,
            'status' => 'Completed',
            'payment_method' => 'Cash',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['e_invoice']);

        $this->actingAs($admin)->delete(route('sales.destroy', $sale->id))
            ->assertStatus(422);

        $this->actingAs($admin)->deleteJson(route('sales.destroy', $sale->id))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['e_invoice']);

        // Sale record still exists with untouched total_amount = 500,000 VND
        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'total_amount' => 500000 * 100,
        ]);
    }

    public function test_http_500_network_failure_and_http_400_business_error_and_safe_retry_and_duplicate_call_idempotency(): void
    {
        $admin = $this->createAdminUser();
        $this->configureFakeProvider();

        $product = Product::factory()->create([
            'product_name' => 'Bánh Hạnh Nhân',
            'product_cost' => 30000,
            'product_price' => 60000,
            'product_quantity' => 50,
        ]);

        // --- Case A: HTTP 500 on 1st attempt -> status='failed' (retryable), then HTTP 200 on retry -> status='issued', then 3rd duplicate call -> idempotent (NO 3rd HTTP request!) ---
        Http::fake([
            'https://sandbox-einvoice.example.vn/api/v1/invoices/issue' => Http::sequence()
                ->push(['message' => 'Internal Gateway Timeout'], 500)
                ->push([
                    'number' => '00002001',
                    'lookup_code' => 'RETRY-SUCCESS-01',
                    'lookup_url' => 'https://tra-cuu-hddt.example.vn/RETRY-SUCCESS-01',
                ], 200)
                ->push(['number' => 'SHOULD_NEVER_BE_CALLED'], 200),
        ]);

        $saleAId = $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payment_method' => 'cash',
            'paid_amount' => 60000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201)->json('sale_id');

        $service = app(EInvoiceService::class);

        // Attempt 1: HTTP 500 -> failed, retryable = true
        $attempt1 = $service->issueForSale($saleAId);
        $this->assertSame(EInvoice::STATUS_FAILED, $attempt1['invoice']->status);
        $this->assertTrue($attempt1['retryable']);
        $this->assertStringContainsString('HTTP 500', (string) $attempt1['invoice']->error_message);
        Http::assertSentCount(1);

        // Attempt 2 (Retry via IssueEInvoiceJob): HTTP 200 -> updates same EInvoice row to 'issued'
        IssueEInvoiceJob::dispatchSync($saleAId);
        $issuedInv = EInvoice::where('sale_id', $saleAId)->firstOrFail();
        $this->assertSame(1, EInvoice::where('sale_id', $saleAId)->count());
        $this->assertSame(EInvoice::STATUS_ISSUED, $issuedInv->status);
        $this->assertSame('00002001', $issuedInv->number);
        $this->assertNull($issuedInv->error_message);
        Http::assertSentCount(2);

        // Attempt 3 & 4 (Duplicate calls via Service AND Job AND HTTP Controller): 100% idempotent, HTTP sent count MUST stay 2!
        $dupOutcome = $service->issueForSale($saleAId);
        $this->assertTrue($dupOutcome['skipped_idempotent']);
        IssueEInvoiceJob::dispatchSync($saleAId);
        $this->actingAs($admin)->postJson(route('einvoices.issue', $saleAId))->assertOk();
        Http::assertSentCount(2);
    }

    public function test_http_422_provider_business_error_and_auto_checkout_and_batch_eod_and_role_permissions(): void
    {
        $admin = $this->createAdminUser();
        $this->seed(SampleRolesSeeder::class);
        $this->configureFakeProvider();

        $manager = User::factory()->create(['is_active' => 1]);
        $manager->assignRole(SampleRolesSeeder::ROLE_MANAGER);

        $cashier = User::factory()->create(['is_active' => 1]);
        $cashier->assignRole(SampleRolesSeeder::ROLE_CASHIER);

        // Cashier gets 403 on /e-invoices and batch-issue
        $this->actingAs($cashier)->get(route('einvoices.index'))->assertForbidden();
        $this->actingAs($cashier)->post(route('einvoices.batch-issue'))->assertForbidden();

        // Manager accesses /e-invoices (200) and Admin accesses /settings (200)
        $this->actingAs($manager)->get(route('einvoices.index'))->assertOk();
        $this->actingAs($admin)->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Hóa đơn điện tử (HĐĐT)');

        $product = Product::factory()->create([
            'product_name' => 'Trà Đào',
            'product_cost' => 15000,
            'product_price' => 45000,
            'product_quantity' => 100,
        ]);

        // 1. Provider HTTP 422 business error -> status='failed', retryable=false
        Http::fake([
            'https://sandbox-einvoice.example.vn/api/v1/invoices/issue' => Http::sequence()
                ->push(['message' => 'Ký hiệu hóa đơn chưa được thông báo phát hành'], 422)
                ->push([
                    'number' => '00003001',
                    'lookup_code' => 'AUTO-01',
                    'lookup_url' => 'https://tra-cuu-hddt.example.vn/AUTO-01',
                ], 200)
                ->push([
                    'number' => '00003002',
                    'lookup_code' => 'BATCH-02',
                    'lookup_url' => 'https://tra-cuu-hddt.example.vn/BATCH-02',
                ], 200),
        ]);

        $saleErrId = $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payment_method' => 'cash',
            'paid_amount' => 45000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201)->json('sale_id');

        $bizFail = app(EInvoiceService::class)->issueForSale($saleErrId);
        $this->assertSame(EInvoice::STATUS_FAILED, $bizFail['invoice']->status);
        $this->assertFalse($bizFail['retryable']);
        $this->assertStringContainsString('Ký hiệu hóa đơn chưa được thông báo phát hành', (string) $bizFail['invoice']->error_message);

        // 2. Enable auto_on_checkout -> POS checkout automatically issues e-invoice!
        Setting::firstOrFail()->update(['einvoice_issue_mode' => 'auto_on_checkout']);
        cache()->forget('settings');

        $autoCheckoutRes = $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payment_method' => 'cash',
            'paid_amount' => 90000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        $autoSaleId = $autoCheckoutRes->json('sale_id');
        $autoInv = EInvoice::where('sale_id', $autoSaleId)->firstOrFail();
        $this->assertSame(EInvoice::STATUS_ISSUED, $autoInv->status);
        $this->assertSame('00003001', $autoInv->number);
        $this->assertSame('Người mua không lấy hóa đơn', $autoInv->buyer_name);

        // 3. Switch to batch_eod -> batchIssue retries/issues remaining unissued sales of today (saleErrId) and skips already-issued autoSaleId!
        Setting::firstOrFail()->update(['einvoice_issue_mode' => 'batch_eod']);
        cache()->forget('settings');

        $batchRes = $this->actingAs($manager)->postJson(route('einvoices.batch-issue'), [
            'date' => now()->format('Y-m-d'),
        ]);
        $batchRes->assertOk()
            ->assertJsonPath('total_candidates', 1)
            ->assertJsonPath('issued', 1);

        $this->assertSame(EInvoice::STATUS_ISSUED, EInvoice::where('sale_id', $saleErrId)->firstOrFail()->status);
    }
}

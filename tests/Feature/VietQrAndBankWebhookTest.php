<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\BankTransaction;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\Setting\Support\VietQrBankCatalog;
use Tests\TestCase;

class VietQrAndBankWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_vietqr_bank_catalog_and_url_helper_format_and_25_char_ascii_limit(): void
    {
        $this->seedBaselineData();

        $payload = VietQrBankCatalog::payload();
        $this->assertSame('https://api.vietqr.io/v2/banks', $payload['source']);
        $this->assertSame('2026-12-07', $payload['fetched_at']);
        $this->assertGreaterThan(30, count(VietQrBankCatalog::all()));
        $this->assertNotNull(VietQrBankCatalog::findByBin('970436'));

        $url = vietqr_image_url(
            185000,
            'Thanh toán đơn hàng Nguyễn Văn Đạt #123456789',
            [
                'enabled' => true,
                'bin' => '970436',
                'account_no' => '0123456789',
                'account_name' => 'Nguyễn Văn Đạt',
                'template' => 'compact2',
            ]
        );

        $this->assertNotNull($url);
        $this->assertStringStartsWith('https://img.vietqr.io/image/970436-0123456789-compact2.png?', $url);

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('185000', $query['amount']);
        $this->assertSame('NGUYEN VAN DAT', $query['accountName']);
        $this->assertLessThanOrEqual(25, strlen($query['addInfo']));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9 ]+$/', $query['addInfo']);

        // Returns null when disabled
        $disabledUrl = vietqr_image_url(100000, 'ND12345678', [
            'enabled' => false,
            'bin' => '970436',
            'account_no' => '0123456789',
        ]);
        $this->assertNull($disabledUrl);
    }

    public function test_updating_vietqr_settings_normalizes_account_name_and_clears_settings_cache(): void
    {
        $this->actingAsAdmin();

        $response = $this->patch(route('settings.vietqr.update'), [
            'vietqr_enabled' => '1',
            'bank_bin' => '970415',
            'bank_account_no' => '102 345 6789',
            'bank_account_name' => 'Trần Thị Bích Điệp',
            'vietqr_template' => 'compact2',
        ]);

        $response->assertRedirect(route('settings.index'));

        $freshSettings = settings();
        $this->assertTrue($freshSettings->vietqr_enabled);
        $this->assertSame('970415', $freshSettings->bank_bin);
        $this->assertSame('VietinBank', $freshSettings->bank_short_name);
        $this->assertSame('1023456789', $freshSettings->bank_account_no);
        $this->assertSame('TRAN THI BICH DIEP', $freshSettings->bank_account_name);
    }

    public function test_bank_webhook_rejects_invalid_signature_with_401(): void
    {
        config(['services.bank_webhook.providers.hmac.secret' => 'test-webhook-secret-key']);

        $body = json_encode([
            'external_id' => 'TX-INVALID-01',
            'amount' => 100000,
            'content' => 'NDA1B2C3D4',
        ]);

        $response = $this->call(
            'POST',
            route('webhooks.bank.handle', ['provider' => 'hmac']),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_BANK_SIGNATURE' => 'wrong-signature',
            ],
            $body
        );

        $response->assertStatus(401);
        $this->assertSame(0, BankTransaction::count());
    }

    public function test_bank_webhook_is_idempotent_ignores_amount_mismatch_and_reconciles_exact_match(): void
    {
        $secret = 'super-secret-hmac-2026';
        config(['services.bank_webhook.providers.hmac.secret' => $secret]);

        $this->actingAsAdmin();
        $customer = Customer::factory()->create(['customer_name' => 'Phạm Quốc Bảo']);
        $product = Product::factory()->create(['product_price' => 120000, 'product_quantity' => 10]);

        $clientUuid = 'a1b2c3d4-e5f6-4a7b-8c9d-0123456789ab';
        $expectedRef = 'NDA1B2C3D4';

        // Create an unpaid credit order waiting for 120,000 VND bank transfer
        $checkout = $this->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'customer_id' => $customer->id,
            'payments' => [],
            'client_uuid' => $clientUuid,
        ]);

        $checkout->assertStatus(201)->assertJson([
            'payment_ref' => $expectedRef,
            'due' => 120000,
            'payment_status' => 'Unpaid',
        ]);
        $saleId = $checkout->json('sale_id');

        // Polling status initially false
        $this->getJson(route('app.pos.payment-status', ['paymentRef' => $expectedRef, 'amount' => 120000]))
            ->assertOk()
            ->assertJson(['received' => false]);

        // 1. Webhook with WRONG amount (100,000 instead of 120,000) -> saved, NOT matched
        $mismatchBody = json_encode([
            'external_id' => 'TX-MISMATCH-001',
            'amount' => 100000,
            'account_no' => '0123456789',
            'content' => 'IBFT ' . $expectedRef . ' chuyen khoan',
        ]);
        $mismatchSig = hash_hmac('sha256', $mismatchBody, $secret);

        $this->call(
            'POST',
            route('webhooks.bank.handle', ['provider' => 'hmac']),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_BANK_SIGNATURE' => $mismatchSig,
            ],
            $mismatchBody
        )->assertOk()->assertJson([
            'status' => 'processed',
            'matched' => false,
            'matched_sale_id' => null,
        ]);

        $saleAfterMismatch = Sale::findOrFail($saleId);
        $this->assertSame('Unpaid', $saleAfterMismatch->payment_status);
        $this->assertSame(120000, (int) $saleAfterMismatch->due_amount);

        // 2. Webhook with EXACT amount (120,000) -> auto-reconciles order!
        $exactBody = json_encode([
            'external_id' => 'TX-EXACT-002',
            'amount' => 120000,
            'account_no' => '0123456789',
            'content' => 'MBVCB.998811 ' . $expectedRef . ' thanh toan',
        ]);
        $exactSig = hash_hmac('sha256', $exactBody, $secret);

        $this->call(
            'POST',
            route('webhooks.bank.handle', ['provider' => 'hmac']),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_BANK_SIGNATURE' => $exactSig,
            ],
            $exactBody
        )->assertOk()->assertJson([
            'status' => 'processed',
            'matched' => true,
            'matched_sale_id' => $saleId,
        ]);

        $saleAfterExact = Sale::with('salePayments')->findOrFail($saleId);
        $this->assertSame('Paid', $saleAfterExact->payment_status);
        $this->assertSame(0, (int) $saleAfterExact->due_amount);
        $this->assertSame(120000, (int) $saleAfterExact->paid_amount);
        $this->assertNotNull($saleAfterExact->bank_confirmed_at);
        $this->assertCount(1, $saleAfterExact->salePayments);

        // 3. Duplicate webhook with same external_id -> idempotent, no extra payment
        $this->call(
            'POST',
            route('webhooks.bank.handle', ['provider' => 'hmac']),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_BANK_SIGNATURE' => $exactSig,
            ],
            $exactBody
        )->assertOk()->assertJson([
            'status' => 'duplicate',
            'matched' => true,
            'matched_sale_id' => $saleId,
        ]);

        $this->assertSame(2, BankTransaction::count());
        $this->assertSame(1, SalePayment::where('sale_id', $saleId)->count());

        // Polling status now true
        $this->getJson(route('app.pos.payment-status', ['paymentRef' => $expectedRef, 'amount' => 120000]))
            ->assertOk()
            ->assertJson([
                'received' => true,
                'matched_sale_id' => $saleId,
                'payment_status' => 'Paid',
            ]);

        // Verify bank_transactions.amount is BIGINT
        $database = DB::connection()->getDatabaseName();
        $amountType = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', $database)
            ->where('TABLE_NAME', 'bank_transactions')
            ->where('COLUMN_NAME', 'amount')
            ->value('DATA_TYPE');
        $this->assertSame('bigint', $amountType);
    }
}

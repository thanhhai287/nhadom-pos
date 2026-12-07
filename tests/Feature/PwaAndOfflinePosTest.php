<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\Setting\Entities\Setting;
use Modules\User\Entities\Role;
use Tests\TestCase;

class PwaAndOfflinePosTest extends TestCase
{
    use RefreshDatabase;

    public function test_manifest_webmanifest_uses_store_name_or_defaults_to_nha_dom_pos_with_brand_color_and_icons(): void
    {
        $this->seedBaselineData();

        // 1. When company_name is empty or legacy "Triangle POS", manifest defaults to "Nha Dom POS"
        Setting::query()->update(['company_name' => 'Triangle POS']);
        Cache::forget('settings');

        $defaultRes = $this->get('/manifest.webmanifest');
        $defaultRes->assertStatus(200)
            ->assertJson([
                'name' => 'Nha Dom POS',
                'short_name' => 'Nha Dom POS',
                'theme_color' => '#0e873f',
                'background_color' => '#ffffff',
                'display' => 'standalone',
                'start_url' => '/app/pos',
                'scope' => '/',
            ]);

        $this->assertStringContainsString(
            'application/manifest+json',
            (string) $defaultRes->headers->get('Content-Type')
        );

        $icons = $defaultRes->json('icons');
        $this->assertIsArray($icons);
        $this->assertGreaterThanOrEqual(3, count($icons));
        foreach ($icons as $icon) {
            $this->assertFileExists(public_path(ltrim((string) $icon['src'], '/')));
        }

        // 2. When store owner customizes company_name, manifest reflects the configured store name
        Setting::query()->update(['company_name' => 'Tạp hóa Cô Ba Sài Gòn']);
        Cache::forget('settings');

        $customRes = $this->get('/manifest.webmanifest');
        $customRes->assertStatus(200)
            ->assertJson([
                'name' => 'Tạp hóa Cô Ba Sài Gòn',
                'theme_color' => '#0e873f',
            ]);
    }

    public function test_pos_csrf_token_endpoint_returns_fresh_token_when_authenticated_401_when_guest_and_403_without_pos_permission(): void
    {
        // Guest (expired session) -> always HTTP 401 JSON, never 302 redirect to /login HTML
        $guestRes = $this->get('/app/pos/csrf-token');
        $guestRes->assertStatus(401)
            ->assertJsonStructure(['message']);

        // Authenticated user WITHOUT create_pos_sales -> 403
        $this->seedBaselineData();
        $warehouseRole = Role::firstOrCreate(['name' => 'WarehouseOnly']);
        $warehouseRole->syncPermissions(['access_products']);
        $warehouseUser = User::factory()->create(['is_active' => 1]);
        $warehouseUser->assignRole($warehouseRole);

        $this->actingAs($warehouseUser)
            ->getJson('/app/pos/csrf-token')
            ->assertStatus(403);

        // Authenticated cashier WITH create_pos_sales -> 200 with csrf_token and no-store Cache-Control
        $this->actingAsCashier();
        $okRes = $this->getJson('/app/pos/csrf-token');
        $okRes->assertStatus(200)
            ->assertJsonStructure(['csrf_token']);
        $this->assertNotEmpty($okRes->json('csrf_token'));
        $this->assertStringContainsString('no-store', (string) $okRes->headers->get('Cache-Control'));
    }

    public function test_offline_queue_duplicate_client_uuid_submission_is_idempotent(): void
    {
        $this->actingAsCashier();

        $product = Product::factory()->create([
            'product_name' => 'Bánh quy bơ Danisa',
            'product_code' => 'BK-DANISA',
            'product_price' => 125000,
            'product_quantity' => 20,
        ]);

        $clientUuid = (string) Str::uuid();
        $payload = [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'payments' => [
                ['method' => 'cash', 'amount' => 250000],
            ],
            'client_expected_total' => 250000,
            'is_offline_sync' => true,
            'client_uuid' => $clientUuid,
        ];

        $firstRes = $this->postJson(route('app.pos.checkout'), $payload);
        $firstRes->assertStatus(201)
            ->assertJson([
                'total' => 250000,
                'paid' => 250000,
                'change' => 0,
                'price_changed' => false,
                'client_expected_total' => 250000,
                'price_delta' => 0,
            ]);

        // Simulate retry from offline queue with the exact same client_uuid
        $retryRes = $this->postJson(route('app.pos.checkout'), $payload);
        $retryRes->assertStatus(201)
            ->assertJson([
                'sale_id' => $firstRes->json('sale_id'),
                'reference' => $firstRes->json('reference'),
                'total' => 250000,
            ]);

        $this->assertSame(1, Sale::where('client_uuid', $clientUuid)->count());
        $this->assertSame(1, SalePayment::where('sale_id', $firstRes->json('sale_id'))->count());
        $this->assertSame(18, (int) $product->fresh()->product_quantity);
    }

    public function test_offline_sync_calculates_price_delta_on_price_change_and_rejects_underpaid_offline_order_with_422_metadata(): void
    {
        // Use Admin + named customer to prove offline sync NEVER silently converts price increases into customer debt
        $this->actingAsAdmin();

        $customer = Customer::create([
            'customer_name' => 'Trần Thị Thu Hà',
            'customer_phone' => '0912345678',
            'phone_normalized' => '0912345678',
        ]);

        $product = Product::factory()->create([
            'product_name' => 'Dầu ăn Neptune 2L',
            'product_code' => 'DA-NEPTUNE-2L',
            'product_price' => 90000,
            'product_quantity' => 50,
        ]);

        // Case A: Offline expected 100,000 (2 x 50,000), server price dropped to 45,000 -> actual 90,000 (delta = -10,000)
        $product->update(['product_price' => 45000]);

        $decreaseRes = $this->postJson(route('app.pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
            'client_expected_total' => 100000,
            'is_offline_sync' => true,
            'client_uuid' => (string) Str::uuid(),
        ]);

        $decreaseRes->assertStatus(201)
            ->assertJson([
                'total' => 90000,
                'paid' => 100000,
                'change' => 10000,
                'due' => 0,
                'price_changed' => true,
                'client_expected_total' => 100000,
                'price_delta' => -10000,
            ]);

        // Case B: Offline expected 90,000 (2 x 45,000), customer handed 100,000 bill; server price rose to 48,000 -> actual 96,000 (delta = +6,000, covered by cash)
        $product->update(['product_price' => 48000]);

        $coveredIncreaseRes = $this->postJson(route('app.pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
            'client_expected_total' => 90000,
            'is_offline_sync' => true,
            'client_uuid' => (string) Str::uuid(),
        ]);

        $coveredIncreaseRes->assertStatus(201)
            ->assertJson([
                'total' => 96000,
                'paid' => 100000,
                'change' => 4000,
                'due' => 0,
                'price_changed' => true,
                'client_expected_total' => 90000,
                'price_delta' => 6000,
            ]);

        // Case C: Offline expected 96,000, customer paid exact 96,000; server price rose to 60,000 -> actual 120,000 (shortfall 24,000 -> 422 with price_delta: 24000)
        $product->update(['product_price' => 60000]);
        $conflictUuid = (string) Str::uuid();

        $conflictRes = $this->postJson(route('app.pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 96000]],
            'client_expected_total' => 96000,
            'is_offline_sync' => true,
            'client_uuid' => $conflictUuid,
        ]);

        $conflictRes->assertStatus(422)
            ->assertJson([
                'price_changed' => true,
                'client_expected_total' => 96000,
                'server_total' => 120000,
                'price_delta' => 24000,
            ]);
        $this->assertSame(0, Sale::where('client_uuid', $conflictUuid)->count());
    }
}

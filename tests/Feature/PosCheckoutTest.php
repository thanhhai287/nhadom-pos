<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
use Modules\Setting\Entities\Setting;
use Tests\TestCase;

class PosCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_checkout_calculates_totals_decrements_stock_and_records_payment_method_and_notes(): void
    {
        $this->actingAsCashier();

        $p1 = Product::factory()->create([
            'product_code' => 'CF-SUA-01',
            'product_name' => 'Cà phê sữa đá',
            'product_price' => 25000,
            'product_quantity' => 20,
        ]);
        $p2 = Product::factory()->create([
            'product_code' => 'TRA-DAO-02',
            'product_name' => 'Trà đào cam sả',
            'product_price' => 35000,
            'product_quantity' => 15,
        ]);

        $response = $this->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $p1->id, 'quantity' => 2, 'note' => 'Ít đường, nhiều đá'],
                ['product_id' => $p2->id, 'quantity' => 1, 'note' => null],
            ],
            'customer_id' => null,
            'payment_method' => 'bank_transfer',
            'paid_amount' => 85000,
            'client_uuid' => (string) Str::uuid(),
        ]);

        // Expected total: 2 * 25,000 + 1 * 35,000 = 85,000; exact bank transfer -> change = 0
        $response->assertStatus(201)
            ->assertJsonStructure(['sale_id', 'reference', 'total', 'change', 'print_url'])
            ->assertJson([
                'total' => 85000,
                'change' => 0,
            ]);

        $saleId = $response->json('sale_id');
        $sale = Sale::with(['saleDetails', 'salePayments'])->findOrFail($saleId);

        $this->assertSame(1, (int) $sale->customer_id);
        $this->assertSame('Khách lẻ', $sale->customer_name);
        $this->assertSame(85000, (int) $sale->total_amount);
        $this->assertSame(85000, (int) $sale->paid_amount);
        $this->assertSame('Bank Transfer', $sale->payment_method);

        $detail1 = $sale->saleDetails->firstWhere('product_id', $p1->id);
        $this->assertNotNull($detail1);
        $this->assertSame('CF-SUA-01', $detail1->product_code);
        $this->assertSame(25000, (int) $detail1->price);
        $this->assertSame(25000, (int) $detail1->unit_price);
        $this->assertSame(50000, (int) $detail1->sub_total);
        $this->assertSame('Ít đường, nhiều đá', $detail1->note);

        $detail2 = $sale->saleDetails->firstWhere('product_id', $p2->id);
        $this->assertNotNull($detail2);
        $this->assertSame('TRA-DAO-02', $detail2->product_code);
        $this->assertSame(35000, (int) $detail2->sub_total);

        $this->assertCount(1, $sale->salePayments);
        $payment = $sale->salePayments->first();
        $this->assertSame('Bank Transfer', $payment->payment_method);
        $this->assertSame(85000, (int) $payment->amount);

        $this->assertSame(18, (int) $p1->fresh()->product_quantity);
        $this->assertSame(14, (int) $p2->fresh()->product_quantity);
    }

    public function test_pos_checkout_ignores_forged_client_prices_and_totals(): void
    {
        $this->actingAsAdmin();

        $product = Product::factory()->create([
            'product_price' => 45000,
            'product_quantity' => 10,
        ]);

        $response = $this->postJson(route('app.pos.checkout'), [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'product_price' => 1000,
                    'price' => 1000,
                    'unit_price' => 1000,
                    'sub_total' => 2000,
                ],
            ],
            'total_amount' => 2000,
            'payment_method' => 'cash',
            'paid_amount' => 100000,
            'client_uuid' => (string) Str::uuid(),
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'total' => 90000,
                'change' => 10000,
            ]);

        $sale = Sale::findOrFail($response->json('sale_id'));
        $this->assertSame(90000, (int) $sale->total_amount);
    }

    public function test_pos_checkout_applies_product_percentage_and_fixed_discounts_accurately(): void
    {
        $this->actingAsAdmin();

        $percentProduct = Product::factory()->create([
            'product_price' => 40000,
            'product_is_discount' => 1,
            'product_discount_percentage' => 20, // effective = 32,000
            'product_discount_amount' => 0,
            'product_quantity' => 10,
        ]);

        $fixedProduct = Product::factory()->create([
            'product_price' => 50000,
            'product_is_discount' => 1,
            'product_discount_percentage' => 0,
            'product_discount_amount' => 10000, // effective = 40,000
            'product_quantity' => 10,
        ]);

        // Expected total = 2 * 32,000 + 1 * 40,000 = 104,000
        $response = $this->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $percentProduct->id, 'quantity' => 2],
                ['product_id' => $fixedProduct->id, 'quantity' => 1],
            ],
            'payment_method' => 'cash',
            'paid_amount' => 104000,
            'client_uuid' => (string) Str::uuid(),
        ]);

        $response->assertStatus(201)->assertJson(['total' => 104000, 'change' => 0]);

        $details = SaleDetails::where('sale_id', $response->json('sale_id'))->get()->keyBy('product_id');

        $d1 = $details->get($percentProduct->id);
        $this->assertSame(40000, (int) $d1->price);
        $this->assertSame(32000, (int) $d1->unit_price);
        $this->assertSame(8000, (int) $d1->product_discount_amount);
        $this->assertSame(64000, (int) $d1->sub_total);

        $d2 = $details->get($fixedProduct->id);
        $this->assertSame(50000, (int) $d2->price);
        $this->assertSame(40000, (int) $d2->unit_price);
        $this->assertSame(10000, (int) $d2->product_discount_amount);
        $this->assertSame(40000, (int) $d2->sub_total);
    }

    public function test_pos_checkout_returns_403_for_user_without_create_pos_sales_permission(): void
    {
        $this->seedBaselineData();
        $unprivilegedUser = User::factory()->create(['is_active' => 1]);
        $product = Product::factory()->create(['product_price' => 20000]);

        $response = $this->actingAs($unprivilegedUser)->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
            'payment_method' => 'cash',
            'paid_amount' => 20000,
            'client_uuid' => (string) Str::uuid(),
        ]);

        $response->assertStatus(403);
        $this->assertSame(0, Sale::count());
    }

    public function test_pos_checkout_is_idempotent_on_duplicate_client_uuid(): void
    {
        $this->actingAsAdmin();

        $product = Product::factory()->create([
            'product_price' => 30000,
            'product_quantity' => 10,
        ]);

        $uuid = (string) Str::uuid();
        $payload = [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3],
            ],
            'payment_method' => 'cash',
            'paid_amount' => 100000,
            'client_uuid' => $uuid,
        ];

        $first = $this->postJson(route('app.pos.checkout'), $payload);
        $second = $this->postJson(route('app.pos.checkout'), $payload);

        $first->assertStatus(201);
        $second->assertStatus(201);

        $this->assertSame($first->json('sale_id'), $second->json('sale_id'));
        $this->assertSame($first->json('reference'), $second->json('reference'));
        $this->assertSame(1, Sale::count());
        $this->assertSame(1, SalePayment::count());
        $this->assertSame(7, (int) $product->fresh()->product_quantity);
    }

    public function test_pos_checkout_returns_422_when_paid_amount_is_less_than_total(): void
    {
        $this->actingAsAdmin();

        $product = Product::factory()->create([
            'product_price' => 30000,
            'product_quantity' => 10,
        ]);

        $response = $this->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'payment_method' => 'cash',
            'paid_amount' => 50000, // short by 10,000
            'client_uuid' => (string) Str::uuid(),
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['paid_amount']);

        $this->assertSame(0, Sale::count());
        $this->assertSame(10, (int) $product->fresh()->product_quantity);
    }

    public function test_pos_checkout_rejects_insufficient_stock_when_allow_negative_stock_is_false(): void
    {
        $this->actingAsAdmin();

        Setting::query()->update(['allow_negative_stock' => false]);

        $product = Product::factory()->create([
            'product_name' => 'Bánh tiramisu',
            'product_price' => 35000,
            'product_quantity' => 2,
        ]);

        $response = $this->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3],
            ],
            'payment_method' => 'cash',
            'paid_amount' => 200000,
            'client_uuid' => (string) Str::uuid(),
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['items']);

        $errorMessage = $response->json('errors.items.0');
        $this->assertStringContainsString('Bánh tiramisu', $errorMessage);
        $this->assertSame(0, Sale::count());
        $this->assertSame(2, (int) $product->fresh()->product_quantity);
    }

    public function test_pos_checkout_handles_40_million_vnd_order_accurately(): void
    {
        $this->actingAsAdmin();

        $product = Product::factory()->create([
            'product_price' => 20000000,
            'product_quantity' => 5,
        ]);

        $response = $this->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'payment_method' => 'bank_transfer',
            'paid_amount' => 40000000,
            'client_uuid' => (string) Str::uuid(),
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'total' => 40000000,
                'change' => 0,
            ]);

        $sale = Sale::with('saleDetails')->findOrFail($response->json('sale_id'));
        $this->assertSame(40000000, (int) $sale->total_amount);
        $this->assertSame(40000000, (int) $sale->saleDetails->first()->sub_total);
        $this->assertSame(3, (int) $product->fresh()->product_quantity);
    }

    public function test_legacy_store_sale_route_adapts_payload_to_safe_checkout(): void
    {
        $this->actingAsAdmin();

        $product = Product::factory()->create([
            'product_code' => 'LEGACY-01',
            'product_price' => 28000,
            'product_quantity' => 10,
        ]);

        $response = $this->postJson(route('store-sale'), [
            [
                'shopItems' => [
                    [
                        'id' => $product->id,
                        'product_name' => $product->product_name,
                        'product_price' => 1, // forged price ignored
                        'quantity' => 2,
                    ],
                ],
                'paid_amount' => 60000,
                'total_amount' => 2,
                'payment_method' => 'Cash',
            ],
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'total' => 56000,
                'change' => 4000,
            ]);

        $this->assertSame(8, (int) $product->fresh()->product_quantity);
    }
}

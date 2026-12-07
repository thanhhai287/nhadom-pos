<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Tests\TestCase;

class PosFlexibleCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_combined_line_and_order_discounts_calculate_in_exact_order_and_persist_bigint_values(): void
    {
        $this->actingAsAdmin();

        // Base price 50,000 -> catalog 10% off -> effective_price = 45,000
        $p1 = Product::factory()->create([
            'product_price' => 50000,
            'product_is_discount' => 1,
            'product_discount_percentage' => 10,
            'product_quantity' => 20,
        ]);

        // Effective price = 30,000
        $p2 = Product::factory()->create([
            'product_price' => 30000,
            'product_is_discount' => 0,
            'product_quantity' => 20,
        ]);

        // Line 1: 2 * 45,000 = 90,000; line discount 10% -> -9,000 => 81,000
        // Line 2: 1 * 30,000 = 30,000; line discount 5,000 -> -5,000 => 25,000
        // Items subtotal = 106,000
        // Order discount 10% -> -10,600 => Total payable = 95,400
        $response = $this->postJson(route('app.pos.checkout'), [
            'items' => [
                [
                    'product_id' => $p1->id,
                    'quantity' => 2,
                    'discount' => ['type' => 'percent', 'value' => 10],
                ],
                [
                    'product_id' => $p2->id,
                    'quantity' => 1,
                    'discount' => ['type' => 'amount', 'value' => 5000],
                ],
            ],
            'order_discount' => ['type' => 'percent', 'value' => 10],
            'payments' => [
                ['method' => 'cash', 'amount' => 100000],
            ],
            'client_uuid' => (string) Str::uuid(),
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'total' => 95400,
                'paid' => 100000,
                'change' => 4600,
                'due' => 0,
                'discount_amount' => 10600,
                'payment_status' => 'Paid',
            ]);

        $sale = Sale::with(['saleDetails', 'salePayments'])->findOrFail($response->json('sale_id'));
        $this->assertSame(10, (int) $sale->discount_percentage);
        $this->assertSame(10600, (int) $sale->discount_amount);
        $this->assertSame(95400, (int) $sale->total_amount);
        $this->assertSame(4600, (int) $sale->change_amount);

        $d1 = $sale->saleDetails->firstWhere('product_id', $p1->id);
        $this->assertSame(81000, (int) $d1->sub_total);
        $this->assertSame(9000, (int) $d1->line_discount_amount);
        $this->assertSame('percent', $d1->line_discount_type);

        $d2 = $sale->saleDetails->firstWhere('product_id', $p2->id);
        $this->assertSame(25000, (int) $d2->sub_total);
        $this->assertSame(5000, (int) $d2->line_discount_amount);
        $this->assertSame('amount', $d2->line_discount_type);

        // Raw DB check: × 100 BIGINT storage
        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'discount_amount' => 1060000,
            'total_amount' => 9540000,
            'change_amount' => 460000,
        ]);

        // Net cash collected in SalePayment = 95,400 (not 100,000)
        $this->assertCount(1, $sale->salePayments);
        $this->assertSame(95400, (int) $sale->salePayments->first()->amount);
    }

    public function test_discount_requires_pos_discount_permission(): void
    {
        $cashier = $this->createCashierUser();
        $product = Product::factory()->create(['product_price' => 40000, 'product_quantity' => 10]);

        // Cashier without pos_discount tries line discount -> 422
        $resLine = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'discount' => ['type' => 'amount', 'value' => 5000],
                ],
            ],
            'payments' => [['method' => 'cash', 'amount' => 35000]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $resLine->assertStatus(422)->assertJsonValidationErrors(['discount']);

        // Cashier without pos_discount tries order discount -> 422
        $resOrder = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
            'order_discount' => ['type' => 'percent', 'value' => 10],
            'payments' => [['method' => 'cash', 'amount' => 36000]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $resOrder->assertStatus(422)->assertJsonValidationErrors(['discount']);

        // Grant pos_discount -> succeeds
        $cashier->givePermissionTo('pos_discount');
        $resAllowed = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
            'order_discount' => ['type' => 'amount', 'value' => 10000],
            'payments' => [['method' => 'cash', 'amount' => 30000]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $resAllowed->assertStatus(201)->assertJson(['total' => 30000]);
    }

    public function test_discount_exceeding_value_or_100_percent_returns_422(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->create(['product_price' => 30000, 'product_quantity' => 10]);

        // Line discount > line gross
        $this->postJson(route('app.pos.checkout'), [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'discount' => ['type' => 'amount', 'value' => 35000],
                ],
            ],
            'payments' => [['method' => 'cash', 'amount' => 0]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422);

        // Line percent > 100
        $this->postJson(route('app.pos.checkout'), [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'discount' => ['type' => 'percent', 'value' => 105],
                ],
            ],
            'payments' => [['method' => 'cash', 'amount' => 0]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422);

        // Order discount > items subtotal
        $this->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'order_discount' => ['type' => 'amount', 'value' => 70000],
            'payments' => [['method' => 'cash', 'amount' => 0]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422);

        // Order discount percent > 100
        $this->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'order_discount' => ['type' => 'percent', 'value' => 120],
            'payments' => [['method' => 'cash', 'amount' => 0]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422);

        $this->assertSame(0, Sale::count());
    }

    public function test_multiple_payment_methods_and_cash_only_change_rules(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->create(['product_price' => 50000, 'product_quantity' => 10]);

        // Order total = 150,000. Non-cash = 40,000 (bank) + 30,000 (card) + 20,000 (ewallet) = 90,000.
        // Remaining for cash = 60,000. Customer hands 100,000 cash -> change = 40,000, net cash SalePayment = 60,000.
        $response = $this->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3],
            ],
            'payments' => [
                ['method' => 'bank_transfer', 'amount' => 40000],
                ['method' => 'card', 'amount' => 30000],
                ['method' => 'ewallet', 'amount' => 20000],
                ['method' => 'cash', 'amount' => 100000],
            ],
            'client_uuid' => (string) Str::uuid(),
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'total' => 150000,
                'paid' => 190000,
                'change' => 40000,
                'due' => 0,
                'payment_status' => 'Paid',
            ]);

        $sale = Sale::with('salePayments')->findOrFail($response->json('sale_id'));
        $this->assertSame('Multiple', $sale->payment_method);
        $this->assertSame(40000, (int) $sale->change_amount);
        $this->assertCount(4, $sale->salePayments);

        $byMethod = $sale->salePayments->pluck('amount', 'payment_method')->map(fn ($v) => (int) $v)->all();
        $this->assertSame([
            'Bank Transfer' => 40000,
            'Card' => 30000,
            'E-Wallet' => 20000,
            'Cash' => 60000,
        ], $byMethod);

        // Non-cash exceeding total payable -> 422 (no cash change from bank transfer/card)
        $overflow = $this->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1], // 50,000
            ],
            'payments' => [
                ['method' => 'bank_transfer', 'amount' => 30000],
                ['method' => 'card', 'amount' => 25000], // 55,000 > 50,000
            ],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $overflow->assertStatus(422)->assertJsonValidationErrors(['payments']);
    }

    public function test_sell_on_credit_enforces_real_customer_and_permission_and_sets_payment_status(): void
    {
        $cashier = $this->createCashierUser();
        $realCustomer = Customer::factory()->create(['customer_name' => 'Trần Thị Bích']);
        $product = Product::factory()->create(['product_price' => 100000, 'product_quantity' => 10]);

        // 1. Cashier WITHOUT pos_sell_on_credit + real customer -> 422
        $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'customer_id' => $realCustomer->id,
            'payments' => [['method' => 'cash', 'amount' => 40000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422)->assertJsonValidationErrors(['paid_amount']);

        // Grant pos_sell_on_credit
        $cashier->givePermissionTo('pos_sell_on_credit');

        // 2. Cashier WITH pos_sell_on_credit + Walk-in customer (id = 1) -> 422
        $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'customer_id' => 1,
            'payments' => [['method' => 'cash', 'amount' => 40000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422)->assertJsonValidationErrors(['paid_amount']);

        // 3. Cashier WITH pos_sell_on_credit + Real customer + Partial payment -> 201 Partial
        $partial = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'customer_id' => $realCustomer->id,
            'payments' => [['method' => 'cash', 'amount' => 40000]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $partial->assertStatus(201)->assertJson([
            'total' => 100000,
            'paid' => 40000,
            'due' => 60000,
            'change' => 0,
            'payment_status' => 'Partial',
        ]);

        // 4. Cashier WITH pos_sell_on_credit + Real customer + 0 paid (payments = []) -> 201 Unpaid
        $unpaid = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'customer_id' => $realCustomer->id,
            'payments' => [],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $unpaid->assertStatus(201)->assertJson([
            'total' => 100000,
            'paid' => 0,
            'due' => 100000,
            'change' => 0,
            'payment_status' => 'Unpaid',
        ]);
        $unpaidSale = Sale::with('salePayments')->findOrFail($unpaid->json('sale_id'));
        $this->assertCount(0, $unpaidSale->salePayments);
    }

    public function test_t12_new_monetary_columns_are_bigint(): void
    {
        $database = DB::connection()->getDatabaseName();

        $changeType = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', $database)
            ->where('TABLE_NAME', 'sales')
            ->where('COLUMN_NAME', 'change_amount')
            ->value('DATA_TYPE');
        $this->assertSame('bigint', $changeType);

        $lineDiscType = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', $database)
            ->where('TABLE_NAME', 'sale_details')
            ->where('COLUMN_NAME', 'line_discount_amount')
            ->value('DATA_TYPE');
        $this->assertSame('bigint', $lineDiscType);
    }
}

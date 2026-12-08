<?php

namespace Tests\Feature\Fixes;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Tests\TestCase;

/**
 * Regression tests for findings raised in the lead's final cross-area review.
 */
class LeadReviewFixesTest extends TestCase
{
    use RefreshDatabase;

    private function makeCustomer(): Customer
    {
        return Customer::create([
            'customer_name' => 'Khách ' . Str::random(5),
            'customer_phone' => '09' . random_int(10000000, 99999999),
            'points' => 0,
        ]);
    }

    public function test_sale_payment_cannot_be_edited_or_deleted_once_the_sale_has_returns(): void
    {
        $this->actingAs($this->createAdminUser());
        $customer = $this->makeCustomer();
        $product = Product::factory()->create(['product_price' => 100000, 'product_quantity' => 10]);

        // 200,000 sale paid in full by cash.
        $saleId = $this->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'customer_id' => $customer->id,
            'payments' => [['method' => 'cash', 'amount' => 200000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201)->json('sale_id');
        $sale = Sale::with('saleDetails')->findOrFail($saleId);
        $payment = SalePayment::where('sale_id', $sale->id)->firstOrFail();

        // Return 1 unit -> 100,000 refunded in cash.
        $this->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $sale->id,
            'items' => [['sale_detail_id' => $sale->saleDetails->first()->id, 'quantity' => 1]],
            'refund_method' => 'Cash',
            'reason' => 'Trả 1 cái',
        ])->assertStatus(201);

        $before = $sale->fresh();

        // Deleting the original payment would make the customer "owe" the gross total.
        $this->delete(route('sale-payments.destroy', $payment->id))->assertSessionHasErrors('amount');
        $this->assertNotNull(SalePayment::find($payment->id));

        $this->patch(route('sale-payments.update', $payment->id), [
            'date' => now()->format('Y-m-d'),
            'reference' => 'SUA',
            'amount' => 1000,
            'sale_id' => $sale->id,
            'payment_method' => 'Cash',
        ])->assertSessionHasErrors('amount');

        $after = $sale->fresh();
        $this->assertSame($before->getRawOriginal('due_amount'), $after->getRawOriginal('due_amount'));
        $this->assertSame($before->getRawOriginal('paid_amount'), $after->getRawOriginal('paid_amount'));
        $this->assertSame(200000 * 100, (int) SalePayment::where('sale_id', $sale->id)->sum('amount'));
    }

    public function test_deleting_a_sale_returns_its_matched_bank_transaction_to_the_unmatched_queue(): void
    {
        $this->actingAs($this->createAdminUser());
        $product = Product::factory()->create(['product_price' => 50000, 'product_quantity' => 10]);

        $saleId = $this->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 50000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201)->json('sale_id');

        $txId = DB::table('bank_transactions')->insertGetId([
            'provider' => 'hmac',
            'external_id' => 'TX-DEL-1',
            'payment_ref' => 'NDDEL00001',
            'amount' => 50000 * 100,
            'matched_sale_id' => $saleId,
            'payload' => '{}',
            'processed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->delete(route('sales.destroy', $saleId))->assertRedirect();
        $this->assertNull(Sale::find($saleId));

        $tx = DB::table('bank_transactions')->find($txId);
        $this->assertNull($tx->matched_sale_id);
        $this->assertNull($tx->processed_at);
    }
}

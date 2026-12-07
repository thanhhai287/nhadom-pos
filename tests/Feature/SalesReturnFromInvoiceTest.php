<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\CashShift;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Services\CashShiftService;
use Modules\SalesReturn\Entities\SaleReturn;
use Tests\TestCase;

class SalesReturnFromInvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_returns_enforce_remaining_quantity_restore_stock_and_allocate_line_and_order_discounts_accurately(): void
    {
        $this->actingAsAdmin();

        $p1 = Product::factory()->create([
            'product_name' => 'Cà phê rang xay 500g',
            'product_price' => 100000,
            'product_quantity' => 20,
        ]);
        $p2 = Product::factory()->create([
            'product_name' => 'Trà sen Tây Hồ',
            'product_price' => 50000,
            'product_quantity' => 15,
        ]);

        // Checkout:
        // Line 1: 3 * 100,000 = 300,000, line discount 10% (-30,000) => 270,000
        // Line 2: 2 * 50,000 = 100,000, line discount 10,000 => 90,000
        // Items subtotal = 360,000
        // Order discount = 36,000 (10%) => Total payable = 324,000
        // Proportional net line values:
        // Line 1 net = 270,000 - 27,000 = 243,000 (81,000 / unit)
        // Line 2 net = 90,000 - 9,000 = 81,000 (40,500 / unit)
        $checkout = $this->postJson(route('app.pos.checkout'), [
            'items' => [
                [
                    'product_id' => $p1->id,
                    'quantity' => 3,
                    'discount' => ['type' => 'percent', 'value' => 10],
                ],
                [
                    'product_id' => $p2->id,
                    'quantity' => 2,
                    'discount' => ['type' => 'amount', 'value' => 10000],
                ],
            ],
            'order_discount' => ['type' => 'amount', 'value' => 36000],
            'payments' => [['method' => 'cash', 'amount' => 324000]],
            'client_uuid' => (string) Str::uuid(),
        ]);

        $checkout->assertStatus(201)->assertJson(['total' => 324000]);
        $sale = Sale::with('saleDetails')->findOrFail($checkout->json('sale_id'));
        $detail1 = $sale->saleDetails->firstWhere('product_id', $p1->id);
        $detail2 = $sale->saleDetails->firstWhere('product_id', $p2->id);

        $this->assertSame(17, (int) $p1->fresh()->product_quantity);
        $this->assertSame(13, (int) $p2->fresh()->product_quantity);

        // 1. Partial Return #1: return 1 unit of p1 (81,000) + 1 unit of p2 (40,500) = 121,500
        $ret1 = $this->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $sale->id,
            'items' => [
                ['sale_detail_id' => $detail1->id, 'quantity' => 1],
                ['sale_detail_id' => $detail2->id, 'quantity' => 1],
            ],
            'refund_method' => 'Bank Transfer',
            'reason' => 'Khách đổi sang loại khác',
        ]);

        $ret1->assertStatus(201)->assertJson([
            'total_refund' => 121500,
            'refund_method' => 'Bank Transfer',
        ]);

        $this->assertSame(18, (int) $p1->fresh()->product_quantity);
        $this->assertSame(14, (int) $p2->fresh()->product_quantity);

        // 2. Attempt to return 3 units of p1 (only 2 remaining!) -> 422
        $overReturn = $this->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $sale->id,
            'items' => [
                ['sale_detail_id' => $detail1->id, 'quantity' => 3],
            ],
            'refund_method' => 'Cash',
            'reason' => 'Trả vượt số lượng',
        ]);

        $overReturn->assertStatus(422)->assertJsonValidationErrors(['items']);
        $this->assertSame(18, (int) $p1->fresh()->product_quantity);

        // 3. Partial Return #2: return remaining 2 units of p1 (162,000) + remaining 1 unit of p2 (40,500) = 202,500
        $ret2 = $this->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $sale->id,
            'items' => [
                ['sale_detail_id' => $detail1->id, 'quantity' => 2],
                ['sale_detail_id' => $detail2->id, 'quantity' => 1],
            ],
            'refund_method' => 'Cash',
            'reason' => 'Trả nốt phần còn lại',
        ]);

        $ret2->assertStatus(201)->assertJson([
            'total_refund' => 202500,
        ]);

        // Stock fully restored to initial 20 and 15
        $this->assertSame(20, (int) $p1->fresh()->product_quantity);
        $this->assertSame(15, (int) $p2->fresh()->product_quantity);

        // Total refunded across both vouchers === exact sale.total_amount (324,000)
        $totalCompletedReturnsCents = (int) SaleReturn::completed()->sum('total_amount');
        $this->assertSame(324000 * 100, $totalCompletedReturnsCents);

        // 4. Attempting to return 1 more unit when remaining = 0 -> 422
        $this->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $sale->id,
            'items' => [
                ['sale_detail_id' => $detail1->id, 'quantity' => 1],
            ],
            'refund_method' => 'Cash',
            'reason' => 'Đã trả hết',
        ])->assertStatus(422);
    }

    public function test_cash_refund_reduces_open_cash_shift_expected_cash_and_debt_credit_reduces_sale_due(): void
    {
        $cashier = $this->createCashierUser(['name' => 'Thu Ngân Hoàn Hàng']);
        $cashier->givePermissionTo(['create_sale_returns', 'access_sale_returns', 'show_sale_returns', 'pos_sell_on_credit']);

        $customer = Customer::factory()->create(['customer_name' => 'Đặng Hoàng Nam']);
        $product = Product::factory()->create([
            'product_name' => 'Hộp quà Tết',
            'product_price' => 100000,
            'product_quantity' => 20,
        ]);

        // Open shift with 500,000 opening cash
        $openRes = $this->actingAs($cashier)->postJson(route('app.pos.shift.open'), [
            'opening_cash' => 500000,
        ]);
        $shiftId = $openRes->json('shift.id');

        // Cash sale: 2 * 100,000 = 200,000 paid in cash -> expected_cash = 700,000
        $cashSaleRes = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 200000]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $cashSale = Sale::with('saleDetails')->findOrFail($cashSaleRes->json('sale_id'));
        $cashSaleDetail = $cashSale->saleDetails->first();

        // Return 1 unit refunded in Cash (100,000) -> linked to shiftId, expected_cash becomes 600,000!
        $cashReturnRes = $this->actingAs($cashier)->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $cashSale->id,
            'items' => [['sale_detail_id' => $cashSaleDetail->id, 'quantity' => 1]],
            'refund_method' => 'Cash',
            'reason' => 'Hộp móp góc',
        ]);
        $cashReturnRes->assertStatus(201)->assertJson([
            'total_refund' => 100000,
            'cash_shift_id' => $shiftId,
        ]);

        $shift = CashShift::findOrFail($shiftId);
        $summary = app(CashShiftService::class)->summarizeShift($shift);
        $this->assertSame(100000, $summary['cash_refunds']);
        $this->assertSame(600000, $summary['expected_cash']);

        // Credit sale: 2 * 100,000 = 200,000, paid 100,000 cash + due 100,000 -> expected_cash = 700,000
        $creditSaleRes = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'customer_id' => $customer->id,
            'payments' => [['method' => 'cash', 'amount' => 100000]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $creditSale = Sale::with('saleDetails')->findOrFail($creditSaleRes->json('sale_id'));
        $this->assertSame('Partial', $creditSale->payment_status);
        $this->assertSame(100000, (int) $creditSale->due_amount);

        // Return 1 unit via 'Debt Credit' (100,000) -> reduces creditSale.due_amount to 0 ('Paid'), does NOT reduce shift expected_cash!
        $debtReturnRes = $this->actingAs($cashier)->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $creditSale->id,
            'items' => [['sale_detail_id' => $creditSale->saleDetails->first()->id, 'quantity' => 1]],
            'refund_method' => 'Debt Credit',
            'reason' => 'Khách trả bớt 1 hộp trừ nợ',
        ]);
        $debtReturnRes->assertStatus(201)->assertJson([
            'total_refund' => 100000,
            'refund_method' => 'Debt Credit',
            'cash_shift_id' => null,
        ]);

        $freshCreditSale = $creditSale->fresh();
        $this->assertSame(0, (int) $freshCreditSale->due_amount);
        $this->assertSame('Paid', $freshCreditSale->payment_status);

        $summaryAfterDebtReturn = app(CashShiftService::class)->summarizeShift($shift->fresh());
        $this->assertSame(700000, $summaryAfterDebtReturn['expected_cash']);

        // Web UI routes render 200 for authorized cashier and 403 for unauthorized user
        $this->actingAs($cashier)->get(route('sale-returns.index'))->assertOk();
        $this->actingAs($cashier)->get(route('sale-returns.create', ['reference' => $cashSale->reference]))
            ->assertOk()
            ->assertSee($cashSale->reference);

        $unprivileged = User::factory()->create(['is_active' => 1]);
        $this->actingAs($unprivileged)->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $cashSale->id,
            'items' => [['sale_detail_id' => $cashSaleDetail->id, 'quantity' => 1]],
            'refund_method' => 'Cash',
            'reason' => 'Không có quyền',
        ])->assertStatus(403);
    }
}

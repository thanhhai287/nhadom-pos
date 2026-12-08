<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Tests\TestCase;

class ReceiptPrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_receipt_print_settings_can_be_updated_and_clear_cache(): void
    {
        $this->actingAsAdmin();

        $response = $this->patch(route('settings.receipt.update'), [
            'receipt_paper_size' => 'k57',
            'receipt_show_logo' => '0',
            'receipt_show_address' => '1',
            'receipt_show_phone' => '1',
            'receipt_show_qr' => '1',
            'receipt_auto_print' => '1',
            'receipt_thank_you_message' => 'Xin cảm ơn quý khách đã ủng hộ Nhà Đòm!',
        ]);

        $response->assertRedirect(route('settings.index'));

        $fresh = settings();
        $this->assertSame('k57', $fresh->receipt_paper_size);
        $this->assertFalse($fresh->receipt_show_logo);
        $this->assertTrue($fresh->receipt_auto_print);
        $this->assertSame('Xin cảm ơn quý khách đã ủng hộ Nhà Đòm!', $fresh->receipt_thank_you_message);
    }

    public function test_receipt_route_enforces_permissions_renders_all_sizes_and_survives_deleted_product(): void
    {
        $cashier = $this->createCashierUser(['name' => 'Nguyễn Thu Ngân']);
        $cashier->givePermissionTo(['pos_discount', 'pos_sell_on_credit']);

        $this->actingAsAdmin();
        $this->patch(route('settings.vietqr.update'), [
            'vietqr_enabled' => '1',
            'bank_bin' => '970436',
            'bank_account_no' => '0123456789',
            'bank_account_name' => 'NHA DOM POS',
            'vietqr_template' => 'compact2',
        ]);

        $customer = Customer::factory()->create([
            'customer_name' => 'Hoàng Minh Khoa',
            'customer_phone' => '0909123456',
        ]);

        $product = Product::factory()->create([
            'product_name' => 'Trà sữa nướng trân châu',
            'product_price' => 50000,
            'product_quantity' => 20,
        ]);

        // Checkout as cashier: 2 * 50,000 = 100,000, order discount 5,000 -> total 95,000
        // Payments: 30,000 bank_transfer + 50,000 cash = 80,000 -> due = 15,000
        $checkout = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'note' => '50% đá'],
            ],
            'customer_id' => $customer->id,
            'order_discount' => ['type' => 'amount', 'value' => 5000],
            'payments' => [
                ['method' => 'bank_transfer', 'amount' => 30000],
                ['method' => 'cash', 'amount' => 50000],
            ],
            'client_uuid' => (string) Str::uuid(),
        ]);

        $checkout->assertStatus(201);
        $sale = Sale::findOrFail($checkout->json('sale_id'));

        // Products with sales history can no longer be deleted (inventory history is protected by
        // ON DELETE RESTRICT). Simulate a legacy orphan line (product removed before that rule existed,
        // sale_details.product_id nulled by its FK) -> receipt must still render using $detail->product_name
        \Illuminate\Support\Facades\DB::table('sale_details')
            ->where('sale_id', $sale->id)
            ->update(['product_id' => null]);

        // Unprivileged user without access_sales or create_pos_sales -> 403
        $unprivileged = User::factory()->create(['is_active' => 1]);
        $this->actingAs($unprivileged)
            ->get(route('sales.receipt', ['sale' => $sale->id]))
            ->assertStatus(403);

        // Render K80 with autoprint=1 as cashier
        $k80 = $this->actingAs($cashier)
            ->get(route('sales.receipt', ['sale' => $sale->id, 'size' => 'k80', 'autoprint' => 1]));

        $k80->assertOk()
            ->assertSee('size: 80mm auto', false)
            ->assertSee('HÓA ĐƠN BÁN HÀNG')
            ->assertSee($sale->reference)
            ->assertSee('Nguyễn Thu Ngân')
            ->assertSee('Hoàng Minh Khoa')
            ->assertSee('Trà sữa nướng trân châu')
            ->assertSee('50% đá')
            ->assertSee('Chín mươi lăm nghìn đồng')
            ->assertSee('Chuyển khoản')
            ->assertSee('Tiền mặt')
            ->assertSee('Số còn nợ')
            ->assertSee('https://img.vietqr.io/image/970436-0123456789-compact2.png', false)
            ->assertSee('window.print()', false);

        // Render K57 & A4
        $this->actingAs($cashier)
            ->get(route('sales.receipt', ['sale' => $sale->id, 'size' => 'k57']))
            ->assertOk()
            ->assertSee('size: 57mm auto', false);

        $this->actingAs($cashier)
            ->get(route('sales.receipt', ['sale' => $sale->id, 'size' => 'a4']))
            ->assertOk()
            ->assertSee('size: A4 portrait', false)
            ->assertSee('Người mua hàng');

        // Legacy PDF route names remain registered
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('sales.pdf'));
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('sales.pos.pdf'));
    }
}

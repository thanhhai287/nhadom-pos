<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Cashbook\Entities\CashVoucherType;
use Modules\Cashbook\Services\CashbookService;
use Modules\Expense\Entities\Expense;
use Modules\Expense\Entities\ExpenseCategory;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Supplier;
use Modules\Product\Entities\Product;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\PurchasesReturn\Entities\PurchaseReturnPayment;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\Setting\Entities\Setting;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class CashbookTest extends TestCase
{
    use RefreshDatabase;

    public function test_balances_remain_exact_across_pos_sales_purchases_returns_manual_vouchers_transfers_and_voids(): void
    {
        $admin = $this->createAdminUser(['name' => 'Quản lý Sổ Quỹ']);
        $cashbook = app(CashbookService::class);

        $cashMain = CashAccount::where('code', CashAccount::CODE_CASH_MAIN)->firstOrFail();
        $bankMain = CashAccount::where('code', CashAccount::CODE_BANK_MAIN)->firstOrFail();
        $ewalletMain = CashAccount::where('code', CashAccount::CODE_EWALLET_MAIN)->firstOrFail();

        // Create a dedicated secondary bank account (Vietcombank) with opening balance 1,000,000 VND
        $createAccRes = $this->actingAs($admin)->postJson(route('cashbook.accounts.store'), [
            'code' => 'BANK_VCB',
            'name' => 'Vietcombank Cửa hàng',
            'type' => 'bank',
            'opening_balance' => 1000000,
            'bank_bin' => '970436',
            'account_number' => '0071001234567',
            'account_holder' => 'NHA DOM POS',
            'is_active' => true,
        ]);
        $createAccRes->assertStatus(201);
        $vcbAccount = CashAccount::where('code', 'BANK_VCB')->firstOrFail();

        // Map Bank Transfer -> BANK_VCB in Settings
        $this->actingAs($admin)->patch(route('settings.cashbook.update'), [
            'cash_account_cash_id' => $cashMain->id,
            'cash_account_bank_transfer_id' => $vcbAccount->id,
            'cash_account_card_id' => $bankMain->id,
            'cash_account_ewallet_id' => $ewalletMain->id,
        ])->assertRedirect(route('settings.index'));

        $this->assertSame(1000000, $cashbook->balance($vcbAccount->id));
        $this->assertSame(0, $cashbook->balance($cashMain->id));
        $this->assertSame(1000000, $cashbook->balance());

        // 1. Multi-method POS Sale: 3 items × 100,000 = 300,000 VND
        // Paid: 150,000 bank_transfer (mapped to VCB) + 50,000 ewallet + 120,000 cash (change 20,000 -> net cash 100,000)
        $customer = Customer::factory()->create(['customer_name' => 'Anh Minh', 'customer_phone' => '0912345678']);
        $product = Product::factory()->create(['product_price' => 100000, 'product_cost' => 60000, 'product_quantity' => 50]);

        $posRes = $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
            'payments' => [
                ['method' => 'bank_transfer', 'amount' => 150000],
                ['method' => 'ewallet', 'amount' => 50000],
                ['method' => 'cash', 'amount' => 120000],
            ],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $posRes->assertStatus(201);
        $sale = Sale::findOrFail($posRes->json('sale_id'));

        $this->assertSame(100000, $cashbook->balance($cashMain->id));
        $this->assertSame(1150000, $cashbook->balance($vcbAccount->id));
        $this->assertSame(50000, $cashbook->balance($ewalletMain->id));
        $this->assertSame(1300000, $cashbook->balance());

        // 2. Purchase with Bank Transfer payment 400,000 VND -> PC- from BANK_VCB
        $supplier = Supplier::factory()->create(['supplier_name' => 'NCC Minh Phát']);
        $purchase = Purchase::create([
            'date' => now()->format('Y-m-d H:i:s'),
            'supplier_id' => $supplier->id,
            'supplier_name' => $supplier->supplier_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 400000 * 100,
            'paid_amount' => 400000 * 100,
            'due_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Bank Transfer',
        ]);
        $purchasePayment = PurchasePayment::create([
            'date' => now()->format('Y-m-d H:i:s'),
            'reference' => 'INV/' . $purchase->reference,
            'amount' => 400000,
            'purchase_id' => $purchase->id,
            'payment_method' => 'Bank Transfer',
        ]);

        $this->assertSame(750000, $cashbook->balance($vcbAccount->id));
        $this->assertSame(900000, $cashbook->balance());

        // Deduplication check on CashbookService::record for same (reference_type, reference_id, kind)
        $dupCountBefore = CashVoucher::count();
        $existingVoucher = $cashbook->record([
            'kind' => CashVoucher::KIND_PAYMENT,
            'type_code' => CashVoucherType::CODE_PURCHASE_PAYMENT,
            'cash_account_id' => $vcbAccount->id,
            'amount' => 400000,
            'reference' => $purchasePayment,
        ]);
        $this->assertSame($dupCountBefore, CashVoucher::count());
        $this->assertSame(400000, (int) round($existingVoucher->amount));

        // 3. Supplier refund (PurchaseReturnPayment) 60,000 Cash -> PT- into Cash
        $purchaseReturn = PurchaseReturn::create([
            'date' => now()->format('Y-m-d H:i:s'),
            'supplier_id' => $supplier->id,
            'supplier_name' => $supplier->supplier_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 60000 * 100,
            'paid_amount' => 60000 * 100,
            'due_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
        ]);
        PurchaseReturnPayment::create([
            'date' => now()->format('Y-m-d H:i:s'),
            'reference' => 'INV/' . $purchaseReturn->reference,
            'amount' => 60000,
            'purchase_return_id' => $purchaseReturn->id,
            'payment_method' => 'Cash',
        ]);

        $this->assertSame(160000, $cashbook->balance($cashMain->id));
        $this->assertSame(960000, $cashbook->balance());

        // 4. Customer return (1 unit = 100,000 VND) refunded in Cash -> PC- 100,000 from Cash
        $saleDetail = $sale->saleDetails()->firstOrFail();
        $this->actingAs($admin)->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $sale->id,
            'refund_method' => 'Cash',
            'reason' => 'Khách đổi ý trả 1 sản phẩm',
            'items' => [['sale_detail_id' => $saleDetail->id, 'quantity' => 1]],
        ])->assertStatus(201);

        $this->assertSame(60000, $cashbook->balance($cashMain->id));
        $this->assertSame(860000, $cashbook->balance());

        // 4b. Customer return on a credit sale using 'Debt Credit' -> NO cash voucher created!
        $creditSaleRes = $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 0]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $creditSaleRes->assertStatus(201);
        $creditSale = Sale::findOrFail($creditSaleRes->json('sale_id'));
        $voucherCountBeforeDebtReturn = CashVoucher::count();

        $this->actingAs($admin)->postJson(route('sale-returns.store-from-sale'), [
            'sale_id' => $creditSale->id,
            'refund_method' => 'Debt Credit',
            'reason' => 'Trả hàng cấn trừ nợ',
            'items' => [['sale_detail_id' => $creditSale->saleDetails()->first()->id, 'quantity' => 1]],
        ])->assertStatus(201);

        $this->assertSame($voucherCountBeforeDebtReturn, CashVoucher::count());
        $this->assertSame(860000, $cashbook->balance());

        // 5. Manual Receipt (PT-) 200,000 into Cash & Manual Payment (PC-) 40,000 from Cash + Print A5
        $otherIncomeType = CashVoucherType::where('code', CashVoucherType::CODE_OTHER_INCOME)->firstOrFail();
        $opExpenseType = CashVoucherType::where('code', CashVoucherType::CODE_OPERATING_EXPENSE)->firstOrFail();

        $manualPtRes = $this->actingAs($admin)->postJson(route('cashbook.vouchers.store'), [
            'kind' => 'receipt',
            'type_id' => $otherIncomeType->id,
            'cash_account_id' => $cashMain->id,
            'amount' => 200000,
            'note' => 'Thu bán thùng carton phế liệu',
        ]);
        $manualPtRes->assertStatus(201);
        $manualPtId = $manualPtRes->json('voucher_id');

        $manualPcRes = $this->actingAs($admin)->postJson(route('cashbook.vouchers.store'), [
            'kind' => 'payment',
            'type_id' => $opExpenseType->id,
            'cash_account_id' => $cashMain->id,
            'amount' => 40000,
            'note' => 'Chi mua nước uống cửa hàng',
        ]);
        $manualPcRes->assertStatus(201);
        $manualPcId = $manualPcRes->json('voucher_id');

        // Cash = 60,000 + 200,000 - 40,000 = 220,000; Total = 1,020,000
        $this->assertSame(220000, $cashbook->balance($cashMain->id));
        $this->assertSame(1020000, $cashbook->balance());

        // Print A5 verification
        $this->actingAs($admin)->get(route('cashbook.vouchers.print', $manualPtId))
            ->assertOk()
            ->assertSee('PHIẾU THU')
            ->assertSee('size: A5 landscape', false)
            ->assertSee('Thu bán thùng carton phế liệu')
            ->assertSee(so_tien_bang_chu(200000));

        // 6. Internal Transfer: 120,000 from Cash -> BANK_VCB
        $transferRes = $this->actingAs($admin)->postJson(route('cashbook.transfers.store'), [
            'from_account_id' => $cashMain->id,
            'to_account_id' => $vcbAccount->id,
            'amount' => 120000,
            'note' => 'Nộp tiền mặt vào Vietcombank',
        ]);
        $transferRes->assertStatus(201);

        $outVoucher = CashVoucher::findOrFail($transferRes->json('out_voucher_id'));
        $inVoucher = CashVoucher::findOrFail($transferRes->json('in_voucher_id'));
        $this->assertFalse($outVoucher->affects_pnl);
        $this->assertFalse($inVoucher->affects_pnl);
        $this->assertSame($inVoucher->id, (int) $outVoucher->transfer_pair_id);
        $this->assertSame($outVoucher->id, (int) $inVoucher->transfer_pair_id);

        // Cash = 220,000 - 120,000 = 100,000; VCB = 750,000 + 120,000 = 870,000; Total unchanged = 1,020,000!
        $this->assertSame(100000, $cashbook->balance($cashMain->id));
        $this->assertSame(870000, $cashbook->balance($vcbAccount->id));
        $this->assertSame(1020000, $cashbook->balance());

        // Voiding ONE leg of internal transfer voids BOTH legs atomically + writes activity_log!
        $this->actingAs($admin)->postJson(route('cashbook.vouchers.void', $outVoucher->id), [
            'void_reason' => 'Nhập nhầm số tiền nộp ngân hàng',
        ])->assertOk();

        $this->assertSoftDeleted('cash_vouchers', ['id' => $outVoucher->id, 'void_reason' => 'Nhập nhầm số tiền nộp ngân hàng']);
        $this->assertSoftDeleted('cash_vouchers', ['id' => $inVoucher->id, 'void_reason' => 'Nhập nhầm số tiền nộp ngân hàng']);
        $this->assertSame(220000, $cashbook->balance($cashMain->id));
        $this->assertSame(750000, $cashbook->balance($vcbAccount->id));
        $this->assertSame(1020000, $cashbook->balance());

        $this->assertTrue(
            Activity::query()
                ->where('subject_type', CashVoucher::class)
                ->where('subject_id', $outVoucher->id)
                ->where('event', 'deleted')
                ->exists()
        );

        // 7. Deleting source document (Purchase) automatically voids its PC- voucher (even with DB cascadeOnDelete on purchase_payments)!
        $purchaseVoucher = CashVoucher::query()
            ->where('reference_type', PurchasePayment::class)
            ->where('reference_id', $purchasePayment->id)
            ->firstOrFail();

        $purchase->delete();

        $this->assertSoftDeleted('cash_vouchers', ['id' => $purchaseVoucher->id]);
        $this->assertSame(1150000, $cashbook->balance($vcbAccount->id));
        $this->assertSame(1420000, $cashbook->balance());

        // 7b. Updating and deleting an individual SalePayment updates/voids its PT- voucher
        $ewalletPayment = $sale->salePayments()->where('payment_method', 'E-Wallet')->firstOrFail();
        $ewalletPayment->update(['amount' => 75000]);
        $this->assertSame(75000, $cashbook->balance($ewalletMain->id));
        $this->assertSame(1445000, $cashbook->balance());

        $ewalletPayment->delete();
        $this->assertSame(0, $cashbook->balance($ewalletMain->id));
        $this->assertSame(1370000, $cashbook->balance());

        // 8. Cashbook UI page & BIGINT schema check
        $this->actingAs($admin)->get(route('cashbook.index'))
            ->assertOk()
            ->assertSee('Tồn đầu kỳ')
            ->assertSee('Tổng thu trong kỳ')
            ->assertSee('Tổng chi trong kỳ')
            ->assertSee('Tồn cuối kỳ')
            ->assertSee(format_currency(1370000));

        $database = DB::connection()->getDatabaseName();
        $this->assertSame(
            'bigint',
            DB::table('information_schema.COLUMNS')
                ->where('TABLE_SCHEMA', $database)
                ->where('TABLE_NAME', 'cash_accounts')
                ->where('COLUMN_NAME', 'opening_balance')
                ->value('DATA_TYPE')
        );
        $this->assertSame(
            'bigint',
            DB::table('information_schema.COLUMNS')
                ->where('TABLE_SCHEMA', $database)
                ->where('TABLE_NAME', 'cash_vouchers')
                ->where('COLUMN_NAME', 'amount')
                ->value('DATA_TYPE')
        );
    }

    public function test_migrate_expenses_command_is_idempotent_and_does_not_create_duplicates(): void
    {
        $this->seedBaselineData();
        $cashbook = app(CashbookService::class);

        $category = ExpenseCategory::create([
            'category_name' => 'Tiền điện nước',
            'category_description' => 'Hóa đơn điện nước hằng tháng',
        ]);

        $e1 = Expense::create([
            'category_id' => $category->id,
            'date' => '2026-12-01',
            'details' => 'Tiền điện tháng 11',
            'amount' => 1250000,
        ]);

        $e2 = Expense::create([
            'category_id' => $category->id,
            'date' => '2026-12-03',
            'details' => 'Tiền nước tháng 11',
            'amount' => 350000,
        ]);

        $this->assertSame(0, CashVoucher::count());

        // First run: migrates both expenses
        Artisan::call('cashbook:migrate-expenses');
        $this->assertSame(2, CashVoucher::count());
        $this->assertSame(-1600000, $cashbook->balance());

        $v1 = CashVoucher::where('reference_type', Expense::class)->where('reference_id', $e1->id)->firstOrFail();
        $this->assertTrue($v1->affects_pnl);
        $this->assertSame(1250000, (int) round($v1->amount));

        // Second & third runs: completely idempotent, 0 duplicates (even if one migrated voucher was voided)
        $cashbook->voidVoucher($v1, 'Kiểm tra không tạo lại phiếu đã hủy');

        Artisan::call('cashbook:migrate-expenses');
        Artisan::call('cashbook:migrate-expenses');

        $this->assertSame(2, CashVoucher::withTrashed()->count());
        $this->assertSame(1, CashVoucher::count());
        $this->assertSame(-350000, $cashbook->balance());
    }

    public function test_cash_shift_expected_cash_is_derived_from_cashbook_and_enforces_cashbook_permissions(): void
    {
        $admin = $this->createAdminUser();
        $cashier = $this->createCashierUser(['name' => 'Thu Ngân Ca Tối']);
        $product = Product::factory()->create(['product_price' => 50000, 'product_quantity' => 20]);

        // Cashier without access_cashbook gets 403 on cashbook endpoints
        $this->actingAs($cashier)->get(route('cashbook.index'))->assertStatus(403);
        $this->actingAs($cashier)->postJson(route('cashbook.vouchers.store'), [])->assertStatus(403);

        // Open shift for Admin with 300,000 VND opening cash
        $openRes = $this->actingAs($admin)->postJson(route('app.pos.shift.open'), [
            'opening_cash' => 300000,
        ]);
        $openRes->assertStatus(201);
        $shiftId = $openRes->json('shift.id');

        // POS cash sale: 2 × 50,000 = 100,000 VND
        $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        // Manual cash expense during shift: 35,000 VND (auto-attached to open shift!)
        $cashMain = CashAccount::where('code', CashAccount::CODE_CASH_MAIN)->firstOrFail();
        $opExpenseType = CashVoucherType::where('code', CashVoucherType::CODE_OPERATING_EXPENSE)->firstOrFail();

        $pcRes = $this->actingAs($admin)->postJson(route('cashbook.vouchers.store'), [
            'kind' => 'payment',
            'type_id' => $opExpenseType->id,
            'cash_account_id' => $cashMain->id,
            'amount' => 35000,
            'note' => 'Mua đá bi trong ca tối',
        ]);
        $pcRes->assertStatus(201)->assertJsonPath('cash_shift_id', $shiftId);

        // Expected cash in shift = 300,000 (opening) + 100,000 (sale) - 35,000 (manual PC-) = 365,000!
        $currentRes = $this->actingAs($admin)->getJson(route('app.pos.shift.current'));
        $currentRes->assertOk()
            ->assertJsonPath('summary.other_cash_out', 35000)
            ->assertJsonPath('summary.expected_cash', 365000);

        $closeRes = $this->actingAs($admin)->postJson(route('app.pos.shift.close', ['shift' => $shiftId]), [
            'counted_cash' => 365000,
        ]);
        $closeRes->assertOk()
            ->assertJsonPath('summary.expected_cash', 365000)
            ->assertJsonPath('summary.difference', 0);
    }
}

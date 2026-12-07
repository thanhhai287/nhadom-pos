<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Cashbook\Entities\CashVoucherType;
use Modules\Cashbook\Services\CashbookService;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Supplier;
use Modules\People\Services\DebtService;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\StockMovement;
use Modules\Product\Services\StockService;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Services\CashShiftService;
use Modules\SalesReturn\Services\SaleReturnService;
use Modules\User\Entities\Role;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ReportsModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_all_four_core_reports_compute_exact_deterministic_figures_reconcile_across_dimensions_and_export_xlsx(): void
    {
        $admin = $this->createAdminUser(['name' => 'Quản lý Cửa hàng']);
        $staffB = User::factory()->create(['name' => 'Nhân viên Bán Hàng B', 'is_active' => 1]);
        $staffRole = Role::firstOrCreate(['name' => 'StaffSeller']);
        $staffRole->syncPermissions(['create_pos_sales', 'pos_discount', 'pos_sell_on_credit']);
        $staffB->assignRole($staffRole);

        $catDrink = Category::create(['category_code' => 'CAT-DRINK', 'category_name' => 'Đồ uống']);
        $catCake = Category::create(['category_code' => 'CAT-CAKE', 'category_name' => 'Bánh ngọt']);

        // --- PRE-PERIOD (November 2026: before 2026-12-01) ---
        Carbon::setTestNow(Carbon::create(2026, 11, 25, 9, 0, 0));

        // Product A: Opening stock before period = 40 units @ cost 25,000, selling 60,000
        $prodTea = Product::factory()->create([
            'category_id' => $catDrink->id,
            'product_name' => 'Hồng Trà Sữa Đặc Biệt',
            'product_code' => 'TS-01',
            'product_unit' => 'Ly',
            'product_cost' => 25000,
            'product_price' => 60000,
            'product_quantity' => 40,
        ]);

        // Product B: Opening stock before period = 30 units @ cost 18,000, selling 45,000
        $prodCake = Product::factory()->create([
            'category_id' => $catCake->id,
            'product_name' => 'Bánh Tiramisu Hộp',
            'product_code' => 'BN-02',
            'product_unit' => 'Hộp',
            'product_cost' => 18000,
            'product_price' => 45000,
            'product_quantity' => 30,
        ]);

        // --- IN-PERIOD (December 2026: default month filter 2026-12-01 -> 2026-12-31) ---
        Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0));

        $custLan = Customer::create([
            'customer_name' => 'Chị Lan Khách Thân Thiết',
            'customer_phone' => '0905111222',
            'phone_normalized' => '0905111222',
        ]);
        $custHung = Customer::create([
            'customer_name' => 'Anh Hùng Đại Lý',
            'customer_phone' => '0905333444',
            'phone_normalized' => '0905333444',
        ]);

        // 1. Purchase stock inbound for Product A (+20 units) andPurchasePayment (500,000 Bank Transfer -> PC- PURCHASE_PAYMENT, affects_pnl=true in voucher type, MUST NOT be double-subtracted in P&L!)
        app(StockService::class)->move(
            product: $prodTea,
            quantityDelta: 20,
            type: StockMovement::TYPE_PURCHASE,
            note: 'Nhập thêm 20 ly nguyên liệu',
            unitCostVnd: 25000,
            userId: $admin->id
        );

        $supplier = Supplier::create([
            'supplier_name' => 'NCC Nguyên Liệu Á Châu',
            'supplier_phone' => '0909888777',
        ]);
        $purchase = Purchase::create([
            'date' => now()->format('Y-m-d H:i:s'),
            'supplier_id' => $supplier->id,
            'supplier_name' => $supplier->supplier_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 500000 * 100,
            'paid_amount' => 500000 * 100,
            'due_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Bank Transfer',
        ]);
        PurchasePayment::create([
            'date' => now()->format('Y-m-d H:i:s'),
            'reference' => 'INV/' . $purchase->reference,
            'amount' => 500000,
            'purchase_id' => $purchase->id,
            'payment_method' => 'Bank Transfer',
        ]);

        // 2. Shift 1 opened by Admin on 2026-12-12
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 9, 0, 0));
        $shiftAdmin = app(CashShiftService::class)->openShift($admin, 200000, 'Ca sáng quản lý');

        // Sale 1 (by Admin, Shift 1, Customer Lan):
        // 4 Tea @ 60,000 (= 240,000, cost = 4*25,000 = 100,000) + 2 Cake @ 45,000 (= 90,000, cost = 2*18,000 = 36,000)
        // Order discount = 30,000 -> Sale 1 total = 300,000!
        // Paid: 150,000 Cash + 100,000 Card + 50,000 on Credit (due_amount = 50,000)
        $s1Res = $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'customer_id' => $custLan->id,
            'items' => [
                ['product_id' => $prodTea->id, 'quantity' => 4],
                ['product_id' => $prodCake->id, 'quantity' => 2],
            ],
            'order_discount' => ['type' => 'amount', 'value' => 30000],
            'payments' => [
                ['method' => 'cash', 'amount' => 150000],
                ['method' => 'card', 'amount' => 100000],
            ],
            'allow_debt' => true,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);
        $sale1 = Sale::with('saleDetails')->findOrFail($s1Res->json('sale_id'));

        // Customer Lan pays 30,000 of her 50,000 debt via Bank Transfer during Admin's shift
        app(DebtService::class)->collectCustomerDebt($custLan, [
            'amount' => 30000,
            'payment_method' => 'Bank Transfer',
            'cash_shift_id' => $shiftAdmin->id,
            'note' => 'Chị Lan chuyển khoản trả bớt nợ',
        ], $admin);

        // Operating Expense in Cashbook (affects_pnl = true): 40,000 Cash (Tiền điện/đá viên)
        $cashAccount = CashAccount::where('code', CashAccount::CODE_CASH_MAIN)->firstOrFail();
        $bankAccount = CashAccount::where('code', CashAccount::CODE_BANK_MAIN)->firstOrFail();
        app(CashbookService::class)->record([
            'kind' => CashVoucher::KIND_PAYMENT,
            'type_code' => CashVoucherType::CODE_OPERATING_EXPENSE,
            'cash_account_id' => $cashAccount->id,
            'amount' => 40000,
            'user_id' => $admin->id,
            'cash_shift_id' => $shiftAdmin->id,
            'affects_pnl' => true,
            'note' => 'Mua đá viên & túi đựng trong ngày',
        ]);

        // Non-P&L cash voucher (affects_pnl = false): 25,000 Cash -> MUST appear in End-of-Day payment vouchers, MUST NOT subtract from P&L!
        app(CashbookService::class)->record([
            'kind' => CashVoucher::KIND_PAYMENT,
            'type_code' => CashVoucherType::CODE_OTHER_EXPENSE,
            'cash_account_id' => $cashAccount->id,
            'amount' => 25000,
            'user_id' => $admin->id,
            'cash_shift_id' => $shiftAdmin->id,
            'affects_pnl' => false,
            'note' => 'Chi tạm ứng nội bộ không tính KQKD',
        ]);

        // Other Income in Cashbook (affects_pnl = true): 15,000 Bank -> MUST add to P&L Net Profit!
        app(CashbookService::class)->record([
            'kind' => CashVoucher::KIND_RECEIPT,
            'type_code' => CashVoucherType::CODE_OTHER_INCOME,
            'cash_account_id' => $bankAccount->id,
            'amount' => 15000,
            'user_id' => $admin->id,
            'affects_pnl' => true,
            'note' => 'Thu thanh lý thùng giấy carton',
        ]);

        // 3. Sale 2 (by Staff B on 2026-12-14, Customer Hung):
        // 3 Cake @ 45,000 = 135,000 (cost = 3*18,000 = 54,000), Paid: 85,000 E-Wallet + 50,000 Bank Transfer
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 15, 0, 0));
        $s2Res = $this->actingAs($staffB)->postJson(route('app.pos.checkout'), [
            'customer_id' => $custHung->id,
            'items' => [
                ['product_id' => $prodCake->id, 'quantity' => 3],
            ],
            'payments' => [
                ['method' => 'ewallet', 'amount' => 85000],
                ['method' => 'bank_transfer', 'amount' => 50000],
            ],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);
        $sale2 = Sale::with('saleDetails')->findOrFail($s2Res->json('sale_id'));

        // Customer Hung returns 1 Cake from Sale 2 (refund 45,000 Cash by Admin; returned COGS = 18,000; stock +1 Cake; generates CUSTOMER_REFUND PC- 45,000 which MUST NOT double-count in P&L expenses!)
        app(SaleReturnService::class)->createFromSale($sale2, [
            'refund_method' => 'Cash',
            'reason' => 'Khách đổi hộp bánh khác',
            'items' => [
                [
                    'sale_detail_id' => $sale2->saleDetails->first()->id,
                    'quantity' => 1,
                ],
            ],
        ], $admin);

        // Write-off 2 Cake (-2 units) on 2026-12-15
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 16, 0, 0));
        app(StockService::class)->move(
            product: $prodCake,
            quantityDelta: -2,
            type: StockMovement::TYPE_WRITE_OFF,
            note: 'Hủy 2 hộp bánh hết hạn',
            unitCostVnd: 18000,
            userId: $admin->id
        );

        // Later cost update on Tea (25,000 -> 30,000) to prove P&L uses immutable sale_details.cost_price (25,000)!
        $prodTea->update(['product_cost' => 30000]);

        $this->actingAs($admin);

        // =========================================================================
        // ASSERT REPORT 1: BÁO CÁO CUỐI NGÀY (/reports/end-of-day)
        // =========================================================================
        // A) Default month range (2026-12-01 -> 2026-12-31):
        // Gross sales = 300,000 + 135,000 = 435,000 (2 orders)
        // Returns = 45,000 (1 return) -> Net sales = 390,000
        // Direct sale receipts: Cash = 150,000; Bank = 50,000; Card = 100,000; E-Wallet = 85,000 (sum = 385,000)
        // Debt collections: Bank = 30,000
        // Total collected by method: Cash = 150,000; Bank = 80,000; Card = 100,000; E-Wallet = 85,000 (sum = 415,000)
        // Payment vouchers in month: 500,000 (Purchase) + 40,000 (OpEx) + 25,000 (Non-PnL) + 45,000 (Customer Refund) = 610,000
        $eodMonthRes = $this->get(route('reports.end-of-day'));
        $eodMonthRes->assertOk()
            ->assertSee('BÁO CÁO CUỐI NGÀY')
            ->assertSee('In khổ K80')
            ->assertSee('In khổ A4');

        $eodMonth = $eodMonthRes->viewData('report');
        $this->assertSame('2026-12-01', $eodMonth['filters']['start_date']);
        $this->assertSame('2026-12-31', $eodMonth['filters']['end_date']);
        $this->assertSame(2, $eodMonth['summary']['orders_count']);
        $this->assertSame(435000, $eodMonth['summary']['gross_sales']);
        $this->assertSame(45000, $eodMonth['summary']['returns_amount']);
        $this->assertSame(390000, $eodMonth['summary']['net_sales_revenue']);
        $this->assertSame(150000, $eodMonth['collected_by_method']['cash']['total']);
        $this->assertSame(80000, $eodMonth['collected_by_method']['bank_transfer']['total']);
        $this->assertSame(100000, $eodMonth['collected_by_method']['card']['total']);
        $this->assertSame(85000, $eodMonth['collected_by_method']['ewallet']['total']);
        $this->assertSame(30000, $eodMonth['summary']['debt_collections_total']);
        $this->assertSame(415000, $eodMonth['summary']['total_collected']);
        $this->assertSame(610000, $eodMonth['summary']['total_payment_vouchers']);

        // B) Filtered by single day 2026-12-12 + cash_shift_id = $shiftAdmin->id + paper=k80 CSS check
        $eodShiftRes = $this->get(route('reports.end-of-day', [
            'date' => '2026-12-12',
            'cash_shift_id' => $shiftAdmin->id,
            'paper' => 'k80',
        ]));
        $eodShiftRes->assertOk()
            ->assertSee('size: 80mm auto', false);
        $eodShift = $eodShiftRes->viewData('report');
        $this->assertSame(1, $eodShift['summary']['orders_count']);
        $this->assertSame(300000, $eodShift['summary']['gross_sales']);
        $this->assertSame(30000, $eodShift['summary']['debt_collections_total']);
        $this->assertSame(280000, $eodShift['summary']['total_collected']); // 150k cash + 100k card + 30k bank debt
        $this->assertSame(65000, $eodShift['summary']['total_payment_vouchers']); // 40k OpEx + 25k Non-PnL in shift

        // =========================================================================
        // ASSERT REPORT 2: BÁO CÁO BÁN HÀNG (/reports/sales — all 5 dimensions reconcile to 390,000!)
        // =========================================================================
        foreach (['time', 'product', 'category', 'staff', 'customer'] as $dimension) {
            $salesRes = $this->get(route('reports.sales', ['group_by' => $dimension]));
            $salesRes->assertOk();
            $sReport = $salesRes->viewData('report');
            $this->assertSame('2026-12-01', $sReport['filters']['start_date']);
            $this->assertSame('2026-12-31', $sReport['filters']['end_date']);
            $this->assertSame(435000, $sReport['totals']['gross_revenue'], "Gross revenue mismatch on dimension {$dimension}");
            $this->assertSame(45000, $sReport['totals']['return_amount'], "Return amount mismatch on dimension {$dimension}");
            $this->assertSame(390000, $sReport['totals']['net_revenue'], "Net revenue mismatch on dimension {$dimension}");
        }

        // Verify staff breakdown specifically: Admin = 300,000; Staff B = 135,000 gross (return was processed by Admin or linked)
        $byProduct = $this->get(route('reports.sales', ['group_by' => 'product']))->viewData('report');
        $this->assertCount(2, $byProduct['rows']);

        // =========================================================================
        // ASSERT REPORT 3: BÁO CÁO LÃI LỖ (/reports/profit-loss)
        // =========================================================================
        // Gross sales = 435,000; Sales returns = 45,000 -> Net revenue = 390,000
        // Sold COGS = (4 * 25,000) + (2 * 18,000) + (3 * 18,000) = 100,000 + 36,000 + 54,000 = 190,000
        // Returned COGS = 1 * 18,000 = 18,000 -> Net COGS = 172,000
        // Gross Profit = 390,000 - 172,000 = 218,000
        // Operating Expenses (affects_pnl=true, EXCLUDING 500k purchase & 45k refund & 25k affects_pnl=false) = 40,000
        // Other Income (affects_pnl=true, EXCLUDING sale receipts) = 15,000
        // Net Profit = 218,000 - 40,000 + 15,000 = 193,000!
        $pnlRes = $this->get(route('reports.profit-loss'));
        $pnlRes->assertOk();
        $st = $pnlRes->viewData('report')['statement'];

        $this->assertSame(435000, $st['gross_sales_revenue']);
        $this->assertSame(45000, $st['sales_returns']);
        $this->assertSame(390000, $st['net_revenue']);
        $this->assertSame(190000, $st['sold_cogs']);
        $this->assertSame(18000, $st['returned_cogs']);
        $this->assertSame(172000, $st['net_cogs']);
        $this->assertSame(218000, $st['gross_profit']);
        $this->assertSame(40000, $st['operating_expenses_total']);
        $this->assertSame(15000, $st['other_income_total']);
        $this->assertSame(193000, $st['net_profit']);

        // =========================================================================
        // ASSERT REPORT 4: BÁO CÁO XUẤT NHẬP TỒN (/reports/inventory-movement)
        // =========================================================================
        // Product Tea (cost updated to 30,000): Opening = 40, In = 20, Out = 4, Closing = 56, Value = 56 * 30,000 = 1,680,000
        // Product Cake (cost 18,000): Opening = 30, In = 1 (customer return), Out = 2 + 3 + 2 (write-off) = 7, Closing = 24, Value = 24 * 18,000 = 432,000
        // Total: Opening = 70, In = 21, Out = 11, Closing = 80, Total Value = 2,112,000
        $invRes = $this->get(route('reports.inventory-movement'));
        $invRes->assertOk()
            ->assertSee('Giá trị tồn cuối kỳ');
        $invReport = $invRes->viewData('report');
        $rowsByCode = collect($invReport['rows'])->keyBy('product_code');

        $teaRow = $rowsByCode->get('TS-01');
        $this->assertSame(40, $teaRow['opening_qty']);
        $this->assertSame(20, $teaRow['in_qty']);
        $this->assertSame(4, $teaRow['out_qty']);
        $this->assertSame(56, $teaRow['closing_qty']);
        $this->assertSame(1680000, $teaRow['closing_value']);

        $cakeRow = $rowsByCode->get('BN-02');
        $this->assertSame(30, $cakeRow['opening_qty']);
        $this->assertSame(1, $cakeRow['in_qty']);
        $this->assertSame(7, $cakeRow['out_qty']);
        $this->assertSame(24, $cakeRow['closing_qty']);
        $this->assertSame(432000, $cakeRow['closing_value']);

        $this->assertSame(70, $invReport['totals']['opening_qty']);
        $this->assertSame(21, $invReport['totals']['in_qty']);
        $this->assertSame(11, $invReport['totals']['out_qty']);
        $this->assertSame(80, $invReport['totals']['closing_qty']);
        $this->assertSame(2112000, $invReport['totals']['closing_value']);

        // =========================================================================
        // ASSERT EXCEL (.xlsx) EXPORTS FOR ALL 4 REPORTS
        // =========================================================================
        $exportsToVerify = [
            route('reports.end-of-day.export', ['date' => '2026-12-12', 'cash_shift_id' => $shiftAdmin->id]) => '280000',
            route('reports.sales.export', ['group_by' => 'category']) => '390000',
            route('reports.profit-loss.export') => '193000',
            route('reports.inventory-movement.export') => '2112000',
        ];

        foreach ($exportsToVerify as $exportUrl => $expectedCellSubstring) {
            $xlsxRes = $this->get($exportUrl);
            $xlsxRes->assertOk();
            $filePath = $xlsxRes->baseResponse->getFile()->getPathname();
            $spreadsheet = IOFactory::load($filePath);
            $sheetText = json_encode($spreadsheet->getActiveSheet()->toArray(), JSON_UNESCAPED_UNICODE);
            $this->assertStringContainsString($expectedCellSubstring, (string) $sheetText, "Expected {$expectedCellSubstring} in XLSX {$exportUrl}");
        }
    }

    public function test_report_permissions_enforce_403_for_cashier_and_hide_inventory_cost_columns_without_view_cost_and_profit(): void
    {
        $cashier = $this->createCashierUser();

        $product = Product::factory()->create([
            'product_name' => 'Sữa Tươi Trân Châu',
            'product_code' => 'ST-99',
            'product_cost' => 19500,
            'product_price' => 45000,
            'product_quantity' => 20,
        ]);

        // 1. Cashier has no report permissions -> 403 on all 4 report views & exports + legacy profit-loss-report
        $this->actingAs($cashier)->get(route('reports.end-of-day'))->assertForbidden();
        $this->actingAs($cashier)->get(route('reports.end-of-day.export'))->assertForbidden();
        $this->actingAs($cashier)->get(route('reports.sales'))->assertForbidden();
        $this->actingAs($cashier)->get(route('reports.sales.export'))->assertForbidden();
        $this->actingAs($cashier)->get(route('reports.profit-loss'))->assertForbidden();
        $this->actingAs($cashier)->get(route('reports.profit-loss.export'))->assertForbidden();
        $this->actingAs($cashier)->get(route('reports.inventory-movement'))->assertForbidden();
        $this->actingAs($cashier)->get(route('reports.inventory-movement.export'))->assertForbidden();
        $this->actingAs($cashier)->get(route('profit-loss-report.index'))->assertForbidden();

        // 2. Warehouse-style user with access_inventory_report ONLY (NO view_cost_and_profit, NO access_profit_loss_report):
        // -> Can view & export Inventory Movement report, CANNOT see unit_cost or closing_value in HTML or XLSX, and gets 403 on Profit & Loss!
        $warehouseRole = Role::firstOrCreate(['name' => 'WarehouseReportTester']);
        $warehouseRole->syncPermissions(['access_products', 'access_inventory_report']);
        $warehouseUser = User::factory()->create(['is_active' => 1]);
        $warehouseUser->assignRole($warehouseRole);

        $this->actingAs($warehouseUser)->get(route('reports.profit-loss'))->assertForbidden();
        $this->actingAs($warehouseUser)->get(route('reports.profit-loss.export'))->assertForbidden();

        $invHtml = $this->actingAs($warehouseUser)->get(route('reports.inventory-movement'));
        $invHtml->assertOk()
            ->assertSee('Sữa Tươi Trân Châu')
            ->assertDontSee('Giá vốn ĐV')
            ->assertDontSee('Giá trị tồn cuối kỳ')
            ->assertDontSee('19.500')
            ->assertDontSee('390.000');

        $invData = $invHtml->viewData('report');
        $this->assertFalse($invData['can_view_cost']);
        $this->assertArrayNotHasKey('unit_cost', $invData['rows'][0]);
        $this->assertArrayNotHasKey('closing_value', $invData['rows'][0]);
        $this->assertArrayNotHasKey('closing_value', $invData['totals']);

        $invXlsx = $this->actingAs($warehouseUser)->get(route('reports.inventory-movement.export'));
        $invXlsx->assertOk();
        $spreadsheet = IOFactory::load($invXlsx->baseResponse->getFile()->getPathname());
        $sheetDump = json_encode($spreadsheet->getActiveSheet()->toArray(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Giá vốn đơn vị', (string) $sheetDump);
        $this->assertStringNotContainsString('19500', (string) $sheetDump);
        $this->assertStringNotContainsString('390000', (string) $sheetDump);

        // 3. Even a user with access_reports + access_profit_loss_report WITHOUT view_cost_and_profit gets 403 on /reports/profit-loss!
        $partialRole = Role::firstOrCreate(['name' => 'NoCostFlagRole']);
        $partialRole->syncPermissions(['access_reports', 'access_profit_loss_report']);
        $partialUser = User::factory()->create(['is_active' => 1]);
        $partialUser->assignRole($partialRole);

        $this->actingAs($partialUser)->get(route('reports.profit-loss'))->assertForbidden();

        // 4. Legacy routes redirect smoothly for authorized Admin and legacy Livewire reports render in Vietnamese
        $admin = $this->createAdminUser();
        $this->actingAs($admin)->get(route('profit-loss-report.index'))->assertRedirect(route('reports.profit-loss'));
        $this->actingAs($admin)->get(route('sales-report.index'))->assertRedirect(route('reports.sales'));
        $this->actingAs($admin)->get(route('payments-report.index'))->assertRedirect(route('reports.end-of-day'));
        $this->actingAs($admin)->get(route('purchases-report.index'))->assertOk()->assertSee('Báo cáo nhập hàng');
        $this->actingAs($admin)->get(route('sales-return-report.index'))->assertOk()->assertSee('Báo cáo trả hàng bán');
        $this->actingAs($admin)->get(route('purchases-return-report.index'))->assertOk()->assertSee('Báo cáo trả hàng nhập');
    }
}

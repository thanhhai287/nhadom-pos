<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Cashbook\Entities\CashVoucherType;
use Modules\Cashbook\Services\CashbookService;
use Modules\People\Entities\Customer;
use Modules\People\Services\DebtService;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Reports\Contracts\LedgerTemplate;
use Modules\Reports\Ledgers\ConfigurableSalesRevenueLedger;
use Modules\Reports\Services\ReportService;
use Modules\Sale\Entities\Sale;
use Modules\SalesReturn\Services\SaleReturnService;
use Modules\Setting\Entities\Setting;
use Modules\Setting\Entities\TaxIndustryGroup;
use Modules\User\Database\Seeders\SampleRolesSeeder;
use Modules\User\Entities\Role;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class HkdLedgerTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_hkd_sales_revenue_ledger_matches_sales_report_to_exact_dong_links_cash_vouchers_and_exports_xlsx_pdf_and_declaration_summary(): void
    {
        $admin = $this->createAdminUser(['name' => 'Chủ Hộ Kinh Doanh']);
        $this->seed(SampleRolesSeeder::class);

        $manager = User::factory()->create(['name' => 'Quản lý Cửa hàng', 'is_active' => 1]);
        $manager->assignRole(SampleRolesSeeder::ROLE_MANAGER);

        Setting::firstOrFail()->update([
            'company_name' => 'Hộ Kinh Doanh Nhà Đòm',
            'tax_code' => '0319876543',
            'business_type' => 'household',
            'tax_method' => 'declaration',
            'primary_industry' => 'Bán lẻ tạp hóa & pha chế',
        ]);
        cache()->forget('settings');

        $grpRetail = TaxIndustryGroup::create([
            'code' => 'NHOM_HH',
            'name' => 'Phân phối hàng hóa',
            'vat_rate' => 1.00,
            'pit_rate' => 0.50,
            'is_default' => true,
            'is_active' => true,
        ]);
        $grpFnb = TaxIndustryGroup::create([
            'code' => 'NHOM_AU',
            'name' => 'Dịch vụ ăn uống',
            'vat_rate' => 3.00,
            'pit_rate' => 1.50,
            'is_default' => false,
            'is_active' => true,
        ]);

        $catRetail = Category::create([
            'category_code' => 'CAT_HH',
            'category_name' => 'Hàng đóng gói',
            'tax_industry_group_id' => $grpRetail->id,
        ]);
        $catFnb = Category::create([
            'category_code' => 'CAT_AU',
            'category_name' => 'Đồ uống pha chế',
            'tax_industry_group_id' => $grpFnb->id,
        ]);

        $prodA = Product::factory()->create([
            'category_id' => $catRetail->id,
            'product_name' => 'Hạt Điều Rang Muối',
            'product_cost' => 75000,
            'product_price' => 135000,
            'product_quantity' => 100,
        ]);
        $prodB = Product::factory()->create([
            'category_id' => $catFnb->id,
            'product_name' => 'Cà Phê Sữa Đá Pha Phin',
            'product_cost' => 12000,
            'product_price' => 39000,
            'product_quantity' => 100,
        ]);

        $customer = Customer::create([
            'customer_name' => 'Anh Minh Khách Quen',
            'customer_phone' => '0908123456',
            'phone_normalized' => '0908123456',
        ]);

        // --- Transactions in December 2026 ---
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 9, 30, 0));

        // Sale 1: Mixed industry groups + 7% order discount (tests non-trivial pro-rata rounding!)
        // 3x 135,000 (405,000) + 2x 39,000 (78,000) = 483,000; 7% discount = 33,810 -> total = 449,190
        $s1Res = $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $prodA->id, 'quantity' => 3],
                ['product_id' => $prodB->id, 'quantity' => 2],
            ],
            'order_discount' => ['type' => 'percent', 'value' => 7],
            'payment_method' => 'cash',
            'paid_amount' => 450000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        // Sale 2: Credit sale (paid 100,000 bank_transfer, due 109,000) + subsequent debt collection 50,000 cash
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 14, 15, 0));
        // 1x 135,000 + 2x 39,000 = 213,000, fixed discount 4,000 = 209,000
        $s2Res = $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $prodA->id, 'quantity' => 1],
                ['product_id' => $prodB->id, 'quantity' => 2],
            ],
            'order_discount' => ['type' => 'amount', 'value' => 4000],
            'payments' => [
                ['method' => 'bank_transfer', 'amount' => 100000],
            ],
            'allow_debt' => true,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        Carbon::setTestNow(Carbon::create(2026, 12, 14, 10, 0, 0));
        app(DebtService::class)->collectCustomerDebt($customer->fresh(), [
            'amount' => 50000,
            'payment_method' => 'Cash',
            'note' => 'Thu bớt nợ đơn số 2',
        ], $admin);

        // Sale Return from Sale 1: return 1x prodB
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 16, 0, 0));
        $sale1 = Sale::with('saleDetails')->findOrFail($s1Res->json('sale_id'));
        $prodBDetail = $sale1->saleDetails->firstWhere('product_id', $prodB->id);
        app(SaleReturnService::class)->createFromSale($sale1, [
            'refund_method' => 'Cash',
            'reason' => 'Khách trả lại 1 ly',
            'items' => [
                [
                    'sale_detail_id' => $prodBDetail->id,
                    'quantity' => 1,
                ],
            ],
        ], $admin);

        // Operating expense cash voucher (electricity bill 120,000) in Cashbook
        $cashAcc = CashAccount::where('code', CashAccount::CODE_CASH_MAIN)->firstOrFail();
        $expenseType = CashVoucherType::where('code', 'UTILITIES')->first()
            ?? CashVoucherType::where('kind', 'payment')->where('affects_pnl', true)->firstOrFail();
        app(CashbookService::class)->record([
            'kind' => \Modules\Cashbook\Entities\CashVoucher::KIND_PAYMENT,
            'cash_account_id' => $cashAcc->id,
            'type_id' => $expenseType->id,
            'amount' => 120000,
            'voucher_date' => now()->format('Y-m-d H:i:s'),
            'note' => 'Chi tiền điện tháng 12',
            'user_id' => $admin->id,
        ]);

        // 1. Verify LedgerTemplate contract & exact reconciliation with T28 Sales Report!
        $ledgerTemplate = new ConfigurableSalesRevenueLedger();
        $this->assertInstanceOf(LedgerTemplate::class, $ledgerTemplate);
        $this->assertSame('sales_revenue', $ledgerTemplate->key());
        $this->assertStringContainsString(
            'Mẫu khung tham khảo — cần kế toán đối chiếu mẫu sổ hiện hành trước khi nộp chính thức',
            $ledgerTemplate->disclaimer()
        );

        $from = Carbon::create(2026, 12, 1)->startOfDay();
        $to = Carbon::create(2026, 12, 31)->endOfDay();

        $ledgerRows = $ledgerTemplate->rows($from, $to);
        $ledgerTotals = $ledgerTemplate->totals($ledgerRows);

        $salesReportByTime = app(ReportService::class)->salesReport([
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'group_by' => 'time',
        ]);
        $salesReportByProduct = app(ReportService::class)->salesReport([
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'group_by' => 'product',
        ]);

        // Exact 100% đồng-for-đồng reconciliation across gross, returns, and net revenue!
        $this->assertSame($salesReportByTime['totals']['gross_revenue'], $ledgerTotals['gross_revenue']);
        $this->assertSame($salesReportByTime['totals']['return_amount'], $ledgerTotals['return_amount']);
        $this->assertSame($salesReportByTime['totals']['net_revenue'], $ledgerTotals['net_revenue']);
        $this->assertSame($salesReportByProduct['totals']['net_revenue'], $ledgerTotals['net_revenue']);

        // Sum of per-industry-group columns in LedgerTemplate ALSO equals exact net_revenue!
        $sumOfIndustryCols = $ledgerTotals['tax_group_' . $grpRetail->id] + $ledgerTotals['tax_group_' . $grpFnb->id];
        $this->assertSame($ledgerTotals['net_revenue'], $sumOfIndustryCols);

        // Verify Cashbook PT- and PC- voucher codes were linked onto the ledger rows
        $allCashCodes = $ledgerRows->pluck('cash_voucher_code')->implode(' | ');
        $this->assertStringContainsString('PT-', $allCashCodes);
        $this->assertStringContainsString('PC-', $allCashCodes);

        // 2. Preview page /reports/hkd-ledger accessible to Quản lý
        $previewRes = $this->actingAs($manager)->get(route('reports.hkd-ledger', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]));
        $previewRes->assertOk()
            ->assertSee('Sổ chi tiết doanh thu bán hàng hóa, dịch vụ')
            ->assertSee('Mẫu khung tham khảo — cần kế toán đối chiếu mẫu sổ hiện hành trước khi nộp chính thức')
            ->assertSee('XSD chính thức');

        // Also test switching to cash_receipts_payments LedgerTemplate
        $this->actingAs($manager)->get(route('reports.hkd-ledger', [
            'template' => 'cash_receipts_payments',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]))->assertOk()
            ->assertSee('Sổ chi tiết thu, chi quỹ hộ kinh doanh')
            ->assertSee('Chi tiền điện tháng 12');

        // 3. Excel export (.xlsx) strictly matches LedgerTemplate::columns() layout
        $xlsxRes = $this->actingAs($manager)->get(route('reports.hkd-ledger.export', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]));
        $xlsxRes->assertOk();
        $sheet = IOFactory::load($xlsxRes->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();
        $expectedHeadings = array_column($ledgerTemplate->columns(), 'label');
        $this->assertSame($expectedHeadings, $sheet[0]);
        $this->assertStringContainsString((string) $ledgerTotals['net_revenue'], json_encode($sheet, JSON_UNESCAPED_UNICODE));

        // 4. Print A4 HTML & Snappy PDF A4 download
        $printRes = $this->actingAs($manager)->get(route('reports.hkd-ledger.print', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]));
        $printRes->assertOk()
            ->assertSee('A4 landscape', false)
            ->assertSee('Mẫu khung tham khảo — cần kế toán đối chiếu mẫu sổ hiện hành trước khi nộp chính thức');

        $pdfRes = $this->actingAs($manager)->get(route('reports.hkd-ledger.pdf', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]));
        $pdfRes->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdfRes->getContent());

        // 5. Tax declaration summary export (.json and .xlsx), while ?format=xml is refused 422 without official XSD
        $declJsonRes = $this->actingAs($manager)->get(route('reports.hkd-ledger.tax-declaration-export', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'format' => 'json',
        ]));
        $declJsonRes->assertOk()
            ->assertJsonPath('xml_etax_supported', false)
            ->assertJsonPath('totals.net_revenue', $ledgerTotals['net_revenue']);

        $declXlsxRes = $this->actingAs($manager)->get(route('reports.hkd-ledger.tax-declaration-export', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'format' => 'xlsx',
        ]));
        $declXlsxRes->assertOk();
        $declSheet = IOFactory::load($declXlsxRes->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();
        $this->assertStringContainsString('NHOM_HH', json_encode($declSheet, JSON_UNESCAPED_UNICODE));

        $this->actingAs($manager)->getJson(route('reports.hkd-ledger.tax-declaration-export', [
            'format' => 'xml',
        ]))->assertStatus(422)
            ->assertJsonPath('xml_etax_supported', false);
    }

    public function test_hkd_ledger_enforces_403_when_missing_access_reports_or_view_cost_and_profit(): void
    {
        $this->seedBaselineData();
        $this->seed(SampleRolesSeeder::class);

        $cashier = User::factory()->create(['is_active' => 1]);
        $cashier->assignRole(SampleRolesSeeder::ROLE_CASHIER);

        $warehouse = User::factory()->create(['is_active' => 1]);
        $warehouse->assignRole(SampleRolesSeeder::ROLE_WAREHOUSE);

        // User who has access_reports ONLY (without view_cost_and_profit) must ALSO be blocked 403!
        $reportsOnlyRole = Role::firstOrCreate(['name' => 'ReportsNoProfit']);
        $reportsOnlyRole->syncPermissions(['access_reports']);
        $reportsOnlyUser = User::factory()->create(['is_active' => 1]);
        $reportsOnlyUser->assignRole($reportsOnlyRole);

        foreach ([$cashier, $warehouse, $reportsOnlyUser] as $unauthorizedUser) {
            $this->actingAs($unauthorizedUser)->get(route('reports.hkd-ledger'))->assertForbidden();
            $this->actingAs($unauthorizedUser)->get(route('reports.hkd-ledger.export'))->assertForbidden();
            $this->actingAs($unauthorizedUser)->get(route('reports.hkd-ledger.print'))->assertForbidden();
            $this->actingAs($unauthorizedUser)->get(route('reports.hkd-ledger.pdf'))->assertForbidden();
            $this->actingAs($unauthorizedUser)->get(route('reports.hkd-ledger.tax-declaration-export'))->assertForbidden();
        }
    }
}

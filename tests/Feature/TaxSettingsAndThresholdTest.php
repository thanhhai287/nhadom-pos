<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Modules\SalesReturn\Services\SaleReturnService;
use Modules\Setting\Entities\Setting;
use Modules\Setting\Entities\TaxIndustryGroup;
use Modules\User\Database\Seeders\SampleRolesSeeder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class TaxSettingsAndThresholdTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DashboardService::clearCache();
        parent::tearDown();
    }

    public function test_tax_code_validates_10_or_13_digit_format_stores_bigint_threshold_and_manages_tax_industry_groups(): void
    {
        $admin = $this->createAdminUser();
        $cashier = $this->createCashierUser();

        // Unauthorized role gets 403
        $this->actingAs($cashier)->patchJson(route('settings.tax.update'), [
            'tax_code' => '0123456789',
        ])->assertForbidden();

        // Invalid tax_code formats return 422
        $invalidCodes = [
            '123456789',       // 9 digits
            '01234567890',     // 11 digits
            '0123456789012',   // 13 digits without hyphen
            '0123456789-01',   // 2 suffix digits
            '0123456789-0012', // 4 suffix digits
            '012345678A',      // contains letter
        ];

        foreach ($invalidCodes as $badCode) {
            $this->actingAs($admin)->patchJson(route('settings.tax.update'), [
                'tax_code' => $badCode,
            ])->assertStatus(422)
                ->assertJsonValidationErrors(['tax_code']);
        }

        // Valid 10-digit tax_code + BIGINT×100 threshold (200,000,000 VND)
        $this->actingAs($admin)->patch(route('settings.tax.update'), [
            'tax_code' => '0312345678',
            'business_type' => 'household',
            'tax_method' => 'declaration',
            'primary_industry' => 'Bán lẻ thực phẩm và đồ uống',
            'tax_revenue_threshold' => 200000000,
            'tax_threshold_note' => 'Ngưỡng theo dõi nội bộ do kế toán thiết lập năm 2026',
        ])->assertRedirect(route('settings.index'));

        $this->assertDatabaseHas('settings', [
            'id' => 1,
            'tax_code' => '0312345678',
            'business_type' => 'household',
            'tax_method' => 'declaration',
            'primary_industry' => 'Bán lẻ thực phẩm và đồ uống',
            'tax_revenue_threshold' => 200000000 * 100,
        ]);

        // Verify column type in MySQL is bigint
        $database = DB::connection()->getDatabaseName();
        $thresholdColType = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', $database)
            ->where('TABLE_NAME', 'settings')
            ->where('COLUMN_NAME', 'tax_revenue_threshold')
            ->value('DATA_TYPE');
        $this->assertSame('bigint', $thresholdColType);

        // Verify cached settings() helper was cleared and returns whole VND via accessor
        $this->assertSame('0312345678', settings()->tax_code);
        $this->assertSame(200000000, (int) round((float) settings()->tax_revenue_threshold));

        // Valid 13-digit branch tax_code xxxxxxxxxx-xxx
        $this->actingAs($admin)->patchJson(route('settings.tax.update'), [
            'tax_code' => '0312345678-002',
            'tax_revenue_threshold' => 500000000,
        ])->assertRedirect(route('settings.index'));

        $this->assertSame('0312345678-002', Setting::firstOrFail()->tax_code);

        // Create two configurable Tax Industry Groups and verify single is_default enforcement
        $this->actingAs($admin)->post(route('settings.tax-groups.store'), [
            'code' => 'pp_hh',
            'name' => 'Phân phối, cung cấp hàng hóa',
            'vat_rate' => 1.0,
            'pit_rate' => 0.5,
            'is_default' => 1,
            'is_active' => 1,
            'note' => 'Nhóm bán lẻ hàng hóa',
        ])->assertRedirect(route('settings.index'));

        $group1 = TaxIndustryGroup::where('code', 'PP_HH')->firstOrFail();
        $this->assertTrue($group1->is_default);

        $this->actingAs($admin)->post(route('settings.tax-groups.store'), [
            'code' => 'dv_au',
            'name' => 'Dịch vụ ăn uống, pha chế',
            'vat_rate' => 3.0,
            'pit_rate' => 1.5,
            'is_default' => 1,
            'is_active' => 1,
        ])->assertRedirect(route('settings.index'));

        $group2 = TaxIndustryGroup::where('code', 'DV_AU')->firstOrFail();
        $this->assertTrue($group2->is_default);
        $this->assertFalse($group1->fresh()->is_default);

        // Toggle active status
        $this->actingAs($admin)->patch(route('settings.tax-groups.toggle', $group1->id))
            ->assertRedirect(route('settings.index'));
        $this->assertFalse($group1->fresh()->is_active);
    }

    public function test_product_inherits_tax_industry_group_from_category_and_falls_back_to_default_group(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        $defaultGroup = TaxIndustryGroup::create([
            'code' => 'DEFAULT_RETAIL',
            'name' => 'Bán lẻ mặc định',
            'vat_rate' => 1.00,
            'pit_rate' => 0.50,
            'is_default' => true,
            'is_active' => true,
        ]);
        $fnbGroup = TaxIndustryGroup::create([
            'code' => 'FNB_SERVICE',
            'name' => 'Pha chế tại chỗ',
            'vat_rate' => 3.00,
            'pit_rate' => 1.50,
            'is_default' => false,
            'is_active' => true,
        ]);
        $serviceGroup = TaxIndustryGroup::create([
            'code' => 'OTHER_SERVICE',
            'name' => 'Dịch vụ đóng gói quà',
            'vat_rate' => 5.00,
            'pit_rate' => 2.00,
            'is_default' => false,
            'is_active' => true,
        ]);

        // Create category via HTTP with FNB_SERVICE tax group
        $this->post(route('product-categories.store'), [
            'category_code' => 'CAT_FNB',
            'category_name' => 'Đồ uống pha chế',
            'tax_industry_group_id' => $fnbGroup->id,
        ])->assertRedirect();

        $catFnb = Category::where('category_code', 'CAT_FNB')->firstOrFail();
        $this->assertSame($fnbGroup->id, (int) $catFnb->tax_industry_group_id);

        // Category without tax group
        $catGeneral = Category::create([
            'category_code' => 'CAT_GEN',
            'category_name' => 'Hàng tạp hóa chung',
            'tax_industry_group_id' => null,
        ]);

        // 1. Product under CAT_FNB with empty tax_industry_group_id -> inherits FNB_SERVICE from category
        $this->post(route('products.store'), [
            'product_name' => 'Trà Sữa Ô Long',
            'product_code' => 'TS-OLONG',
            'category_id' => $catFnb->id,
            'tax_industry_group_id' => '',
            'product_cost' => 15000,
            'product_price' => 40000,
            'product_unit' => 'Ly',
            'product_quantity' => 10,
        ])->assertRedirect(route('products.index'));

        $prodInherited = Product::without(['media'])->where('product_code', 'TS-OLONG')->firstOrFail();
        $this->assertNull($prodInherited->tax_industry_group_id);
        $this->assertSame($fnbGroup->id, $prodInherited->resolveEffectiveTaxIndustryGroup()?->id);

        // 2. Product under CAT_FNB with explicit OTHER_SERVICE -> overrides category
        $prodDirect = Product::factory()->create([
            'category_id' => $catFnb->id,
            'tax_industry_group_id' => $serviceGroup->id,
            'product_name' => 'Hộp quà thiết kế riêng',
        ]);
        $this->assertSame($serviceGroup->id, $prodDirect->resolveEffectiveTaxIndustryGroup()?->id);

        // 3. Product under CAT_GEN (no category group, no product group) -> falls back to DEFAULT_RETAIL
        $prodDefault = Product::factory()->create([
            'category_id' => $catGeneral->id,
            'tax_industry_group_id' => null,
            'product_name' => 'Bánh quy bơ hộp thiếc',
        ]);
        $this->assertSame($defaultGroup->id, $prodDefault->resolveEffectiveTaxIndustryGroup()?->id);

        // Deleting serviceGroup sets product.tax_industry_group_id = null (nullOnDelete) and then inherits category FNB_SERVICE
        $this->delete(route('settings.tax-groups.destroy', $serviceGroup->id))
            ->assertRedirect(route('settings.index'));
        $this->assertNull($prodDirect->fresh()->tax_industry_group_id);
        $this->assertSame($fnbGroup->id, $prodDirect->fresh()->resolveEffectiveTaxIndustryGroup()?->id);
    }

    public function test_dashboard_ytd_revenue_widget_alerts_at_below_80_at_80_and_at_100_percent_and_hides_from_cashier_and_warehouse(): void
    {
        $admin = $this->createAdminUser();
        $this->seed(SampleRolesSeeder::class);

        $cashier = User::factory()->create(['is_active' => 1]);
        $cashier->assignRole(SampleRolesSeeder::ROLE_CASHIER);

        $warehouse = User::factory()->create(['is_active' => 1]);
        $warehouse->assignRole(SampleRolesSeeder::ROLE_WAREHOUSE);

        Carbon::setTestNow(Carbon::create(2026, 8, 15, 10, 0, 0));

        // Configure threshold = 1,000,000 VND
        Setting::firstOrFail()->update([
            'tax_revenue_threshold' => 1000000 * 100,
            'tax_threshold_note' => 'Mốc kiểm tra doanh thu năm cấu hình nội bộ',
        ]);
        cache()->forget('settings');

        $product = Product::factory()->create([
            'product_name' => 'Cà phê rang xay',
            'product_cost' => 40000,
            'product_price' => 100000,
            'product_quantity' => 500,
        ]);

        // Prior year sale (2025) MUST NOT be counted in 2026 YTD!
        Carbon::setTestNow(Carbon::create(2025, 12, 30, 14, 0, 0));
        $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 9]],
            'payment_method' => 'cash',
            'paid_amount' => 900000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        // 1. < 80% milestone: Sell 7 units in March 2026 = 700,000 / 1,000,000 (70%) -> level = 'normal', NO attention warning
        Carbon::setTestNow(Carbon::create(2026, 3, 10, 10, 0, 0));
        $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 7]],
            'payment_method' => 'cash',
            'paid_amount' => 700000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        Carbon::setTestNow(Carbon::create(2026, 8, 15, 10, 0, 0));
        DashboardService::clearCache();

        $res70 = $this->actingAs($admin)->get(route('home'));
        $res70->assertOk()
            ->assertSee('data-testid="tax-threshold-widget"', false)
            ->assertSee('data-threshold-level="normal"', false)
            ->assertSee('Số liệu ước tính tham khảo theo cấu hình của cửa hàng')
            ->assertDontSee('data-testid="attention-tax-threshold"', false);
        $this->assertSame('normal', $res70->viewData('tax_threshold_widget')['level']);
        $this->assertSame(700000, $res70->viewData('tax_threshold_widget')['ytd_net_revenue']);

        // 2. >= 80% milestone: Sell 1 more unit = 800,000 / 1,000,000 (80.0%) -> level = 'warning' (yellow) + attention block item!
        $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payment_method' => 'cash',
            'paid_amount' => 100000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        DashboardService::clearCache();
        $res80 = $this->actingAs($admin)->get(route('home'));
        $res80->assertOk()
            ->assertSee('data-threshold-level="warning"', false)
            ->assertSee('bg-warning', false)
            ->assertSee('data-testid="attention-tax-threshold"', false);
        $this->assertSame('warning', $res80->viewData('tax_threshold_widget')['level']);
        $this->assertSame(80.0, $res80->viewData('tax_threshold_widget')['percent']);

        // 3. >= 100% milestone: Sell 3 more units = 1,100,000 / 1,000,000 (110.0%) -> level = 'danger' (red) + attention block item!
        $sale3Res = $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
            'payment_method' => 'cash',
            'paid_amount' => 300000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        DashboardService::clearCache();
        $res110 = $this->actingAs($admin)->get(route('home'));
        $res110->assertOk()
            ->assertSee('data-threshold-level="danger"', false)
            ->assertSee('bg-danger', false)
            ->assertSee('data-testid="attention-tax-threshold"', false);
        $this->assertSame('danger', $res110->viewData('tax_threshold_widget')['level']);
        $this->assertSame(1100000, $res110->viewData('tax_threshold_widget')['ytd_net_revenue']);

        // 4. Role isolation: while Admin cache is warm, Thu ngân and Thủ kho NEVER see the YTD threshold widget or alert
        $this->actingAs($cashier)->get(route('home'))
            ->assertOk()
            ->assertDontSee('data-testid="tax-threshold-widget"', false)
            ->assertDontSee('data-testid="attention-tax-threshold"', false)
            ->assertDontSee('1.100.000');

        $this->actingAs($warehouse)->get(route('home'))
            ->assertOk()
            ->assertDontSee('data-testid="tax-threshold-widget"', false)
            ->assertDontSee('data-testid="attention-tax-threshold"', false);

        // 5. Return 2 units (-200,000) -> YTD net revenue drops from 1,100,000 to 900,000 (90%) -> level drops back to 'warning'!
        $sale3 = Sale::with('saleDetails')->findOrFail($sale3Res->json('sale_id'));
        app(SaleReturnService::class)->createFromSale($sale3, [
            'refund_method' => 'Cash',
            'reason' => 'Trả lại 2 gói',
            'items' => [
                [
                    'sale_detail_id' => $sale3->saleDetails->first()->id,
                    'quantity' => 2,
                ],
            ],
        ], $admin);

        DashboardService::clearCache();
        $res90 = $this->actingAs($admin)->get(route('home'));
        $this->assertSame('warning', $res90->viewData('tax_threshold_widget')['level']);
        $this->assertSame(900000, $res90->viewData('tax_threshold_widget')['ytd_net_revenue']);
    }

    public function test_tax_revenue_report_aggregates_by_industry_group_month_and_quarter_with_reference_disclaimer_and_exports_xlsx(): void
    {
        $admin = $this->createAdminUser();
        $cashier = $this->createCashierUser();

        // Group 1 (Default): Retail 1% VAT, 0.5% PIT
        $grpRetail = TaxIndustryGroup::create([
            'code' => 'BL_HH',
            'name' => 'Bán lẻ hàng hóa',
            'vat_rate' => 1.00,
            'pit_rate' => 0.50,
            'is_default' => true,
            'is_active' => true,
        ]);

        // Group 2: F&B Service 3% VAT, 1.5% PIT
        $grpFnb = TaxIndustryGroup::create([
            'code' => 'DV_PHA_CHE',
            'name' => 'Dịch vụ pha chế đồ uống',
            'vat_rate' => 3.00,
            'pit_rate' => 1.50,
            'is_default' => false,
            'is_active' => true,
        ]);

        $catRetail = Category::create([
            'category_code' => 'CAT_RETAIL',
            'category_name' => 'Hàng đóng gói',
            'tax_industry_group_id' => null, // inherits default BL_HH
        ]);
        $catFnb = Category::create([
            'category_code' => 'CAT_DRINK',
            'category_name' => 'Đồ uống tại quầy',
            'tax_industry_group_id' => $grpFnb->id, // category group DV_PHA_CHE
        ]);

        $prodPack = Product::factory()->create([
            'category_id' => $catRetail->id,
            'tax_industry_group_id' => null, // -> BL_HH (1% / 0.5%)
            'product_name' => 'Trà túi lọc hộp',
            'product_cost' => 50000,
            'product_price' => 100000,
            'product_quantity' => 100,
        ]);

        $prodDrink = Product::factory()->create([
            'category_id' => $catFnb->id,
            'tax_industry_group_id' => null, // -> inherits CAT_DRINK -> DV_PHA_CHE (3% / 1.5%)
            'product_name' => 'Matcha Latte',
            'product_cost' => 20000,
            'product_price' => 50000,
            'product_quantity' => 100,
        ]);

        // Q1 (Feb 2026): Sell 4x prodPack (400,000) + 4x prodDrink (200,000) = 600,000 with 60,000 (10%) order discount
        // -> Allocated net sale: prodPack (BL_HH) = 360,000; prodDrink (DV_PHA_CHE) = 180,000 (sum = 540,000)
        Carbon::setTestNow(Carbon::create(2026, 2, 12, 11, 0, 0));
        $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $prodPack->id, 'quantity' => 4],
                ['product_id' => $prodDrink->id, 'quantity' => 4],
            ],
            'order_discount' => ['type' => 'percent', 'value' => 10],
            'payment_method' => 'cash',
            'paid_amount' => 540000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        // Q2 (May 2026): Sell 2x prodPack (200,000) and return 1x prodPack (-100,000) -> Q2 BL_HH net = 100,000
        // Sell 2x prodDrink (100,000) -> Q2 DV_PHA_CHE net = 100,000
        Carbon::setTestNow(Carbon::create(2026, 5, 20, 15, 0, 0));
        $q2SaleRes = $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $prodPack->id, 'quantity' => 2],
                ['product_id' => $prodDrink->id, 'quantity' => 2],
            ],
            'payment_method' => 'bank_transfer',
            'paid_amount' => 300000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        $q2Sale = Sale::with('saleDetails')->findOrFail($q2SaleRes->json('sale_id'));
        $packDetail = $q2Sale->saleDetails->firstWhere('product_id', $prodPack->id);
        app(SaleReturnService::class)->createFromSale($q2Sale, [
            'refund_method' => 'Cash',
            'reason' => 'Đổi trả 1 hộp trà',
            'items' => [
                [
                    'sale_detail_id' => $packDetail->id,
                    'quantity' => 1,
                ],
            ],
        ], $admin);

        // Expected full-year 2026 figures:
        // - BL_HH: gross = 360,000 + 200,000 = 560,000; returns = 100,000; net = 460,000
        //   -> VAT (1%) = 4,600; PIT (0.5%) = 2,300; Total tax = 6,900
        // - DV_PHA_CHE: gross = 180,000 + 100,000 = 280,000; returns = 0; net = 280,000
        //   -> VAT (3%) = 8,400; PIT (1.5%) = 4,200; Total tax = 12,600
        // - Grand Total: net = 740,000; VAT = 13,000; PIT = 6,500; Total tax = 19,500

        // Cashier blocked 403
        $this->actingAs($cashier)->get(route('reports.tax-revenue'))->assertForbidden();
        $this->actingAs($cashier)->get(route('reports.tax-revenue.export'))->assertForbidden();

        // Quarter view
        $resQuarter = $this->actingAs($admin)->get(route('reports.tax-revenue', [
            'year' => 2026,
            'period_type' => 'quarter',
        ]));
        $resQuarter->assertOk()
            ->assertSee('Số liệu ước tính tham khảo theo cấu hình của cửa hàng')
            ->assertSee('Bán lẻ hàng hóa')
            ->assertSee('Dịch vụ pha chế đồ uống')
            ->assertSee('740.000')
            ->assertSee('19.500');

        $reportData = $resQuarter->viewData('report');
        $this->assertSame(740000, $reportData['totals']['net_revenue']);
        $this->assertSame(13000, $reportData['totals']['estimated_vat']);
        $this->assertSame(6500, $reportData['totals']['estimated_pit']);
        $this->assertSame(19500, $reportData['totals']['estimated_total_tax']);
        $this->assertCount(4, $reportData['period_rows']);
        $this->assertSame(540000, $reportData['period_rows'][0]['subtotal']['net_revenue']); // Q1
        $this->assertSame(200000, $reportData['period_rows'][1]['subtotal']['net_revenue']); // Q2

        // Month view filtered to May 2026 (month = 5)
        $resMay = $this->actingAs($admin)->get(route('reports.tax-revenue', [
            'year' => 2026,
            'period_type' => 'month',
            'period' => 5,
        ]));
        $resMay->assertOk();
        $mayReport = $resMay->viewData('report');
        $this->assertSame(200000, $mayReport['totals']['net_revenue']);
        // May BL_HH net 100k -> VAT 1000, PIT 500; May DV_PHA_CHE net 100k -> VAT 3000, PIT 1500 -> total 6000
        $this->assertSame(6000, $mayReport['totals']['estimated_total_tax']);

        // Excel export (.xlsx) verification
        $xlsxRes = $this->actingAs($admin)->get(route('reports.tax-revenue.export', [
            'year' => 2026,
            'period_type' => 'quarter',
        ]));
        $xlsxRes->assertOk();
        $filePath = $xlsxRes->baseResponse->getFile()->getPathname();
        $spreadsheet = IOFactory::load($filePath);
        $sheetRows = $spreadsheet->getActiveSheet()->toArray();

        $flatExportText = json_encode($sheetRows, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('BL_HH', $flatExportText);
        $this->assertStringContainsString('DV_PHA_CHE', $flatExportText);
        $this->assertStringContainsString('740000', $flatExportText);
        $this->assertStringContainsString('Số liệu ước tính tham khảo theo cấu hình của cửa hàng', $flatExportText);
    }
}

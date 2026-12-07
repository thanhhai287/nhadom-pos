<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Modules\People\Entities\Supplier;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Purchase\Entities\Purchase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class VietnameseAdminUiAndDataTablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_static_vietnamese_datatables_json_is_self_hosted_and_complete(): void
    {
        $jsonPath = public_path('js/datatables-vi.json');
        $this->assertFileExists($jsonPath);

        $payload = json_decode((string) file_get_contents($jsonPath), true);
        $this->assertIsArray($payload);
        $this->assertSame('Tìm kiếm:', $payload['search'] ?? null);
        $this->assertSame('Trước', $payload['paginate']['previous'] ?? null);
        $this->assertSame('Sau', $payload['paginate']['next'] ?? null);
        $this->assertSame('Thêm mới', $payload['buttons']['create'] ?? null);
        $this->assertSame('Xuất Excel', $payload['buttons']['excel'] ?? null);
        $this->assertSame('In', $payload['buttons']['print'] ?? null);
        $this->assertSame('Đặt lại', $payload['buttons']['reset'] ?? null);
        $this->assertSame('Tải lại', $payload['buttons']['reload'] ?? null);
    }

    public function test_login_and_all_primary_admin_pages_return_200_render_vietnamese_and_use_local_datatables_i18n(): void
    {
        // Guest login page
        $loginRes = $this->get('/login');
        $loginRes->assertOk()
            ->assertSee('lang="vi"', false)
            ->assertSee('Đăng nhập')
            ->assertSee('Mật khẩu')
            ->assertDontSee('Sign In to your account');

        $this->actingAsAdmin();

        $adminPages = [
            '/home' => ['Trang chủ', false],
            '/products' => ['Danh sách sản phẩm', true],
            '/products/create' => ['Thêm sản phẩm mới', false],
            '/product-categories' => ['Danh mục sản phẩm', true],
            '/purchases' => ['Nhập hàng', true],
            '/purchases/create' => ['Tạo phiếu nhập hàng', false],
            '/sales' => ['Đơn bán hàng', true],
            '/quotations' => ['Báo giá', true],
            '/currencies' => ['Tiền tệ', true],
            '/units' => ['Đơn vị tính', true],
            '/users' => ['Quản lý nhân viên', true],
            '/roles' => ['Vai trò', true],
            '/user/profile' => ['Hồ sơ cá nhân', false],
            '/settings' => ['Cài đặt hệ thống', false],
        ];

        foreach ($adminPages as $uri => [$expectedVietnameseTitle, $expectsDataTables]) {
            $res = $this->get($uri);
            $res->assertOk();
            $html = $res->getContent();

            $this->assertStringContainsString('lang="vi"', $html, "Missing lang=vi on {$uri}");
            $this->assertStringContainsString('Nha Dom POS', $html, "Missing brand title on {$uri}");
            $this->assertStringContainsString($expectedVietnameseTitle, $html, "Missing Vietnamese heading on {$uri}");
            $this->assertStringNotContainsString('cdn.datatables.net/plug-ins', $html, "External DataTables language CDN detected on {$uri}");

            if ($expectsDataTables) {
                $this->assertStringContainsString('/js/datatables-vi.json', $html, "Missing local /js/datatables-vi.json config on {$uri}");
            }
        }
    }

    public function test_long_forms_have_collapsible_advanced_sections_and_smart_money_inputs(): void
    {
        $this->actingAsAdmin();

        $this->get('/products/create')
            ->assertOk()
            ->assertSee('data-testid="product-advanced-group"', false)
            ->assertSee('Nâng cao')
            ->assertSee('data-money-input', false);

        $this->get('/purchases/create')
            ->assertOk()
            ->assertSee('data-testid="purchase-advanced-group"', false)
            ->assertSee('Nâng cao')
            ->assertSee('data-money-input', false);

        $this->get('/settings')
            ->assertOk()
            ->assertSee('data-testid="settings-advanced-group"', false)
            ->assertSee('Nâng cao')
            ->assertSee('data-money-input', false);
    }

    public function test_datatables_ajax_formats_vietnamese_currency_dates_status_badges_and_action_dropdowns(): void
    {
        $this->actingAsAdmin();

        $category = Category::factory()->create(['category_name' => 'Cà phê hạt']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'product_name' => 'Cà phê Arabica Cầu Đất',
            'product_cost' => 120000,
            'product_price' => 185000,
        ]);

        $supplier = Supplier::factory()->create(['supplier_name' => 'NCC Nông Sản Lâm Đồng']);
        Purchase::create([
            'date' => '2026-12-07',
            'reference' => 'PR-00001',
            'supplier_id' => $supplier->id,
            'supplier_name' => $supplier->supplier_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 120000000, // 1.200.000 VND * 100
            'paid_amount' => 120000000,
            'due_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
        ]);

        // 1. Products DataTable AJAX
        $prodAjax = $this->getJson('/products', ['X-Requested-With' => 'XMLHttpRequest']);
        $prodAjax->assertOk();
        $prodPayload = json_encode($prodAjax->json(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString($product->product_name, (string) $prodPayload);
        $this->assertStringContainsString('185.000 ₫', (string) $prodPayload);
        $this->assertStringContainsString('nd-actions-dropdown', (string) $prodPayload);

        // 2. Purchases DataTable AJAX
        $purAjax = $this->getJson('/purchases', ['X-Requested-With' => 'XMLHttpRequest']);
        $purAjax->assertOk();
        $this->assertSame('07/12/2026', $purAjax->json('data.0.date_formatted'));
        $purPayload = json_encode($purAjax->json(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('07/12/2026', (string) $purPayload);
        $this->assertStringContainsString('1.200.000 ₫', (string) $purPayload);
        $this->assertStringContainsString('Hoàn thành', (string) $purPayload);
        $this->assertStringContainsString('Đã thanh toán', (string) $purPayload);
        $this->assertStringContainsString('nd-actions-dropdown', (string) $purPayload);
    }

    public function test_ui_audit_vietnamese_command_passes_strict_mode_and_all_blade_templates_compile_cleanly(): void
    {
        $exitCode = Artisan::call('ui:audit-vietnamese', ['--strict' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode, "ui:audit-vietnamese --strict failed:\n" . $output);
        $this->assertStringContainsString('Phát hiện 0 chuỗi giao diện tiếng Anh còn sót.', $output);

        // Compile every Blade view across resources/views and Modules/*/Resources/views and lint generated PHP
        $roots = [resource_path('views'), base_path('Modules')];
        $compiledCount = 0;

        foreach ($roots as $root) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
            foreach ($iterator as $file) {
                if (!$file->isFile() || !str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }
                $bladeSource = (string) file_get_contents($file->getPathname());
                $compiledPhp = Blade::compileString($bladeSource);
                $this->assertIsString($compiledPhp);
                $compiledCount++;
            }
        }

        $this->assertGreaterThanOrEqual(190, $compiledCount);
    }
}

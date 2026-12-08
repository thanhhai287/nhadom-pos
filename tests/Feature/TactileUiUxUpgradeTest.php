<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Purchase\Entities\Purchase;
use Modules\People\Entities\Supplier;
use Modules\Sale\Entities\Promotion;
use Modules\Sale\Entities\Sale;
use Modules\User\Entities\Role;
use Tests\TestCase;

class TactileUiUxUpgradeTest extends TestCase
{
    use RefreshDatabase;

    public function test_zero_external_bootstrap_icons_cdn_across_guest_admin_pos_and_shop_pages(): void
    {
        $this->seedBaselineData();

        // Guest pages
        foreach (['/login', '/password/reset', '/shop'] as $guestUri) {
            $res = $this->get($guestUri);
            $res->assertOk();
            $this->assertStringNotContainsString(
                'cdn.jsdelivr.net/npm/bootstrap-icons',
                $res->getContent(),
                "External Bootstrap Icons CDN must not appear on {$guestUri}"
            );
        }

        // Authenticated Admin & POS pages
        $this->actingAsAdmin();
        foreach (['/home', '/app/pos', '/settings', '/app/pos/customer-display'] as $authUri) {
            $res = $this->get($authUri);
            $res->assertOk();
            $this->assertStringNotContainsString(
                'cdn.jsdelivr.net/npm/bootstrap-icons',
                $res->getContent(),
                "External Bootstrap Icons CDN must not appear on {$authUri}"
            );
        }
    }

    public function test_app_shell_renders_crisp_white_emerald_sidebar_command_palette_trigger_and_pos_cta(): void
    {
        $this->actingAsAdmin();

        $homeRes = $this->get('/home');
        $homeRes->assertOk()
            ->assertSee('nd-sidebar', false)
            ->assertDontSee('c-sidebar-dark', false)
            ->assertSee('data-command-palette-trigger', false)
            ->assertSee('data-testid="header-pos-cta"', false)
            ->assertSee('Bán hàng POS')
            ->assertSee('data-testid="header-quick-create-toggle"', false);

        // POS workspace automatically minimizes sidebar to maximize selling grid area
        $posRes = $this->get('/app/pos');
        $posRes->assertOk()
            ->assertSee('nd-sidebar c-sidebar-minimized', false);
    }

    public function test_settings_renders_two_column_vertical_tab_shell_and_preserves_all_setting_forms(): void
    {
        $this->actingAsAdmin();

        $res = $this->get('/settings');
        $res->assertOk()
            ->assertSee('nd-settings-shell', false)
            ->assertSee('data-settings-shell', false)
            ->assertSee('role="tablist"', false)
            ->assertSee('data-settings-tab="store"', false)
            ->assertSee('data-settings-tab="vietqr"', false)
            ->assertSee('data-settings-tab="receipt"', false)
            ->assertSee('data-settings-tab="cashbook"', false)
            ->assertSee('data-settings-tab="loyalty"', false)
            ->assertSee('data-settings-tab="tax"', false)
            ->assertSee('data-testid="settings-advanced-group"', false)
            ->assertSee('id="tax-settings-card"', false)
            ->assertSee('id="einvoice-settings-card"', false);

        $html = $res->getContent();
        $expectedFormActions = [
            route('settings.update'),
            route('settings.smtp.update'),
            route('settings.vietqr.update'),
            route('settings.receipt.update'),
            route('settings.pos.update'),
            route('settings.cashbook.update'),
            route('settings.credit-limit.update'),
            route('settings.loyalty.update'),
            route('settings.tax.update'),
            route('settings.tax-groups.store'),
            route('settings.einvoice.update'),
        ];

        foreach ($expectedFormActions as $actionUrl) {
            $this->assertStringContainsString(
                'action="' . $actionUrl . '"',
                $html,
                "Settings page must preserve form action {$actionUrl}"
            );
        }
    }

    public function test_long_create_and_edit_forms_render_sticky_bottom_action_bar(): void
    {
        $this->actingAsAdmin();

        $category = Category::factory()->create(['category_name' => 'Đồ uống đóng chai']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'product_name' => 'Trà xanh không độ',
            'product_cost' => 6000,
            'product_price' => 10000,
        ]);
        $supplier = Supplier::factory()->create(['supplier_name' => 'NCC Thực Phẩm Việt']);
        $purchase = Purchase::create([
            'date' => '2026-12-08',
            'reference' => 'PR-00999',
            'supplier_id' => $supplier->id,
            'supplier_name' => $supplier->supplier_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 6000000,
            'paid_amount' => 6000000,
            'due_amount' => 0,
            'status' => 'Pending',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
        ]);
        $sale = Sale::create([
            'date' => '2026-12-08',
            'reference' => 'SL-00999',
            'customer_id' => 1,
            'customer_name' => 'Khách lẻ',
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 1000000,
            'paid_amount' => 1000000,
            'due_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
        ]);
        $promotion = Promotion::create([
            'name' => 'Khuyến mãi cuối tuần',
            'type' => Promotion::TYPE_ORDER_DISCOUNT,
            'rules' => [
                'tiers' => [
                    ['min_order_amount' => 200000, 'discount_type' => 'percent', 'discount_value' => 5],
                ],
            ],
            'is_active' => true,
            'auto_apply' => true,
        ]);
        $customRole = Role::create(['name' => 'Quản lý ca sáng']);

        $longFormRoutes = [
            '/products/create',
            route('products.edit', $product->id, false),
            '/purchases/create',
            route('purchases.edit', $purchase->id, false),
            '/sales/create',
            route('sales.edit', $sale->id, false),
            '/promotions/create',
            route('promotions.edit', $promotion->id, false),
            '/roles/create',
            route('roles.edit', $customRole->id, false),
        ];

        foreach ($longFormRoutes as $uri) {
            $this->get($uri)
                ->assertOk()
                ->assertSee('nd-sticky-form-bar', false)
                ->assertSee('data-testid="sticky-form-bar"', false);
        }
    }

    public function test_login_page_renders_vietnamese_split_card_and_accessible_password_toggle(): void
    {
        $res = $this->get('/login');
        $res->assertOk()
            ->assertSee('lang="vi"', false)
            ->assertSee('data-testid="login-split-card"', false)
            ->assertSee('data-testid="login-brand-panel"', false)
            ->assertSee('data-testid="login-form-panel"', false)
            ->assertSee('Nha Dom POS')
            ->assertSee('Bán hàng tại quầy &amp; VietQR tốc độ cao', false)
            ->assertSee('Quản lý tồn kho, công nợ &amp; sổ quỹ chính xác', false)
            ->assertSee('Sẵn sàng bán ngoại tuyến ngay cả khi mất mạng', false)
            ->assertSee('data-password-toggle', false)
            ->assertSee('aria-label="Hiện hoặc ẩn mật khẩu"', false)
            ->assertSee('bi-eye', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="password"', false);
    }

    public function test_public_shop_renders_tactile_product_cards_category_pills_and_open_graph_seo_tags(): void
    {
        $this->seedBaselineData();

        $category = Category::create([
            'category_code' => 'DAC-SAN-VN',
            'category_name' => 'Đặc sản vùng miền',
        ]);

        Product::factory()->create([
            'category_id' => $category->id,
            'product_name' => 'Hạt điều rang muối Bình Phước 500g',
            'product_code' => 'HD-BP-500',
            'product_price' => 165000,
            'is_online' => true,
        ]);

        $res = $this->get('/shop');
        $res->assertOk()
            ->assertSee('lang="vi"', false)
            ->assertSee('nd-shop-card', false)
            ->assertSee('data-testid="shop-product-card"', false)
            ->assertSee('data-testid="shop-category-pills"', false)
            ->assertSee('Đặc sản vùng miền')
            ->assertSee('Hạt điều rang muối Bình Phước 500g')
            ->assertSee('165.000')
            ->assertSee('<meta property="og:locale" content="vi_VN">', false)
            ->assertSee('<meta property="og:type" content="website">', false)
            ->assertSee('<meta property="og:title"', false)
            ->assertSee('<meta property="og:description"', false)
            ->assertSee('<meta property="og:url"', false)
            ->assertSee('<meta property="og:image"', false);
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\CashShift;
use Modules\User\Database\Seeders\SampleRolesSeeder;
use Modules\User\Entities\Role;
use Modules\User\Support\PermissionCatalog;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SampleRolesPermissionsAndMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_permission_catalog_maps_100_percent_of_seeded_permissions_in_vietnamese_and_role_forms_render_group_select_all(): void
    {
        $superAdmin = $this->createAdminUser();
        $this->seed(SampleRolesSeeder::class);
        // Re-run SampleRolesSeeder to prove idempotency
        $this->seed(SampleRolesSeeder::class);

        $dbPermissions = Permission::query()->pluck('name')->sort()->values()->all();
        $catalogPermissions = collect(PermissionCatalog::allTechnicalNames())->sort()->values()->all();

        $this->assertSame($dbPermissions, $catalogPermissions);

        foreach (PermissionCatalog::labels() as $techName => $vnLabel) {
            $this->assertNotSame($techName, $vnLabel, "Permission {$techName} should have a distinct Vietnamese label.");
            $this->assertNotEmpty(trim($vnLabel));
        }

        // Verify all 3 sample roles exist alongside Super Admin
        $this->assertNotNull(Role::where('name', 'Super Admin')->first());
        $managerRole = Role::where('name', SampleRolesSeeder::ROLE_MANAGER)->firstOrFail();
        $cashierRole = Role::where('name', SampleRolesSeeder::ROLE_CASHIER)->firstOrFail();
        $warehouseRole = Role::where('name', SampleRolesSeeder::ROLE_WAREHOUSE)->firstOrFail();

        $this->assertTrue($managerRole->hasPermissionTo('view_cost_and_profit'));
        $this->assertTrue($managerRole->hasPermissionTo('access_profit_loss_report'));
        $this->assertFalse($cashierRole->hasPermissionTo('view_cost_and_profit'));
        $this->assertFalse($cashierRole->hasPermissionTo('view_all_cash_shifts'));
        $this->assertFalse($warehouseRole->hasPermissionTo('view_cost_and_profit'));
        $this->assertFalse($warehouseRole->hasPermissionTo('access_profit_loss_report'));

        // Verify /roles/create and /roles/{id}/edit render Vietnamese permission groups with "Chọn cả nhóm"
        $createRes = $this->actingAs($superAdmin)->get(route('roles.create'));
        $createRes->assertOk()
            ->assertSee('Chọn cả nhóm')
            ->assertSee('Chọn tất cả quyền');

        foreach (PermissionCatalog::groups() as $groupKey => $groupMeta) {
            $createRes->assertSee($groupMeta['title'])
                ->assertSee('id="select-group-' . $groupKey . '"', false);
        }

        $editRes = $this->actingAs($superAdmin)->get(route('roles.edit', $cashierRole->id));
        $editRes->assertOk()
            ->assertSee('Chỉnh sửa vai trò: Thu ngân')
            ->assertSee('Chọn cả nhóm');
    }

    public function test_thu_ngan_role_accesses_pos_customers_own_shifts_and_is_blocked_403_from_pnl_users_price_lists_and_products_admin(): void
    {
        $this->seedBaselineData();
        $this->seed(SampleRolesSeeder::class);

        $cashierUser = User::factory()->create(['name' => 'Thu Ngân Ca Sáng', 'is_active' => 1]);
        $cashierUser->assignRole(SampleRolesSeeder::ROLE_CASHIER);

        $otherUser = User::factory()->create(['name' => 'Thu Ngân Ca Tối', 'is_active' => 1]);
        $otherUser->assignRole(SampleRolesSeeder::ROLE_CASHIER);

        $otherShift = CashShift::create([
            'user_id' => $otherUser->id,
            'opened_at' => now()->subHour(),
            'opening_cash' => 300000 * 100,
            'status' => 'open',
        ]);

        $product = Product::factory()->create([
            'product_name' => 'Bánh Croissant Bơ Pháp',
            'product_cost' => 17300,
            'product_price' => 45000,
            'product_quantity' => 30,
        ]);

        // Allowed for Thu ngân: POS, POS checkout, Customers, Own Cash Shifts
        $this->actingAs($cashierUser)->get(route('app.pos.index'))->assertOk();
        $this->actingAs($cashierUser)->get(route('customers.index'))->assertOk();
        $this->actingAs($cashierUser)->get(route('cash-shifts.index'))->assertOk();
        $this->actingAs($cashierUser)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payment_method' => 'cash',
            'paid_amount' => 90000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        // Cannot view another cashier's shift (no view_all_cash_shifts)
        $this->actingAs($cashierUser)->get(route('cash-shifts.show', $otherShift->id))->assertForbidden();

        // Dashboard hides gross profit (2 * (45,000 - 17,300) = 55,400)
        DashboardService::clearCache();
        $homeRes = $this->actingAs($cashierUser)->get(route('home'));
        $homeRes->assertOk()
            ->assertDontSee('Lãi gộp')
            ->assertDontSee('55.400');

        // Blocked 403 on Profit & Loss report, User/Role management, Price Lists, Product admin
        $this->actingAs($cashierUser)->get(route('reports.profit-loss'))->assertForbidden();
        $this->actingAs($cashierUser)->get(route('users.index'))->assertForbidden();
        $this->actingAs($cashierUser)->get(route('roles.index'))->assertForbidden();
        $this->actingAs($cashierUser)->get(route('roles.create'))->assertForbidden();
        $this->actingAs($cashierUser)->get(route('price-lists.index'))->assertForbidden();
        $this->actingAs($cashierUser)->get(route('products.index'))->assertForbidden();
        $this->actingAs($cashierUser)->get(route('settings.index'))->assertForbidden();
    }

    public function test_thu_kho_role_accesses_products_purchases_stocktakes_stock_card_and_xnt_without_seeing_cost_and_gets_403_on_pnl(): void
    {
        $this->seedBaselineData();
        $this->seed(SampleRolesSeeder::class);

        $warehouseUser = User::factory()->create(['name' => 'Thủ Kho Chính', 'is_active' => 1]);
        $warehouseUser->assignRole(SampleRolesSeeder::ROLE_WAREHOUSE);

        $category = Category::create(['category_code' => 'CAT-WH', 'category_name' => 'Nguyên liệu pha chế']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'product_name' => 'Bột Matcha Nhật Bản',
            'product_code' => 'MC-JP-01',
            'product_cost' => 137000,
            'product_price' => 265000,
            'product_quantity' => 15,
            'product_unit' => 'Túi',
        ]);

        $this->actingAs($warehouseUser);

        // 1. Can access Products DataTables JSON & HTML list, but NEVER sees product_cost (137.000 / 137000)
        $prodJson = $this->getJson(route('products.index'), ['X-Requested-With' => 'XMLHttpRequest']);
        $prodJson->assertOk();
        $firstRow = $prodJson->json('data.0');
        $this->assertIsArray($firstRow);
        $this->assertArrayNotHasKey('product_cost', $firstRow);
        $this->assertStringNotContainsString('137.000', json_encode($firstRow, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('137000', json_encode($firstRow, JSON_UNESCAPED_UNICODE));

        $prodListHtml = $this->get(route('products.index'));
        $prodListHtml->assertOk()
            ->assertDontSee('Giá vốn');

        // 2. Product detail, create, and edit forms hide product_cost; editing preserves existing product_cost in DB!
        $this->get(route('products.show', $product->id))
            ->assertOk()
            ->assertSee('265.000')
            ->assertDontSee('137.000')
            ->assertDontSee('Giá vốn');

        $this->get(route('products.create'))
            ->assertOk()
            ->assertDontSee('name="product_cost"', false);

        $this->get(route('products.edit', $product->id))
            ->assertOk()
            ->assertDontSee('name="product_cost"', false)
            ->assertDontSee('137000');

        // Even if warehouse user attempts to tamper with product_cost in PATCH request, existing cost (137,000) is preserved!
        $this->patch(route('products.update', $product->id), [
            'product_name' => 'Bột Matcha Nhật Bản Uji',
            'product_code' => 'MC-JP-01',
            'category_id' => $category->id,
            'product_cost' => 1000,
            'product_price' => 270000,
            'product_unit' => 'Túi',
        ])->assertRedirect(route('products.index'));

        $this->assertSame(137000, (int) round($product->fresh()->product_cost));
        $this->assertSame(270000, (int) round($product->fresh()->product_price));

        // 3. Stock Card index & show hide unit_cost and product_cost
        $this->get(route('products.stock-card.index'))
            ->assertOk()
            ->assertDontSee('137.000');

        $this->get(route('products.stock-card', $product->id))
            ->assertOk()
            ->assertDontSee('Giá vốn hiện tại')
            ->assertDontSee('137.000');

        // 4. Can access Purchases, Stocktakes, Write-offs, and XNT report (without cost columns)
        $this->get(route('purchases.index'))->assertOk();
        $this->get(route('stocktakes.index'))->assertOk();
        $this->get(route('write-offs.index'))->assertOk();
        $this->get(route('reports.inventory-movement'))
            ->assertOk()
            ->assertSee('Bột Matcha Nhật Bản Uji')
            ->assertDontSee('Giá trị tồn cuối kỳ')
            ->assertDontSee('137.000');

        // 5. Blocked 403 on Profit & Loss report, Sales/End-of-Day reports, Price Lists, User Management
        $this->get(route('reports.profit-loss'))->assertForbidden();
        $this->get(route('reports.profit-loss.export'))->assertForbidden();
        $this->get(route('reports.end-of-day'))->assertForbidden();
        $this->get(route('reports.sales'))->assertForbidden();
        $this->get(route('price-lists.index'))->assertForbidden();
        $this->get(route('users.index'))->assertForbidden();
        $this->get(route('roles.index'))->assertForbidden();
    }

    public function test_quan_ly_role_has_full_operational_and_pnl_access_and_menu_has_zero_comments_and_hides_unauthorized_groups(): void
    {
        $this->seedBaselineData();
        $this->seed(SampleRolesSeeder::class);

        // 1. Assert menu.blade.php contains ZERO Blade or HTML comments
        $menuSource = (string) file_get_contents(resource_path('views/layouts/menu.blade.php'));
        $this->assertStringNotContainsString('{{--', $menuSource);
        $this->assertStringNotContainsString('--}}', $menuSource);
        $this->assertStringNotContainsString('<!--', $menuSource);
        $this->assertStringNotContainsString('-->', $menuSource);

        // 2. Quản lý accesses all 7 groups, P&L report, Cashbook, Debts, Promotions, Vouchers, Activity Logs
        $managerUser = User::factory()->create(['name' => 'Quản Lý Cửa Hàng', 'is_active' => 1]);
        $managerUser->assignRole(SampleRolesSeeder::ROLE_MANAGER);

        $managerHome = $this->actingAs($managerUser)->get(route('home'));
        $managerHome->assertOk()
            ->assertSee('Lãi gộp')
            ->assertSee('Bán hàng')
            ->assertSee('Hàng hóa')
            ->assertSee('Kho')
            ->assertSee('Khách hàng')
            ->assertSee('Sổ quỹ')
            ->assertSee('Báo cáo')
            ->assertSee('Cài đặt')
            ->assertSee('Báo cáo lãi lỗ')
            ->assertDontSee('Vai trò &amp; Phân quyền', false); // Quản lý does not have access_user_management

        $this->actingAs($managerUser)->get(route('reports.profit-loss'))->assertOk();
        $this->actingAs($managerUser)->get(route('reports.end-of-day'))->assertOk();
        $this->actingAs($managerUser)->get(route('reports.sales'))->assertOk();
        $this->actingAs($managerUser)->get(route('reports.inventory-movement'))->assertOk();
        $this->actingAs($managerUser)->get(route('cashbook.index'))->assertOk();
        $this->actingAs($managerUser)->get(route('debts.index'))->assertOk();
        $this->actingAs($managerUser)->get(route('activity-logs.index'))->assertOk();
        $this->actingAs($managerUser)->get(route('roles.index'))->assertForbidden();

        // 3. Thu ngân sidebar menu renders white-emerald shell & hides Hàng hóa, Kho, Sổ quỹ, Báo cáo, Cài đặt
        $cashierUser = User::factory()->create(['name' => 'Lê Thu Ngân', 'is_active' => 1]);
        $cashierUser->assignRole(SampleRolesSeeder::ROLE_CASHIER);

        $cashierHome = $this->actingAs($cashierUser)->get(route('home'));
        $cashierHome->assertOk()
            ->assertSee('c-sidebar-light', false)
            ->assertSee('nd-sidebar', false)
            ->assertSee('images/logo-dark.png', false)
            ->assertSee('data-command-palette-trigger', false)
            ->assertSee('Tìm nhanh chức năng...')
            ->assertSee('data-testid="header-pos-cta"', false)
            ->assertSee('Bán hàng POS')
            ->assertSee('data-testid="header-quick-create-toggle"', false)
            ->assertSee('data-testid="header-user-avatar-initial"', false)
            ->assertSee('>L</span>', false)
            ->assertSee('data-testid="header-user-role">Thu ngân</span>', false)
            ->assertDontSee('gravatar.com', false)
            ->assertDontSee('src=""', false)
            ->assertSee('Bán hàng')
            ->assertSee('Khách hàng')
            ->assertDontSee('Báo cáo lãi lỗ')
            ->assertDontSee('Sổ quỹ')
            ->assertDontSee('Cài đặt hệ thống');

        // 4. Thủ kho also sees the white-emerald sidebar, role badge, and only authorized Quick Create actions (no POS button)
        $warehouseUser = User::factory()->create(['name' => 'Phạm Thủ Kho', 'is_active' => 1]);
        $warehouseUser->assignRole(SampleRolesSeeder::ROLE_WAREHOUSE);

        $warehouseHome = $this->actingAs($warehouseUser)->get(route('home'));
        $warehouseHome->assertOk()
            ->assertSee('c-sidebar-light', false)
            ->assertSee('nd-sidebar', false)
            ->assertSee('data-command-palette-trigger', false)
            ->assertSee('data-testid="header-user-role">Thủ kho</span>', false)
            ->assertSee('data-testid="header-quick-create-toggle"', false)
            ->assertSee('Lập phiếu kiểm kho')
            ->assertDontSee('data-testid="header-pos-cta"', false);
    }
}

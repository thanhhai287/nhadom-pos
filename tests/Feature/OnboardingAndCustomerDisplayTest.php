<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\Product\Entities\Product;
use Modules\Setting\Entities\Setting;
use Modules\User\Entities\Role;
use Tests\TestCase;

class OnboardingAndCustomerDisplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_onboarding_checklist_automatically_advances_from_0_to_3_steps(): void
    {
        $this->actingAsAdmin();

        // Step 0/3: Default unconfigured store info & no bank account, 0 products, 0 completed sales
        $res0 = $this->get('/home');
        $res0->assertOk()
            ->assertSee('data-testid="onboarding-checklist"', false)
            ->assertSee('data-completed-steps="0"', false)
            ->assertSee('0/3 bước hoàn thành')
            ->assertSee('Nhập thông tin cửa hàng và tài khoản nhận tiền')
            ->assertSee('Thêm sản phẩm đầu tiên')
            ->assertSee('Bán đơn hàng đầu tiên')
            ->assertSee('/settings', false)
            ->assertSee('/products/create', false)
            ->assertSee('/app/pos', false);

        // Step 1/3: Configure store bank receiving account (or update store info)
        Setting::query()->update([
            'company_name' => 'Cửa hàng Tạp hóa Minh Tâm',
            'bank_bin' => '970436',
            'bank_account_no' => '0071001234567',
            'bank_account_name' => 'NGUYEN MINH TAM',
        ]);
        Cache::forget('settings');

        $res1 = $this->get('/home');
        $res1->assertOk()
            ->assertSee('data-completed-steps="1"', false)
            ->assertSee('1/3 bước hoàn thành');

        // Step 2/3: Add first product
        $product = Product::factory()->create([
            'product_name' => 'Nước mắm Phú Quốc 500ml',
            'product_code' => 'NM-PQ-500',
            'product_price' => 65000,
            'product_quantity' => 30,
        ]);

        $res2 = $this->get('/home');
        $res2->assertOk()
            ->assertSee('data-completed-steps="2"', false)
            ->assertSee('2/3 bước hoàn thành');

        // Step 3/3: Complete first POS sale -> 3/3 completed & collapsible!
        $this->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
            'payment_method' => 'cash',
            'paid_amount' => 65000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        $res3 = $this->get('/home');
        $res3->assertOk()
            ->assertSee('data-completed-steps="3"', false)
            ->assertSee('3/3 bước hoàn thành')
            ->assertSee('data-testid="onboarding-collapse-toggle"', false);
    }

    public function test_primary_list_pages_render_guided_vietnamese_empty_states_when_empty(): void
    {
        $this->actingAsAdmin();

        $expectations = [
            '/products' => [
                'testid' => 'empty-state-products',
                'title' => 'Chưa có sản phẩm nào trong cửa hàng',
                'cta' => '/products/create',
            ],
            '/sales' => [
                'testid' => 'empty-state-sales',
                'title' => 'Chưa có đơn bán hàng nào',
                'cta' => '/app/pos',
            ],
            '/customers' => [
                'testid' => 'empty-state-customers',
                'title' => 'Chưa có khách hàng thân thiết nào',
                'cta' => '/customers/create',
            ],
            '/promotions' => [
                'testid' => 'empty-state-promotions',
                'title' => 'Chưa có chương trình khuyến mãi nào',
                'cta' => '/promotions/create',
            ],
            '/vouchers' => [
                'testid' => 'empty-state-vouchers',
                'title' => 'Chưa có mã giảm giá nào',
                'cta' => '#createVoucherModal',
            ],
            '/stocktakes' => [
                'testid' => 'empty-state-stocktakes',
                'title' => 'Chưa có phiếu kiểm kho nào',
                'cta' => '/stocktakes/create',
            ],
            '/cashbook' => [
                'testid' => 'empty-state-cashbook',
                'title' => 'Chưa có phiếu thu chi nào trong sổ quỹ',
                'cta' => '#createReceiptModal',
            ],
        ];

        foreach ($expectations as $uri => $expected) {
            $res = $this->get($uri);
            $res->assertOk()
                ->assertSee('nd-empty-state', false)
                ->assertSee('data-testid="' . $expected['testid'] . '"', false)
                ->assertSee($expected['title'])
                ->assertSee($expected['cta'], false);
        }
    }

    public function test_customer_display_route_enforces_auth_and_pos_permission_and_mounts_dark_customer_display(): void
    {
        // 1. Guest -> redirected to /login
        $this->get('/app/pos/customer-display')
            ->assertRedirect('/login');

        // 2. Authenticated user WITHOUT create_pos_sales -> 403
        $this->seedBaselineData();
        $inventoryRole = Role::firstOrCreate(['name' => 'InventoryStaffOnly']);
        $inventoryRole->syncPermissions(['access_products']);
        $inventoryUser = User::factory()->create(['is_active' => 1]);
        $inventoryUser->assignRole($inventoryRole);

        $this->actingAs($inventoryUser)
            ->get('/app/pos/customer-display')
            ->assertStatus(403);

        // 3. Cashier WITH create_pos_sales -> 200 dark customer display & POS toolbar has customer-display-url
        $this->actingAsCashier();

        Setting::query()->update([
            'company_name' => 'Siêu thị Mini Nhà Đòm',
            'bank_bin' => '970422',
            'bank_short_name' => 'MBBank',
            'bank_account_no' => '999988887777',
        ]);
        Cache::forget('settings');

        $displayRes = $this->get('/app/pos/customer-display');
        $displayRes->assertOk()
            ->assertSee('lang="vi"', false)
            ->assertSee('nd-customer-display-body', false)
            ->assertSee('<customer-display-app', false)
            ->assertSee('Siêu thị Mini Nhà Đòm')
            ->assertSee('999988887777', false);

        $posRes = $this->get('/app/pos');
        $posRes->assertOk()
            ->assertSee('customer-display-url="/app/pos/customer-display"', false);
    }
}

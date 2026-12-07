<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Cashbook\Services\CashbookService;
use Modules\People\Entities\Province;
use Modules\People\Entities\Ward;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\StockMovement;
use Modules\Sale\Entities\Sale;
use Modules\Setting\Entities\Setting;
use Modules\User\Entities\Role;
use Tests\TestCase;

class OnlineShopAndOrdersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('127.0.0.1');
    }

    /**
     * @return array{0: Province, 1: Ward}
     */
    private function seedSampleLocation(): array
    {
        $province = Province::firstOrCreate(
            ['code' => '79'],
            ['name' => 'Thành phố Hồ Chí Minh']
        );
        $ward = Ward::firstOrCreate(
            ['code' => '26734'],
            [
                'name' => 'Phường Bến Nghé',
                'province_code' => $province->code,
            ]
        );

        return [$province, $ward];
    }

    public function test_public_shop_renders_only_online_products_with_open_graph_seo_tags_and_product_admin_toggles_is_online(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        Setting::query()->update([
            'company_name' => 'Cửa hàng Đặc sản Nhà Đòm',
            'company_phone' => '0909123456',
            'company_address' => '123 Lê Lợi, Phường Bến Nghé, TP. Hồ Chí Minh',
        ]);
        Cache::forget('settings');

        $catCoffee = Category::create([
            'category_code' => 'CF-ONLINE',
            'category_name' => 'Cà phê rang xay',
        ]);
        $catInternal = Category::create([
            'category_code' => 'NL-NOIBO',
            'category_name' => 'Nguyên liệu pha chế nội bộ',
        ]);

        $onlineProduct = Product::factory()->create([
            'category_id' => $catCoffee->id,
            'product_name' => 'Cà phê Arabica Cầu Đất 500g',
            'product_code' => 'CF-ARA-500',
            'product_price' => 150000,
            'product_is_discount' => 1,
            'product_discount_percentage' => 10, // Effective price = 135,000 VND
            'is_online' => true,
        ]);

        $offlineOnlyProduct = Product::factory()->create([
            'category_id' => $catInternal->id,
            'product_name' => 'Đá viên tinh khiết bao 20kg',
            'product_code' => 'DA-20KG',
            'product_price' => 25000,
            'is_online' => false,
        ]);

        // Guest访问 /shop (logout first to ensure zero auth dependency)
        auth()->logout();

        $shopRes = $this->get('/shop');
        $shopRes->assertOk()
            ->assertSee('lang="vi"', false)
            ->assertSee('<meta name="description"', false)
            ->assertSee('<meta property="og:locale" content="vi_VN">', false)
            ->assertSee('<meta property="og:type" content="website">', false)
            ->assertSee('<meta property="og:title" content="Cửa hàng Đặc sản Nhà Đòm — Đặt hàng trực tuyến">', false)
            ->assertSee('<meta property="og:description"', false)
            ->assertSee('<meta property="og:url"', false)
            ->assertSee('<meta property="og:image"', false)
            ->assertSee('Cà phê Arabica Cầu Đất 500g')
            ->assertSee('135.000')
            ->assertDontSee('Đá viên tinh khiết bao 20kg');

        // Search filter on /shop
        $this->get('/shop?q=Arabica')
            ->assertOk()
            ->assertSee('Cà phê Arabica Cầu Đất 500g');

        $this->get('/shop?q=KhongTonTaiXYZ')
            ->assertOk()
            ->assertSee('Chưa tìm thấy sản phẩm phù hợp');

        // Admin toggles is_online = false via ProductController@update
        $this->actingAs($admin)
            ->patch(route('products.update', $onlineProduct->id), [
                'product_name' => $onlineProduct->product_name,
                'product_code' => $onlineProduct->product_code,
                'category_id' => $catCoffee->id,
                'product_cost' => 90000,
                'product_price' => 150000,
                'product_unit' => 'Gói',
                'is_online' => 0,
            ])
            ->assertRedirect(route('products.index'));

        $this->assertFalse($onlineProduct->fresh()->is_online);

        auth()->logout();
        $this->get('/shop')
            ->assertOk()
            ->assertDontSee('Cà phê Arabica Cầu Đất 500g')
            ->assertDontSee('Đá viên tinh khiết bao 20kg');
    }

    public function test_online_order_lifecycle_preserves_stock_until_confirmation_restores_on_cancel_and_records_cashbook_on_complete(): void
    {
        $this->seedBaselineData();

        Setting::query()->update([
            'company_name' => 'Tạp hóa Nhà Đòm',
            'vietqr_enabled' => true,
            'bank_bin' => '970436',
            'bank_short_name' => 'Vietcombank',
            'bank_account_no' => '0071009988776',
            'bank_account_name' => 'CUA HANG NHA DOM',
        ]);
        Cache::forget('settings');

        [$province, $ward] = $this->seedSampleLocation();

        // Public wards endpoint returns wards for 2-level address picker
        $this->getJson('/shop/locations/wards?province_code=' . urlencode($province->code))
            ->assertOk()
            ->assertJsonFragment(['code' => $ward->code, 'name' => $ward->name]);

        $product = Product::factory()->create([
            'product_name' => 'Mật ong hoa cà phê 1 Lít',
            'product_code' => 'MO-CF-1L',
            'product_cost' => 110000,
            'product_price' => 180000,
            'product_quantity' => 20,
            'is_online' => true,
        ]);

        $offlineProduct = Product::factory()->create([
            'product_name' => 'Sản phẩm ngừng bán online',
            'product_price' => 50000,
            'is_online' => false,
        ]);

        // Attempting to order an offline-only product -> 422
        $this->postJson('/shop/orders', [
            'customer_name' => 'Nguyễn Văn An',
            'customer_phone' => '+84 908 111 222',
            'province_code' => $province->code,
            'ward_code' => $ward->code,
            'address_detail' => '45 Trần Hưng Đạo',
            'payment_method' => 'cod',
            'items' => [
                ['product_id' => $offlineProduct->id, 'quantity' => 1],
            ],
        ])->assertStatus(422);

        // 1. Place valid VietQR online order (even if client sends tampered price = 1 VND, server calculates 2 * 180,000 = 360,000 VND!)
        $orderRes = $this->postJson('/shop/orders', [
            'website_url' => '',
            'customer_name' => 'Trần Thị Bích Ngọc',
            'customer_phone' => '+84 912.345.678',
            'province_code' => $province->code,
            'ward_code' => $ward->code,
            'address_detail' => '88 Nguyễn Văn Cừ',
            'payment_method' => 'vietqr',
            'note' => 'Giao giờ hành chính',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 1],
            ],
        ]);

        $orderRes->assertStatus(201)
            ->assertJsonPath('order.channel', 'online')
            ->assertJsonPath('order.status', 'Pending')
            ->assertJsonPath('order.total_amount', 360000);

        $publicToken = (string) $orderRes->json('order.public_order_token');
        $this->assertGreaterThanOrEqual(32, strlen($publicToken));

        $sale = Sale::query()->where('public_order_token', $publicToken)->firstOrFail();
        $this->assertSame('0912345678', $sale->shipping_receiver_phone);
        $this->assertNull($sale->stock_deducted_at);

        // CRITICAL INVARIANT: Pending online order MUST NOT deduct stock yet!
        $this->assertSame(20, (int) $product->fresh()->product_quantity);
        $this->assertSame(
            0,
            StockMovement::query()
                ->where('reference_type', $sale->getMorphClass())
                ->where('reference_id', $sale->id)
                ->count()
        );

        // Public order confirmation page renders VietQR QR image with exact 360,000 VND amount
        $this->get('/shop/orders/' . $publicToken)
            ->assertOk()
            ->assertSee($sale->reference)
            ->assertSee('360.000')
            ->assertSee('data-testid="shop-order-vietqr"', false)
            ->assertSee('https://img.vietqr.io/image/970436-0071009988776-compact2.png', false)
            ->assertSee('amount=360000', false);

        // 2. Admin header and menu display badge = 1 pending online order
        $admin = $this->createAdminUser();
        $this->actingAs($admin);
        $this->get('/home')
            ->assertOk()
            ->assertSee('data-testid="header-online-orders-badge"', false)
            ->assertSee('<span class="badge badge-danger ml-auto" data-testid="menu-online-orders-badge">1</span>', false);

        // 3. Confirm online order -> deducts stock NOW (20 -> 18) via StockService!
        $this->post(route('online-orders.confirm', $sale->id))
            ->assertRedirect();

        $sale->refresh();
        $this->assertSame('Confirmed', $sale->status);
        $this->assertNotNull($sale->stock_deducted_at);
        $this->assertSame(18, (int) $product->fresh()->product_quantity);
        $this->assertSame(
            -2,
            (int) StockMovement::query()
                ->where('reference_type', $sale->getMorphClass())
                ->where('reference_id', $sale->id)
                ->sum('quantity')
        );

        // Pending badge drops back to 0 after confirmation
        $this->get('/online-orders')
            ->assertOk()
            ->assertDontSee('data-testid="menu-online-orders-badge"', false);

        // 4. Complete online order -> records SalePayment & exact 1 Cashbook PT- receipt voucher (+360,000 VND)!
        $cashbook = app(CashbookService::class);
        $balanceBefore = $cashbook->balance();
        $vouchersBefore = CashVoucher::query()->count();

        $this->post(route('online-orders.complete', $sale->id), [
            'collect_payment' => 1,
        ])->assertRedirect();

        $sale->refresh();
        $this->assertSame('Completed', $sale->status);
        $this->assertSame('Paid', $sale->payment_status);
        $this->assertSame(360000, (int) round($sale->paid_amount));
        $this->assertSame(0, (int) round($sale->due_amount));
        $this->assertSame(18, (int) $product->fresh()->product_quantity); // No double stock deduction!
        $this->assertSame($vouchersBefore + 1, CashVoucher::query()->count());
        $this->assertSame($balanceBefore + 360000, $cashbook->balance());

        // 5. Place a 2nd order -> Confirm (18 -> 15) -> Cancel -> stock MUST be restored (15 -> 18)!
        $res2 = $this->postJson('/shop/orders', [
            'customer_name' => 'Lê Hoàng Nam',
            'customer_phone' => '0933445566',
            'province_code' => $province->code,
            'ward_code' => $ward->code,
            'address_detail' => '12 Lý Tự Trọng',
            'payment_method' => 'cod',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3],
            ],
        ])->assertStatus(201);

        $sale2 = Sale::findOrFail((int) $res2->json('order.id'));
        $this->actingAs($admin)->post(route('online-orders.confirm', $sale2->id))->assertRedirect();
        $this->assertSame(15, (int) $product->fresh()->product_quantity);

        $this->actingAs($admin)->post(route('online-orders.cancel', $sale2->id), [
            'reason' => 'Khách báo hủy đơn',
        ])->assertRedirect();

        $sale2->refresh();
        $this->assertSame('Cancelled', $sale2->status);
        $this->assertNull($sale2->stock_deducted_at);
        $this->assertSame(18, (int) $product->fresh()->product_quantity);

        // 6. Place a 3rd order -> Cancel while still Pending -> stock untouched (stays 18)!
        $res3 = $this->postJson('/shop/orders', [
            'customer_name' => 'Phạm Thu Hà',
            'customer_phone' => '0977889900',
            'province_code' => $province->code,
            'ward_code' => $ward->code,
            'address_detail' => '99 Hai Bà Trưng',
            'payment_method' => 'cod',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 4],
            ],
        ])->assertStatus(201);

        $sale3 = Sale::findOrFail((int) $res3->json('order.id'));
        $this->actingAs($admin)->post(route('online-orders.cancel', $sale3->id))->assertRedirect();
        $this->assertSame('Cancelled', $sale3->fresh()->status);
        $this->assertSame(18, (int) $product->fresh()->product_quantity);
    }

    public function test_honeypot_and_rate_limiter_block_spam_and_permissions_guard_admin_online_orders(): void
    {
        $this->seedBaselineData();

        [$province, $ward] = $this->seedSampleLocation();
        $product = Product::factory()->create([
            'product_price' => 40000,
            'is_online' => true,
        ]);

        // 1. Bot fills honeypot `website_url` -> blocked with 422 and zero Sale created!
        $this->postJson('/shop/orders', [
            'website_url' => 'https://spam-bot.example',
            'customer_name' => 'Spam Bot',
            'customer_phone' => '0901234567',
            'province_code' => $province->code,
            'ward_code' => $ward->code,
            'address_detail' => '1 Spam Street',
            'payment_method' => 'cod',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['website_url']);

        $this->assertSame(0, Sale::query()->count());

        // 2. Unauthorized staff without `access_online_orders` -> 403
        $limitedRole = Role::firstOrCreate(['name' => 'LimitedStaffNoOnline']);
        $limitedRole->syncPermissions(['access_products']);
        $limitedUser = User::factory()->create(['is_active' => 1]);
        $limitedUser->assignRole($limitedRole);

        $this->actingAs($limitedUser)
            ->get('/online-orders')
            ->assertStatus(403);

        // 3. Rate limiter throttle:shop-orders blocks > 10 submissions/min from same IP with 429
        auth()->logout();
        $hit429 = false;
        for ($i = 0; $i < 12; $i++) {
            $resp = $this->postJson('/shop/orders', [
                'website_url' => 'https://bot-flood.example',
                'customer_name' => 'Flood',
                'customer_phone' => '0901234567',
                'province_code' => $province->code,
                'ward_code' => $ward->code,
                'address_detail' => 'Flood',
                'payment_method' => 'cod',
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 1],
                ],
            ]);
            if ($resp->status() === 429) {
                $hit429 = true;
                break;
            }
        }

        $this->assertTrue($hit429, 'Expected throttle:shop-orders rate limiter to return HTTP 429 after 10 requests/minute.');
    }
}

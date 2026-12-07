<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Modules\Cashbook\Entities\CashAccount;
use Modules\Cashbook\Entities\CashVoucher;
use Modules\Cashbook\Services\CashbookService;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Supplier;
use Modules\People\Services\DebtService;
use Modules\Product\Entities\Product;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\Setting\Entities\Setting;
use Tests\TestCase;

class DebtAndCreditLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_fifo_customer_debt_collection_allocates_oldest_invoices_first_creates_payments_and_cashbook_receipts(): void
    {
        $admin = $this->createAdminUser(['name' => 'Quản Lý Công Nợ']);
        $cashbook = app(CashbookService::class);
        $bankMain = CashAccount::where('code', CashAccount::CODE_BANK_MAIN)->firstOrFail();

        $customer = Customer::factory()->create([
            'customer_name' => 'Chị Thu Trang',
            'customer_phone' => '0918111222',
        ]);

        // Create 3 unpaid sales with ascending dates (out-of-order insertion to prove date FIFO!)
        $sale2 = Sale::create([
            'date' => now()->subDays(20)->format('Y-m-d H:i:s'),
            'customer_id' => $customer->id,
            'customer_name' => $customer->customer_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 150000 * 100,
            'paid_amount' => 0,
            'due_amount' => 150000 * 100,
            'status' => 'Completed',
            'payment_status' => 'Unpaid',
            'payment_method' => 'Credit',
        ]);

        $sale1Oldest = Sale::create([
            'date' => now()->subDays(45)->format('Y-m-d H:i:s'),
            'customer_id' => $customer->id,
            'customer_name' => $customer->customer_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100000 * 100,
            'paid_amount' => 0,
            'due_amount' => 100000 * 100,
            'status' => 'Completed',
            'payment_status' => 'Unpaid',
            'payment_method' => 'Credit',
        ]);

        $sale3Newest = Sale::create([
            'date' => now()->subDays(5)->format('Y-m-d H:i:s'),
            'customer_id' => $customer->id,
            'customer_name' => $customer->customer_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 200000 * 100,
            'paid_amount' => 0,
            'due_amount' => 200000 * 100,
            'status' => 'Completed',
            'payment_status' => 'Unpaid',
            'payment_method' => 'Credit',
        ]);

        // Real-time hook automatically synced debt_amount = 450,000 VND
        $this->assertSame(450000, (int) round($customer->fresh()->debt_amount));

        // Collect 320,000 VND via Bank Transfer -> pays Sale 1 (100k), Sale 2 (150k), and 70k of Sale 3!
        $collectRes = $this->actingAs($admin)->postJson(route('debts.customers.collect', $customer->id), [
            'amount' => 320000,
            'payment_method' => 'Bank Transfer',
            'note' => 'Chị Trang chuyển khoản trả nợ đợt 1',
        ]);

        $collectRes->assertOk()
            ->assertJsonPath('collected_amount', 320000)
            ->assertJsonPath('remaining_debt', 130000)
            ->assertJsonPath('allocations.0.sale_id', $sale1Oldest->id)
            ->assertJsonPath('allocations.0.allocated_amount', 100000)
            ->assertJsonPath('allocations.0.payment_status', 'Paid')
            ->assertJsonPath('allocations.1.sale_id', $sale2->id)
            ->assertJsonPath('allocations.1.allocated_amount', 150000)
            ->assertJsonPath('allocations.1.payment_status', 'Paid')
            ->assertJsonPath('allocations.2.sale_id', $sale3Newest->id)
            ->assertJsonPath('allocations.2.allocated_amount', 70000)
            ->assertJsonPath('allocations.2.remaining_due', 130000)
            ->assertJsonPath('allocations.2.payment_status', 'Partial');

        $this->assertSame(0, (int) round($sale1Oldest->fresh()->due_amount));
        $this->assertSame('Paid', $sale1Oldest->fresh()->payment_status);
        $this->assertSame(0, (int) round($sale2->fresh()->due_amount));
        $this->assertSame('Paid', $sale2->fresh()->payment_status);
        $this->assertSame(130000, (int) round($sale3Newest->fresh()->due_amount));
        $this->assertSame(70000, (int) round($sale3Newest->fresh()->paid_amount));
        $this->assertSame('Partial', $sale3Newest->fresh()->payment_status);

        // 3 SalePayment rows and 3 PT- Cashbook vouchers totaling +320,000 in Bank account
        $this->assertSame(3, SalePayment::count());
        $this->assertCount(3, $collectRes->json('voucher_codes'));
        $this->assertSame(320000, $cashbook->balance($bankMain->id));
        $this->assertSame(130000, (int) round($customer->fresh()->debt_amount));

        // Over-collection (> 130,000) rejected with 422
        $this->actingAs($admin)->postJson(route('debts.customers.collect', $customer->id), [
            'amount' => 150000,
            'payment_method' => 'Cash',
        ])->assertStatus(422)->assertJsonValidationErrors(['amount']);

        // Tamper DB column directly and verify `php artisan debt:recalculate` repairs it accurately
        DB::table('customers')->where('id', $customer->id)->update(['debt_amount' => 99999900]);
        Artisan::call('debt:recalculate');
        $this->assertSame(130000, (int) round($customer->fresh()->debt_amount));
    }

    public function test_fifo_supplier_debt_payment_allocates_oldest_purchases_and_creates_pc_vouchers(): void
    {
        $admin = $this->createAdminUser();
        $cashbook = app(CashbookService::class);
        $cashMain = CashAccount::where('code', CashAccount::CODE_CASH_MAIN)->firstOrFail();

        $supplier = Supplier::factory()->create([
            'supplier_name' => 'Công ty Thực Phẩm Việt',
            'supplier_phone' => '0903444555',
        ]);

        $pOld = Purchase::create([
            'date' => now()->subDays(40)->format('Y-m-d H:i:s'),
            'supplier_id' => $supplier->id,
            'supplier_name' => $supplier->supplier_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 200000 * 100,
            'paid_amount' => 0,
            'due_amount' => 200000 * 100,
            'status' => 'Completed',
            'payment_status' => 'Unpaid',
            'payment_method' => 'Credit',
        ]);

        $pNew = Purchase::create([
            'date' => now()->subDays(10)->format('Y-m-d H:i:s'),
            'supplier_id' => $supplier->id,
            'supplier_name' => $supplier->supplier_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 300000 * 100,
            'paid_amount' => 0,
            'due_amount' => 300000 * 100,
            'status' => 'Completed',
            'payment_status' => 'Unpaid',
            'payment_method' => 'Credit',
        ]);

        $this->assertSame(500000, (int) round($supplier->fresh()->debt_amount));

        $payRes = $this->actingAs($admin)->postJson(route('debts.suppliers.pay', $supplier->id), [
            'amount' => 280000,
            'payment_method' => 'Cash',
            'note' => 'Thanh toán tiền mặt cho NCC',
        ]);

        $payRes->assertOk()
            ->assertJsonPath('paid_amount', 280000)
            ->assertJsonPath('remaining_debt', 220000)
            ->assertJsonPath('allocations.0.purchase_id', $pOld->id)
            ->assertJsonPath('allocations.0.allocated_amount', 200000)
            ->assertJsonPath('allocations.1.purchase_id', $pNew->id)
            ->assertJsonPath('allocations.1.allocated_amount', 80000);

        $this->assertSame('Paid', $pOld->fresh()->payment_status);
        $this->assertSame('Partial', $pNew->fresh()->payment_status);
        $this->assertSame(220000, (int) round($pNew->fresh()->due_amount));
        $this->assertSame(2, PurchasePayment::count());
        $this->assertSame(-280000, $cashbook->balance($cashMain->id));
        $this->assertSame(220000, (int) round($supplier->fresh()->debt_amount));
    }

    public function test_pos_checkout_enforces_credit_limits_by_amount_and_days_in_block_and_warn_modes(): void
    {
        $admin = $this->createAdminUser();
        $product = Product::factory()->create(['product_price' => 200000, 'product_quantity' => 50]);

        // 1. Block by credit_limit_amount (customer owes 300k, limit 400k, tries to borrow +200k = 500k)
        $customerAmt = Customer::factory()->create([
            'customer_name' => 'Khách Giới Hạn Tiền',
            'credit_limit_amount' => 400000 * 100,
            'credit_limit_mode' => 'block',
        ]);

        // First credit order: 1.5 -> 1 item = 200k + partial? Let's sell 2 items (400k), pay 100k -> due 300k <= 400k (OK!)
        $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'customer_id' => $customerAmt->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        $this->assertSame(300000, (int) round($customerAmt->fresh()->debt_amount));

        // Second credit order: 1 item (200k), paid 0 -> projected debt 500k > 400k -> BLOCKED 422!
        $blockedAmt = $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'customer_id' => $customerAmt->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 0]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $blockedAmt->assertStatus(422)->assertJsonValidationErrors(['credit_limit']);

        // Paying full cash (due = 0) on the exact same customer STILL succeeds!
        $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'customer_id' => $customerAmt->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 200000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        // 2. Block by credit_limit_days (customer has 35-day-old unpaid invoice, limit = 30 days)
        $customerDays = Customer::factory()->create([
            'customer_name' => 'Khách Quá Hạn Ngày',
            'credit_limit_amount' => 5000000 * 100,
            'credit_limit_days' => 30,
            'credit_limit_mode' => 'block',
        ]);

        Sale::create([
            'date' => now()->subDays(35)->format('Y-m-d H:i:s'),
            'customer_id' => $customerDays->id,
            'customer_name' => $customerDays->customer_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100000 * 100,
            'paid_amount' => 0,
            'due_amount' => 100000 * 100,
            'status' => 'Completed',
            'payment_status' => 'Unpaid',
            'payment_method' => 'Credit',
        ]);

        $blockedDays = $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'customer_id' => $customerDays->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 0]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $blockedDays->assertStatus(422)->assertJsonValidationErrors(['credit_limit']);

        // 3. Warn mode (store-wide default limit 150k in 'warn' mode allows sale and returns credit_warning!)
        Setting::query()->update([
            'default_credit_limit_amount' => 150000 * 100,
            'default_credit_limit_mode' => 'warn',
        ]);
        cache()->forget('settings');

        $customerWarn = Customer::factory()->create([
            'customer_name' => 'Khách Cảnh Báo',
            'credit_limit_amount' => null,
            'credit_limit_days' => null,
        ]);

        $warnRes = $this->actingAs($admin)->postJson(route('app.pos.checkout'), [
            'customer_id' => $customerWarn->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]], // 200k > 150k store limit
            'payments' => [['method' => 'cash', 'amount' => 0]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $warnRes->assertStatus(201);
        $this->assertNotEmpty($warnRes->json('credit_warning'));
        $this->assertStringContainsString('150.000', (string) $warnRes->json('credit_warning'));
        $this->assertSame(200000, (int) round($customerWarn->fresh()->debt_amount));
    }

    public function test_signed_debt_reminder_link_renders_vietqr_without_sequential_id_and_rejects_expired_or_tampered_links_with_403(): void
    {
        $admin = $this->createAdminUser();

        Setting::query()->update([
            'vietqr_enabled' => true,
            'bank_bin' => '970436',
            'bank_short_name' => 'Vietcombank',
            'bank_account_no' => '0123456789',
            'bank_account_name' => 'NHA DOM POS',
        ]);
        cache()->forget('settings');

        $targetCustomer = Customer::factory()->create([
            'customer_name' => 'Đặng Hoàng Long',
            'customer_phone' => '0988777666',
        ]);

        $otherCustomer = Customer::factory()->create([
            'customer_name' => 'Khách Bí Mật Khác',
            'customer_phone' => '0977666555',
        ]);

        $targetSale = Sale::create([
            'date' => now()->subDays(12)->format('Y-m-d H:i:s'),
            'customer_id' => $targetCustomer->id,
            'customer_name' => $targetCustomer->customer_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 500000 * 100,
            'paid_amount' => 120000 * 100,
            'due_amount' => 380000 * 100,
            'status' => 'Completed',
            'payment_status' => 'Partial',
            'payment_method' => 'Cash',
        ]);

        $otherSale = Sale::create([
            'date' => now()->subDays(8)->format('Y-m-d H:i:s'),
            'customer_id' => $otherCustomer->id,
            'customer_name' => $otherCustomer->customer_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 900000 * 100,
            'paid_amount' => 0,
            'due_amount' => 900000 * 100,
            'status' => 'Completed',
            'payment_status' => 'Unpaid',
            'payment_method' => 'Credit',
        ]);

        $reminderRes = $this->actingAs($admin)->postJson(route('debts.customers.reminder', $targetCustomer->id), [
            'next_reminder_at' => now()->subHour()->format('Y-m-d H:i:s'),
        ]);
        $reminderRes->assertOk();

        $signedUrl = (string) $reminderRes->json('signed_url');
        $zaloUrl = (string) $reminderRes->json('zalo_url');
        $message = (string) $reminderRes->json('message');

        $this->assertSame('https://zalo.me/0988777666', $zaloUrl);
        $this->assertStringContainsString($signedUrl, $message);

        // Verify URL path contains UUID public_debt_token and NEVER contains sequential customer ID
        $parsedPath = (string) parse_url($signedUrl, PHP_URL_PATH);
        $this->assertTrue(Str::isUuid($targetCustomer->fresh()->public_debt_token));
        $this->assertStringContainsString($targetCustomer->fresh()->public_debt_token, $parsedPath);
        $this->assertDoesNotMatchRegularExpression('#/cong-no/\d+$#', $parsedPath);

        // Guest (unauthenticated) opens valid signed link -> 200 OK with exact customer debt, invoice, and VietQR amount=380000
        auth()->logout();

        $publicRes = $this->get($signedUrl);
        $publicRes->assertOk()
            ->assertSee('Đặng Hoàng Long')
            ->assertSee($targetSale->reference)
            ->assertSee(format_currency(380000))
            ->assertSee('https://img.vietqr.io/image/970436-0123456789-', false)
            ->assertSee('amount=380000', false)
            ->assertDontSee('Khách Bí Mật Khác')
            ->assertDontSee($otherSale->reference);

        // Tamper 1 character in signature -> HTTP 403
        $lastChar = substr($signedUrl, -1);
        $tamperedSigUrl = substr($signedUrl, 0, -1) . ($lastChar === 'a' ? 'b' : 'a');
        $this->get($tamperedSigUrl)->assertStatus(403);

        // Tamper token in path while keeping signature -> HTTP 403
        $tamperedTokenUrl = str_replace(
            $targetCustomer->public_debt_token,
            $otherCustomer->public_debt_token,
            $signedUrl
        );
        $this->get($tamperedTokenUrl)->assertStatus(403);

        // Expired signed URL -> HTTP 403
        $expiredUrl = URL::temporarySignedRoute(
            'public.customer-debt.show',
            now()->subMinute(),
            ['token' => $targetCustomer->public_debt_token]
        );
        $this->get($expiredUrl)->assertStatus(403);

        // Unsigned URL -> HTTP 403
        $this->get('/cong-no/' . $targetCustomer->public_debt_token)->assertStatus(403);
    }

    public function test_aging_report_buckets_0_30_31_60_and_over_60_days_accurately_and_checks_bigint_schema(): void
    {
        $admin = $this->createAdminUser();
        $cashier = $this->createCashierUser();

        $customer = Customer::factory()->create(['customer_name' => 'Khách Tuổi Nợ']);

        foreach ([
            ['days' => 10, 'due' => 100000],
            ['days' => 45, 'due' => 200000],
            ['days' => 75, 'due' => 350000],
        ] as $entry) {
            Sale::create([
                'date' => now()->subDays($entry['days'])->format('Y-m-d H:i:s'),
                'customer_id' => $customer->id,
                'customer_name' => $customer->customer_name,
                'tax_percentage' => 0,
                'tax_amount' => 0,
                'discount_percentage' => 0,
                'discount_amount' => 0,
                'shipping_amount' => 0,
                'total_amount' => $entry['due'] * 100,
                'paid_amount' => 0,
                'due_amount' => $entry['due'] * 100,
                'status' => 'Completed',
                'payment_status' => 'Unpaid',
                'payment_method' => 'Credit',
            ]);
        }

        $report = app(DebtService::class)->customerAgingReport();
        $this->assertCount(1, $report['rows']);
        $this->assertSame(100000, $report['rows'][0]['bucket_0_30']);
        $this->assertSame(200000, $report['rows'][0]['bucket_31_60']);
        $this->assertSame(350000, $report['rows'][0]['bucket_over_60']);
        $this->assertSame(650000, $report['rows'][0]['total_debt']);

        $this->actingAs($admin)->get(route('debts.index'))
            ->assertOk()
            ->assertSee('0–30 ngày')
            ->assertSee('31–60 ngày')
            ->assertSee('Trên 60 ngày')
            ->assertSee('Sao chép tin nhắn')
            ->assertSee('Mở Zalo')
            ->assertSee(format_currency(650000));

        $this->actingAs($cashier)->get(route('debts.index'))->assertStatus(403);

        // BIGINT schema assertion for all T23 monetary columns
        $database = DB::connection()->getDatabaseName();
        foreach ([
            ['customers', 'debt_amount'],
            ['customers', 'credit_limit_amount'],
            ['suppliers', 'debt_amount'],
            ['debt_adjustments', 'amount'],
            ['settings', 'default_credit_limit_amount'],
        ] as [$table, $column]) {
            $type = DB::table('information_schema.COLUMNS')
                ->where('TABLE_SCHEMA', $database)
                ->where('TABLE_NAME', $table)
                ->where('COLUMN_NAME', $column)
                ->value('DATA_TYPE');

            $this->assertSame('bigint', $type, "Expected {$table}.{$column} to be bigint");
        }
    }
}

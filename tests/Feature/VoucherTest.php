<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Promotion;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\Voucher;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class VoucherTest extends TestCase
{
    use RefreshDatabase;

    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_string($path) && is_file($path)) {
                @unlink($path);
            }
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    public function test_case_insensitive_voucher_validation_checkout_row_lock_and_stacking(): void
    {
        $admin = $this->createAdminUser();
        $cashier = $this->createCashierUser();

        $product = Product::factory()->create([
            'product_price' => 150000,
            'product_quantity' => 50,
        ]);

        // Create voucher via admin store route: 20% off, max 50,000 VND, min_order 200,000 VND, stackable = true
        $this->actingAs($admin)->postJson(route('vouchers.store'), [
            'code' => 'tet2026',
            'name' => 'Lì xì Tết 20%',
            'discount_type' => 'percent',
            'discount_value' => 20,
            'max_discount_amount' => 50000,
            'min_order_amount' => 200000,
            'is_stackable' => true,
            'is_active' => true,
        ])->assertStatus(201);

        $voucher = Voucher::where('code', 'TET2026')->firstOrFail();

        // Active auto-apply promotion: -30,000 VND for orders >= 200,000 VND
        $promo = Promotion::create([
            'name' => 'Khuyến mãi đơn từ 200k giảm 30k',
            'type' => Promotion::TYPE_ORDER_DISCOUNT,
            'rules' => ['min_order_amount' => 200000, 'discount_type' => 'amount', 'discount_value' => 30000],
            'is_stackable' => true,
            'auto_apply' => true,
            'is_active' => true,
        ]);

        // 1. Immediate POS validation with lowercase & whitespace "  tet2026  "
        // Cart = 300,000, after promo = 270,000 -> 20% of 270,000 = 54,000 -> capped at 50,000!
        $valRes = $this->actingAs($cashier)->postJson(route('app.pos.vouchers.validate'), [
            'code' => '  tet2026  ',
            'order_subtotal' => 300000,
            'payable_after_promotions' => 270000,
        ]);
        $valRes->assertOk()
            ->assertJsonPath('data.code', 'TET2026')
            ->assertJsonPath('data.discount_amount', 50000);

        // 2. Checkout with mixed-case "TeT2026" -> verifies FOR UPDATE lock on vouchers, records voucher_usages + sale_promotions
        $queries = [];
        DB::listen(static function ($q) use (&$queries): void {
            $queries[] = strtolower($q->sql);
        });

        // Total = 300,000 - 30,000 (promo) - 50,000 (voucher) = 220,000 VND
        $checkout = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'voucher_code' => 'TeT2026',
            'payments' => [['method' => 'cash', 'amount' => 220000]],
            'client_uuid' => (string) Str::uuid(),
        ]);

        $checkout->assertStatus(201)
            ->assertJsonPath('total', 220000)
            ->assertJsonPath('discount_amount', 80000)
            ->assertJsonPath('voucher_code', 'TET2026')
            ->assertJsonPath('voucher_discount_amount', 50000);

        $hasVoucherForUpdate = collect($queries)->contains(
            static fn (string $sql): bool => str_contains($sql, 'vouchers') && str_contains($sql, 'for update')
        );
        $this->assertTrue($hasVoucherForUpdate, 'Expected SELECT ... FOR UPDATE on vouchers during checkout.');

        $saleId = $checkout->json('sale_id');
        $this->assertSame(1, (int) $voucher->fresh()->used_count);
        $this->assertSame(1, (int) $promo->fresh()->used_count);

        $this->assertDatabaseHas('voucher_usages', [
            'voucher_id' => $voucher->id,
            'sale_id' => $saleId,
            'discount_amount' => 5000000, // BIGINT × 100
        ]);
        $this->assertDatabaseHas('sale_promotions', [
            'sale_id' => $saleId,
            'voucher_id' => $voucher->id,
            'type' => 'voucher',
            'discount_amount' => 5000000,
        ]);

        // 3. Non-stackable voucher (is_stackable = false) replaces promotions cleanly
        $soloVoucher = Voucher::create([
            'code' => 'SOLO100K',
            'name' => 'Giảm độc lập 100k không cộng dồn',
            'discount_type' => 'amount',
            'discount_value' => 100000 * 100,
            'min_order_amount' => 200000 * 100,
            'is_stackable' => false,
            'is_active' => true,
        ]);

        $soloRes = $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 2]], // 300,000
            'voucher_code' => 'solo100k',
            'payments' => [['method' => 'cash', 'amount' => 200000]],
            'client_uuid' => (string) Str::uuid(),
        ]);
        $soloRes->assertStatus(201)
            ->assertJsonPath('total', 200000)
            ->assertJsonPath('discount_amount', 100000)
            ->assertJsonPath('voucher_code', 'SOLO100K');

        // Promo was NOT stacked, so promo used_count stayed at 1!
        $this->assertSame(1, (int) $promo->fresh()->used_count);
        $this->assertSame(1, (int) $soloVoucher->fresh()->used_count);
    }

    public function test_expired_not_started_min_order_and_total_and_per_customer_usage_limits_return_422(): void
    {
        $cashier = $this->createCashierUser();

        $product = Product::factory()->create([
            'product_price' => 100000,
            'product_quantity' => 100,
        ]);

        $c1 = Customer::create(['customer_name' => 'Khách 1', 'customer_phone' => '0941111111', 'phone_normalized' => '0941111111']);
        $c2 = Customer::create(['customer_name' => 'Khách 2', 'customer_phone' => '0942222222', 'phone_normalized' => '0942222222']);
        $c3 = Customer::create(['customer_name' => 'Khách 3', 'customer_phone' => '0943333333', 'phone_normalized' => '0943333333']);

        // 1. Expired voucher -> 422
        Voucher::create([
            'code' => 'EXPIRED50',
            'name' => 'Mã đã hết hạn',
            'discount_type' => 'amount',
            'discount_value' => 50000 * 100,
            'ends_at' => now()->subMinute(),
            'is_active' => true,
        ]);

        $this->actingAs($cashier)->postJson(route('app.pos.vouchers.validate'), [
            'code' => 'expired50',
            'order_subtotal' => 200000,
        ])->assertStatus(422)->assertJsonValidationErrors(['voucher_code']);

        $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'voucher_code' => 'expired50',
            'payments' => [['method' => 'cash', 'amount' => 150000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422)->assertJsonValidationErrors(['voucher_code']);

        // 2. Future (not yet started) voucher -> 422
        Voucher::create([
            'code' => 'FUTURE50',
            'name' => 'Mã chưa tới ngày',
            'discount_type' => 'amount',
            'discount_value' => 50000 * 100,
            'starts_at' => now()->addHour(),
            'is_active' => true,
        ]);

        $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'voucher_code' => 'future50',
            'payments' => [['method' => 'cash', 'amount' => 150000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422)->assertJsonValidationErrors(['voucher_code']);

        // 3. Below min_order_amount (100,000 < 200,000) -> 422
        $limitedVoucher = Voucher::create([
            'code' => 'VIP30K',
            'name' => 'Giảm 30k giới hạn 2 lượt tổng & 1 lượt/khách',
            'discount_type' => 'amount',
            'discount_value' => 30000 * 100,
            'min_order_amount' => 200000 * 100,
            'usage_limit_total' => 2,
            'usage_limit_per_customer' => 1,
            'is_active' => true,
        ]);

        $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => $c1->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]], // 100,000 < 200,000
            'voucher_code' => 'VIP30K',
            'payments' => [['method' => 'cash', 'amount' => 70000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422)->assertJsonValidationErrors(['voucher_code']);

        // Walk-in customer cannot use per-customer limited voucher -> 422
        $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => 1,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'voucher_code' => 'VIP30K',
            'payments' => [['method' => 'cash', 'amount' => 170000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422)->assertJsonValidationErrors(['voucher_code']);

        // 4. Customer 1 first use -> 201 (used_count = 1)
        $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => $c1->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'voucher_code' => 'vip30k',
            'payments' => [['method' => 'cash', 'amount' => 170000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201)->assertJsonPath('total', 170000);

        // Customer 1 second use -> 422 (exceeds usage_limit_per_customer = 1)
        $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => $c1->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'voucher_code' => 'vip30k',
            'payments' => [['method' => 'cash', 'amount' => 170000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422)->assertJsonValidationErrors(['voucher_code']);

        // Customer 2 first use -> 201 (used_count = 2 = usage_limit_total)
        $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => $c2->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'voucher_code' => 'VIP30K',
            'payments' => [['method' => 'cash', 'amount' => 170000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        // Customer 3 tries to use -> 422 (exceeds usage_limit_total = 2, used_count stays 2!)
        $this->actingAs($cashier)->postJson(route('app.pos.checkout'), [
            'customer_id' => $c3->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'voucher_code' => 'VIP30K',
            'payments' => [['method' => 'cash', 'amount' => 170000]],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422)->assertJsonValidationErrors(['voucher_code']);

        $this->assertSame(2, (int) $limitedVoucher->fresh()->used_count);
        $this->assertSame(2, Sale::count());
    }

    public function test_bulk_voucher_generation_excel_xlsx_export_permissions_and_bigint_schema(): void
    {
        $cashier = $this->createCashierUser();
        $admin = $this->createAdminUser();

        // Cashier denied access -> 403
        $this->actingAs($cashier)->get(route('vouchers.index'))->assertStatus(403);
        $this->actingAs($cashier)->postJson(route('vouchers.bulk'), [
            'prefix' => 'XUAN',
            'random_length' => 6,
            'quantity' => 5,
            'name' => 'Trái phép',
            'discount_type' => 'amount',
            'discount_value' => 20000,
        ])->assertStatus(403);
        $this->actingAs($cashier)->get(route('vouchers.export'))->assertStatus(403);

        // Admin views /vouchers
        $this->actingAs($admin)->get(route('vouchers.index'))
            ->assertOk()
            ->assertSee('Quản lý Mã giảm giá (Voucher)');

        // Admin generates 15 unique vouchers in bulk
        $bulkRes = $this->actingAs($admin)->postJson(route('vouchers.bulk'), [
            'prefix' => 'xuan2026',
            'random_length' => 6,
            'quantity' => 15,
            'name' => 'Đợt phát hành Xuân 2026',
            'discount_type' => 'amount',
            'discount_value' => 25000,
            'min_order_amount' => 100000,
            'usage_limit_total' => 1,
            'usage_limit_per_customer' => 1,
        ]);

        $bulkRes->assertStatus(201)->assertJsonPath('data.count', 15);
        $codes = $bulkRes->json('data.codes');
        $this->assertCount(15, $codes);
        $this->assertCount(15, array_unique($codes));
        foreach ($codes as $c) {
            $this->assertMatchesRegularExpression('/^XUAN2026-[A-Z0-9]{6}$/', $c);
        }

        // Export to Excel .xlsx and verify workbook contents
        $exportRes = $this->actingAs($admin)->get(route('vouchers.export', ['prefix' => 'XUAN2026']));
        $exportRes->assertOk();

        $file = $exportRes->baseResponse->getFile();
        $tmpCopy = tempnam(sys_get_temp_dir(), 'nhadom-vouchers-') . '.xlsx';
        copy($file->getPathname(), $tmpCopy);
        $this->tempFiles[] = $tmpCopy;

        $spreadsheet = IOFactory::load($tmpCopy);
        $rows = $spreadsheet->getActiveSheet()->toArray();
        $this->assertCount(16, $rows); // 1 header + 15 voucher rows
        $this->assertSame('Mã Voucher', $rows[0][0]);
        $this->assertSame('Tên chương trình', $rows[0][1]);

        $exportedCodes = array_map(static fn (array $r): string => (string) $r[0], array_slice($rows, 1));
        sort($codes);
        sort($exportedCodes);
        $this->assertSame($codes, $exportedCodes);

        // Verify BIGINT schema for all T26 monetary columns
        $database = DB::connection()->getDatabaseName();
        foreach ([
            ['vouchers', 'discount_value'],
            ['vouchers', 'max_discount_amount'],
            ['vouchers', 'min_order_amount'],
            ['voucher_usages', 'discount_amount'],
        ] as [$table, $col]) {
            $dataType = DB::table('information_schema.COLUMNS')
                ->where('TABLE_SCHEMA', $database)
                ->where('TABLE_NAME', $table)
                ->where('COLUMN_NAME', $col)
                ->value('DATA_TYPE');
            $this->assertSame('bigint', $dataType, "Expected {$table}.{$col} to be bigint");
        }
    }
}

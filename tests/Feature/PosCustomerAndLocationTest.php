<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\People\Database\Seeders\VietnamAdministrativeSeeder;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Province;
use Modules\People\Entities\Supplier;
use Modules\People\Entities\Ward;
use Modules\People\Services\PhoneNormalizer;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Tests\TestCase;

class PosCustomerAndLocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_phone_normalizer_handles_mobile_landline_and_rejects_invalid_numbers(): void
    {
        $this->assertSame('0912345678', PhoneNormalizer::normalizeOrFail('+84 912.345.678'));
        $this->assertSame('0912345678', PhoneNormalizer::normalizeOrFail('84912345678'));
        $this->assertSame('0912345678', PhoneNormalizer::normalizeOrFail('0912 345 678'));
        $this->assertSame('0841234567', PhoneNormalizer::normalizeOrFail('(084) 123-4567'));
        $this->assertSame('0356789012', PhoneNormalizer::normalizeOrFail('+84-356-789-012'));
        $this->assertSame('02838123456', PhoneNormalizer::normalizeOrFail('028 3812 3456'));
        $this->assertSame('02838123456', PhoneNormalizer::normalizeOrFail('+84 28.3812.3456'));
        $this->assertSame('0243825123', PhoneNormalizer::normalizeOrFail('024.3825.123'));

        $this->assertNull(PhoneNormalizer::tryNormalize('0000000000'));
        $this->assertNull(PhoneNormalizer::tryNormalize('0123456789'));
        $this->assertNull(PhoneNormalizer::tryNormalize('12345'));
        $this->assertNull(PhoneNormalizer::tryNormalize('khong-phai-sdt'));
    }

    public function test_vietnam_administrative_seeder_loads_34_provinces_and_3321_wards_idempotently(): void
    {
        $this->actingAsCashier();

        $this->seed(VietnamAdministrativeSeeder::class);
        $this->seed(VietnamAdministrativeSeeder::class);

        $this->assertSame(34, Province::count());
        $this->assertSame(3321, Ward::count());

        $provincesResponse = $this->getJson(route('app.pos.locations.provinces'))->assertOk();
        $this->assertCount(34, $provincesResponse->json('data'));

        $hcmWardsResponse = $this->getJson(route('app.pos.locations.wards', ['code' => '79']))->assertOk();
        $this->assertCount(168, $hcmWardsResponse->json('data'));
    }

    public function test_pos_customer_endpoints_enforce_permissions_validate_phones_and_prevent_duplicates(): void
    {
        $this->seedBaselineData();
        $this->seed(VietnamAdministrativeSeeder::class);

        $unprivileged = User::factory()->create(['is_active' => 1]);
        $this->actingAs($unprivileged)->getJson(route('app.pos.customers.index'))->assertStatus(403);
        $this->actingAs($unprivileged)->postJson(route('app.pos.customers.store'), [
            'customer_name' => 'Khách A',
            'customer_phone' => '0912345678',
        ])->assertStatus(403);

        // Cashier with create_pos_sales can quick-create and search customers on POS
        $this->actingAsCashier();

        $hcmWard = Ward::query()->where('province_code', '79')->firstOrFail();
        $hanoiWard = Ward::query()->where('province_code', '01')->firstOrFail();

        // Invalid phone -> 422
        $this->postJson(route('app.pos.customers.store'), [
            'customer_name' => 'Khách Sai SĐT',
            'customer_phone' => '0111222333',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['customer_phone']);

        // Mismatched ward & province -> 422
        $this->postJson(route('app.pos.customers.store'), [
            'customer_name' => 'Khách Sai Xã',
            'customer_phone' => '0918888999',
            'province_code' => '79',
            'ward_code' => $hanoiWard->code,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['ward_code']);

        // Valid quick-create with +84 formatted phone and 2-level address (no email/city/country required)
        $created = $this->postJson(route('app.pos.customers.store'), [
            'customer_name' => 'Đặng Thị Đào',
            'customer_phone' => '+84 912.345.678',
            'province_code' => '79',
            'ward_code' => $hcmWard->code,
            'address' => '45 Lê Lợi',
        ]);

        $created->assertStatus(201)
            ->assertJsonPath('data.customer_name', 'Đặng Thị Đào')
            ->assertJsonPath('data.customer_phone', '0912345678')
            ->assertJsonPath('data.phone_normalized', '0912345678')
            ->assertJsonPath('data.province_code', '79')
            ->assertJsonPath('data.ward_code', $hcmWard->code);

        // Duplicate phone in different format -> 422 in Vietnamese
        $duplicate = $this->postJson(route('app.pos.customers.store'), [
            'customer_name' => 'Người Khác Trùng Số',
            'customer_phone' => '0912 345 678',
        ]);

        $duplicate->assertStatus(422)
            ->assertJsonValidationErrors(['customer_phone']);
        $this->assertStringContainsString('Đặng Thị Đào', $duplicate->json('errors.customer_phone.0'));

        // Search by phone digits, +84 prefix, accented name, and unaccented name
        $byPhone = $this->getJson(route('app.pos.customers.index', ['q' => '0912 345']))->assertOk();
        $this->assertSame('Đặng Thị Đào', $byPhone->json('data.0.customer_name'));

        $byUnaccented = $this->getJson(route('app.pos.customers.index', ['q' => 'dang thi dao']))->assertOk();
        $this->assertSame('0912345678', $byUnaccented->json('data.0.phone_normalized'));
    }

    public function test_pos_checkout_persists_selected_customer_id_and_customer_name(): void
    {
        $this->actingAsCashier();

        $customerRes = $this->postJson(route('app.pos.customers.store'), [
            'customer_name' => 'Trần Minh Quân',
            'customer_phone' => '84987654321',
        ])->assertStatus(201);

        $customerId = $customerRes->json('data.id');

        $product = Product::factory()->create([
            'product_name' => 'Cà phê đen đá',
            'product_price' => 22000,
            'product_quantity' => 30,
        ]);

        $checkoutRes = $this->postJson(route('app.pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'customer_id' => $customerId,
            'note' => 'Khách quen tích điểm',
            'payment_method' => 'cash',
            'paid_amount' => 50000,
            'client_uuid' => (string) Str::uuid(),
        ]);

        $checkoutRes->assertStatus(201)
            ->assertJson([
                'total' => 44000,
                'change' => 6000,
            ]);

        $sale = Sale::findOrFail($checkoutRes->json('sale_id'));
        $this->assertSame($customerId, (int) $sale->customer_id);
        $this->assertSame('Trần Minh Quân', $sale->customer_name);
        $this->assertSame('Khách quen tích điểm', $sale->note);
    }

    public function test_people_module_forms_and_menus_work_without_mandatory_email_or_country(): void
    {
        $this->actingAsAdmin();
        $this->seed(VietnamAdministrativeSeeder::class);

        $ward = Ward::query()->where('province_code', '48')->firstOrFail();

        // Sidebar menu renders Khách hàng & Nhà cung cấp
        $this->get(route('customers.index'))
            ->assertOk()
            ->assertSee('Khách hàng')
            ->assertSee('Nhà cung cấp');

        $this->get(route('suppliers.index'))->assertOk();

        // Store customer without email, city, country
        $this->post(route('customers.store'), [
            'customer_name' => 'Lê Hoàng Nam',
            'customer_phone' => '0905.111.222',
            'province_code' => '48',
            'ward_code' => $ward->code,
        ])->assertRedirect(route('customers.index'));

        $customer = Customer::query()->where('phone_normalized', '0905111222')->firstOrFail();
        $this->assertNull($customer->customer_email);
        $this->assertSame('Thành phố Đà Nẵng', $customer->city);

        // Update customer (verifies edit_customers permission fix)
        $this->patch(route('customers.update', $customer), [
            'customer_name' => 'Lê Hoàng Nam (VIP)',
            'customer_phone' => '+84 905 111 222',
            'province_code' => '48',
            'ward_code' => $ward->code,
            'note' => 'Khách sỉ Đà Nẵng',
        ])->assertRedirect(route('customers.index'));

        $this->assertSame('Lê Hoàng Nam (VIP)', $customer->fresh()->customer_name);

        // Store supplier without email, city, country
        $this->post(route('suppliers.store'), [
            'supplier_name' => 'Công ty Cà phê Trung Nguyên',
            'supplier_phone' => '028 3925 1852',
            'province_code' => '79',
        ])->assertRedirect(route('suppliers.index'));

        $supplier = Supplier::query()->where('supplier_phone', '02839251852')->firstOrFail();
        $this->assertNull($supplier->supplier_email);
        $this->assertSame('Thành phố Hồ Chí Minh', $supplier->city);
    }
}

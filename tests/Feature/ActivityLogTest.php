<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\User\Entities\Role;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_updating_product_price_logs_both_old_and_new_prices_and_only_dirty_attributes(): void
    {
        $admin = $this->createAdminUser(['name' => 'Quản lý Hải']);
        $this->actingAs($admin);

        $product = Product::factory()->create([
            'product_name' => 'Cà phê muối',
            'product_cost' => 12000,
            'product_price' => 25000,
        ]);

        $product->update([
            'product_price' => 32000,
        ]);

        $updateLog = Activity::query()
            ->where('subject_type', Product::class)
            ->where('subject_id', $product->id)
            ->where('event', 'updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($updateLog);
        $this->assertSame($admin->id, (int) $updateLog->causer_id);
        $this->assertSame(25000, (int) data_get($updateLog->properties, 'old.product_price'));
        $this->assertSame(32000, (int) data_get($updateLog->properties, 'attributes.product_price'));
        $this->assertArrayNotHasKey('product_name', $updateLog->properties['attributes']);

        $page = $this->get(route('activity-logs.index', ['subject_type' => 'product', 'user_id' => $admin->id]));
        $page->assertOk()
            ->assertSee('Nhật ký hoạt động')
            ->assertSee('Quản lý Hải')
            ->assertSee('Cập nhật')
            ->assertSee('Giá bán')
            ->assertSee(format_currency(25000))
            ->assertSee(format_currency(32000));
    }

    public function test_activity_log_tracks_all_six_models_and_never_logs_user_password_or_remember_token(): void
    {
        $this->actingAsAdmin();

        $staff = User::create([
            'name' => 'Nhân viên An',
            'email' => 'an@nhadom.local',
            'password' => Hash::make('SecretPass123!'),
            'is_active' => 1,
        ]);
        $staff->remember_token = 'secret-remember-token';
        $staff->password = Hash::make('NewSecretPass456!');
        $staff->name = 'Nhân viên An Nguyễn';
        $staff->save();

        $userLogs = Activity::query()
            ->where('subject_type', User::class)
            ->where('subject_id', $staff->id)
            ->get();

        $this->assertGreaterThanOrEqual(2, $userLogs->count());
        foreach ($userLogs as $log) {
            $rawJson = json_encode($log->properties);
            $this->assertStringNotContainsString('password', $rawJson);
            $this->assertStringNotContainsString('remember_token', $rawJson);
            $this->assertStringNotContainsString('secret-remember-token', $rawJson);
        }

        $customer = Customer::factory()->create(['customer_name' => 'Chị Lan']);
        $customer->update(['customer_name' => 'Chị Lan Anh']);

        $role = Role::create(['name' => 'Thủ kho']);
        $role->update(['name' => 'Quản kho']);

        $product = Product::factory()->create(['product_price' => 20000]);
        $this->postJson(route('app.pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payment_method' => 'cash',
            'paid_amount' => 20000,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(201);

        $this->assertTrue(Activity::where('log_name', 'customer')->where('event', 'updated')->exists());
        $this->assertTrue(Activity::where('log_name', 'role')->where('event', 'updated')->exists());
        $this->assertTrue(Activity::where('log_name', 'sale')->where('event', 'created')->exists());
        $this->assertTrue(Activity::where('log_name', 'sale_payment')->where('event', 'created')->exists());
    }

    public function test_activity_log_page_returns_403_without_access_activity_log_permission(): void
    {
        $this->actingAsCashier();

        $this->get(route('activity-logs.index'))->assertStatus(403);
    }
}

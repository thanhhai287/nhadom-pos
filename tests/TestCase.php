<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;
use Modules\Currency\Database\Seeders\CurrencyDatabaseSeeder;
use Modules\Currency\Entities\Currency;
use Modules\People\Database\Seeders\WalkInCustomerSeeder;
use Modules\Setting\Database\Seeders\SettingDatabaseSeeder;
use Modules\Setting\Entities\Setting;
use Modules\User\Database\Seeders\PermissionsTableSeeder;
use Modules\User\Entities\Role;
use Spatie\Permission\PermissionRegistrar;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /**
     * Seed baseline permissions, currency, settings, and walk-in customer (id = 1).
     */
    protected function seedBaselineData(): void
    {
        Cache::forget('settings');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seed(PermissionsTableSeeder::class);

        $currency = Currency::firstOrCreate(
            ['id' => 1],
            [
                'currency_name' => 'Việt Nam Đồng',
                'code' => 'VND',
                'symbol' => '₫',
                'thousand_separator' => '.',
                'decimal_separator' => ',',
                'exchange_rate' => null,
            ]
        );

        Setting::firstOrCreate(
            ['id' => 1],
            [
                'company_name' => 'Nhà Đòm POS',
                'company_email' => 'company@nhadom.local',
                'company_phone' => '0900000000',
                'notification_email' => 'notification@nhadom.local',
                'default_currency_id' => $currency->id,
                'default_currency_position' => 'suffix',
                'footer_text' => 'Nhà Đòm POS',
                'company_address' => 'TP. Hồ Chí Minh',
            ]
        );

        $this->seed(WalkInCustomerSeeder::class);
        $this->seed(\Modules\Cashbook\Database\Seeders\CashbookDatabaseSeeder::class);
    }

    /**
     * Create a Super Admin user with full permissions.
     */
    protected function createAdminUser(array $attributes = []): User
    {
        $this->seedBaselineData();

        $role = Role::firstOrCreate(['name' => 'Super Admin']);
        $user = User::factory()->create(array_merge(['is_active' => 1], $attributes));
        $user->assignRole($role);

        return $user;
    }

    /**
     * Create a Cashier user with only sales/POS permissions.
     */
    protected function createCashierUser(array $attributes = []): User
    {
        $this->seedBaselineData();

        $role = Role::firstOrCreate(['name' => 'Cashier']);
        $role->syncPermissions([
            'edit_own_profile',
            'create_pos_sales',
            'access_sales',
            'create_sales',
            'show_sales',
        ]);

        $user = User::factory()->create(array_merge(['is_active' => 1], $attributes));
        $user->assignRole($role);

        return $user;
    }

    /**
     * Authenticate as a Super Admin user.
     */
    protected function actingAsAdmin(array $attributes = []): static
    {
        return $this->actingAs($this->createAdminUser($attributes));
    }

    /**
     * Authenticate as a Cashier user.
     */
    protected function actingAsCashier(array $attributes = []): static
    {
        return $this->actingAs($this->createCashierUser($attributes));
    }
}

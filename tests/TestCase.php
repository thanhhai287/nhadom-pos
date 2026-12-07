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
use Spatie\Permission\Models\Role;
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

        if (Currency::query()->count() === 0) {
            $this->seed(CurrencyDatabaseSeeder::class);
        }

        if (Setting::query()->count() === 0) {
            $this->seed(SettingDatabaseSeeder::class);
        }

        $this->seed(WalkInCustomerSeeder::class);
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

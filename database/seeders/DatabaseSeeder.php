<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Cashbook\Database\Seeders\CashbookDatabaseSeeder;
use Modules\Currency\Database\Seeders\CurrencyDatabaseSeeder;
use Modules\People\Database\Seeders\VietnamAdministrativeSeeder;
use Modules\People\Database\Seeders\WalkInCustomerSeeder;
use Modules\Product\Database\Seeders\ProductDatabaseSeeder;
use Modules\Setting\Database\Seeders\SettingDatabaseSeeder;
use Modules\User\Database\Seeders\PermissionsTableSeeder;
use Modules\User\Database\Seeders\SampleRolesSeeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * @return void
     */
    public function run()
    {
        $this->call(PermissionsTableSeeder::class);
        $this->call(SampleRolesSeeder::class);
        $this->call(SuperUserSeeder::class);
        $this->call(CurrencyDatabaseSeeder::class);
        $this->call(SettingDatabaseSeeder::class);
        $this->call(VietnamAdministrativeSeeder::class);
        $this->call(WalkInCustomerSeeder::class);
        $this->call(CashbookDatabaseSeeder::class);
        $this->call(ProductDatabaseSeeder::class);
    }
}

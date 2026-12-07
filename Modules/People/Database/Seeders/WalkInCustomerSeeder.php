<?php

namespace Modules\People\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\People\Entities\Customer;

class WalkInCustomerSeeder extends Seeder
{
    /**
     * Seed the default walk-in customer (id = 1) required by POS.
     */
    public function run(): void
    {
        Customer::firstOrCreate(
            ['id' => 1],
            [
                'customer_name' => 'Khách lẻ',
                'customer_email' => null,
                'customer_phone' => '0000000000',
                'phone_normalized' => null,
                'city' => 'Thành phố Hồ Chí Minh',
                'country' => 'Việt Nam',
                'address' => 'Mua tại quầy',
            ]
        );
    }
}

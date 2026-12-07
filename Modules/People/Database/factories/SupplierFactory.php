<?php

namespace Modules\People\Database\factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\People\Entities\Supplier;

class SupplierFactory extends Factory
{
    protected $model = Supplier::class;

    public function definition(): array
    {
        $phone = '09' . $this->faker->unique()->numerify('########');

        return [
            'supplier_name' => 'Nhà cung cấp ' . $this->faker->company(),
            'supplier_email' => $this->faker->unique()->safeEmail(),
            'supplier_phone' => $phone,
            'city' => 'Thành phố Hồ Chí Minh',
            'country' => 'Việt Nam',
            'address' => $this->faker->streetAddress(),
        ];
    }
}

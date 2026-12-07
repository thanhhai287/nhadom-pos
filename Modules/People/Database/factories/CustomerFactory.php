<?php

namespace Modules\People\Database\factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\People\Entities\Customer;

class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition(): array
    {
        $phone = '09' . $this->faker->unique()->numerify('########');

        return [
            'customer_name' => $this->faker->name(),
            'customer_email' => $this->faker->unique()->safeEmail(),
            'customer_phone' => $phone,
            'phone_normalized' => static fn (array $attributes) => $attributes['customer_phone'] ?? $phone,
            'city' => 'Thành phố Hồ Chí Minh',
            'country' => 'Việt Nam',
            'address' => $this->faker->streetAddress(),
        ];
    }
}

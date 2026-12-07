<?php

namespace Modules\Product\Database\factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;

class ProductFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = Product::class;

    /**
     * Define the model's default state.
     * Monetary fields use whole VND integers (e.g. 25000); Product mutators handle × 100.
     */
    public function definition(): array
    {
        $cost = $this->faker->numberBetween(10, 40) * 1000;
        $price = $cost + ($this->faker->numberBetween(5, 30) * 1000);

        return [
            'category_id' => Category::factory(),
            'product_name' => 'Sản phẩm ' . $this->faker->words(2, true),
            'product_code' => 'SP-' . $this->faker->unique()->numerify('######'),
            'product_barcode' => null,
            'product_barcode_symbology' => 'C128',
            'product_quantity' => 50,
            'product_cost' => $cost,
            'product_price' => $price,
            'product_is_discount' => 0,
            'is_online' => false,
            'product_discount_percentage' => 0,
            'product_discount_amount' => 0,
            'product_unit' => 'Ly',
            'product_stock_alert' => 5,
            'product_order_tax' => 0,
            'product_tax_type' => 1,
            'product_note' => null,
        ];
    }

    public function online(bool $isOnline = true): static
    {
        return $this->state(fn () => [
            'is_online' => $isOnline,
        ]);
    }
}

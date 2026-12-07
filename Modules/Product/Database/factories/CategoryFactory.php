<?php

namespace Modules\Product\Database\factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Product\Entities\Category;

class CategoryFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = Category::class;

    /**
     * Define the model's default state.
     */
    public function definition(): array
    {
        return [
            'category_code' => 'DM-' . $this->faker->unique()->numerify('#####'),
            'category_name' => 'Danh mục ' . $this->faker->words(2, true),
        ];
    }
}

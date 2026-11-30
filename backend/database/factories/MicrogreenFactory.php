<?php

namespace Database\Factories;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\Microgreen;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Microgreen>
 */
class MicrogreenFactory extends Factory
{
    public function definition(): array
    {
        $slug = fake()->unique()->regexify('[a-z]{12}');

        return [
            'name' => Str::title($slug),
            'slug' => $slug,
            'description' => fake()->sentence(),
            'is_available' => true,
            'sort_order' => fake()->numberBetween(0, 100),
        ];
    }

    public function available(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_available' => true,
        ]);
    }

    public function unavailable(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_available' => false,
        ]);
    }
}

<?php

namespace Database\Factories;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SubscriptionPlan>
 */
class SubscriptionPlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => Str::upper(fake()->unique()->bothify('plan-????-####')),
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'price_minor' => fake()->numberBetween(100, 1000000),
            'currency' => 'INR',
            'grams_per_delivery' => fake()->randomFloat(2, 1, 500),
            'deliveries_per_cycle' => 4,
            'varieties_per_delivery' => 1,
            'billing_interval_months' => 1,
            'is_active' => true,
            'sort_order' => fake()->numberBetween(0, 100),
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => true,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}

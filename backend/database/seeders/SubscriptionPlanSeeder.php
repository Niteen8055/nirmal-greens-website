<?php

namespace Database\Seeders;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\SubscriptionPlan;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'code' => 'BASICS',
                'name' => 'Nirmal Basics',
                'description' => null,
                'price_minor' => 149900,
                'currency' => 'INR',
                'grams_per_delivery' => 50,
                'deliveries_per_cycle' => 4,
                'varieties_per_delivery' => 4,
                'billing_interval_months' => 1,
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'code' => 'HEALTH',
                'name' => 'Nirmal Health',
                'description' => null,
                'price_minor' => 249900,
                'currency' => 'INR',
                'grams_per_delivery' => 100,
                'deliveries_per_cycle' => 4,
                'varieties_per_delivery' => 4,
                'billing_interval_months' => 1,
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'code' => 'PERSONALIZED',
                'name' => 'Nirmal Personalized',
                'description' => null,
                'price_minor' => 349900,
                'currency' => 'INR',
                'grams_per_delivery' => 200,
                'deliveries_per_cycle' => 4,
                'varieties_per_delivery' => 4,
                'billing_interval_months' => 1,
                'is_active' => true,
                'sort_order' => 3,
            ],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::updateOrCreate(
                ['code' => $plan['code']],
                $plan,
            );
        }
    }
}

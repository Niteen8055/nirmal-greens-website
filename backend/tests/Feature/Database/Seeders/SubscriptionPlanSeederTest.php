<?php

namespace Tests\Feature\Database\Seeders;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\SubscriptionPlan;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class SubscriptionPlanSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_seeds_three_plans_with_expected_values(): void
    {
        $this->seed(SubscriptionPlanSeeder::class);

        $plans = SubscriptionPlan::orderBy('sort_order')->get();

        $this->assertCount(3, $plans);
        $this->assertSame(['BASICS', 'HEALTH', 'PERSONALIZED'], $plans->pluck('code')->all());
        $this->assertSame(
            ['Nirmal Basics', 'Nirmal Health', 'Nirmal Personalized'],
            $plans->pluck('name')->all(),
        );
        $this->assertSame([149900, 249900, 349900], $plans->pluck('price_minor')->all());
        $this->assertSame(['50.00', '100.00', '200.00'], $plans->pluck('grams_per_delivery')->all());
        $this->assertSame(['INR', 'INR', 'INR'], $plans->pluck('currency')->all());
        $this->assertSame([4, 4, 4], $plans->pluck('deliveries_per_cycle')->all());
        $this->assertSame([1, 1, 1], $plans->pluck('varieties_per_delivery')->all());
        $this->assertSame([1, 1, 1], $plans->pluck('billing_interval_months')->all());
        $this->assertSame([true, true, true], $plans->pluck('is_active')->all());
        $this->assertSame([1, 2, 3], $plans->pluck('sort_order')->all());
        $this->assertSame([null, null, null], $plans->pluck('description')->all());
    }

    public function test_seeder_does_not_duplicate_plans_when_run_again(): void
    {
        $this->seed(SubscriptionPlanSeeder::class);
        $this->seed(SubscriptionPlanSeeder::class);

        $this->assertDatabaseCount('subscription_plans', 3);
        $this->assertSame(1, SubscriptionPlan::where('code', 'BASICS')->count());
    }
}

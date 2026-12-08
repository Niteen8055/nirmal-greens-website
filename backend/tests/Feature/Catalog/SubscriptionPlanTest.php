<?php

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\SubscriptionPlan;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class SubscriptionPlanTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_rejects_duplicate_plan_codes(): void
    {
        $this->createPlan(['code' => 'BASICS']);

        $this->expectException(QueryException::class);

        $this->createPlan(['code' => 'BASICS']);
    }

    public function test_active_scope_excludes_inactive_plans(): void
    {
        $this->createPlan(['code' => 'ACTIVE', 'is_active' => true]);
        $this->createPlan(['code' => 'INACTIVE', 'is_active' => false]);

        $codes = SubscriptionPlan::active()->pluck('code')->all();

        $this->assertSame(['ACTIVE'], $codes);
    }

    public function test_factory_creates_plan_with_valid_positive_values(): void
    {
        $plan = SubscriptionPlan::factory()->create();

        $this->assertModelExists($plan);
        $this->assertNotEmpty($plan->code);
        $this->assertGreaterThan(0, $plan->price_minor);
        $this->assertGreaterThan(0, (float) $plan->grams_per_delivery);
    }

    public function test_model_maps_to_subscription_plans_table(): void
    {
        $this->assertSame('subscription_plans', (new SubscriptionPlan)->getTable());
    }

    public function test_model_casts_attributes(): void
    {
        $plan = SubscriptionPlan::factory()->create([
            'price_minor' => 149900,
            'grams_per_delivery' => 50,
            'deliveries_per_cycle' => 4,
            'varieties_per_delivery' => 1,
            'billing_interval_months' => 1,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $this->assertSame(149900, $plan->price_minor);
        $this->assertSame('50.00', $plan->grams_per_delivery);
        $this->assertSame(4, $plan->deliveries_per_cycle);
        $this->assertSame(1, $plan->varieties_per_delivery);
        $this->assertSame(1, $plan->billing_interval_months);
        $this->assertTrue($plan->is_active);
        $this->assertSame(2, $plan->sort_order);
    }

    public function test_database_defaults_are_applied(): void
    {
        $plan = SubscriptionPlan::create([
            'code' => 'DEFAULTS',
            'name' => 'Default Plan',
            'price_minor' => 149900,
            'grams_per_delivery' => 50,
        ])->refresh();

        $this->assertNull($plan->description);
        $this->assertSame('INR', $plan->currency);
        $this->assertSame(4, $plan->deliveries_per_cycle);
        $this->assertSame(1, $plan->varieties_per_delivery);
        $this->assertSame(1, $plan->billing_interval_months);
        $this->assertTrue($plan->is_active);
        $this->assertSame(0, $plan->sort_order);
    }

    public function test_factory_supports_active_and_inactive_states(): void
    {
        $active = SubscriptionPlan::factory()->active()->create();
        $inactive = SubscriptionPlan::factory()->inactive()->create();

        $this->assertTrue($active->is_active);
        $this->assertFalse($inactive->is_active);
    }

    public function test_rejects_non_positive_price(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SubscriptionPlan::factory()->create(['price_minor' => 0]);
    }

    public function test_rejects_non_positive_weight(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SubscriptionPlan::factory()->create(['grams_per_delivery' => 0]);
    }

    private function createPlan(array $overrides = []): SubscriptionPlan
    {
        return SubscriptionPlan::create(array_replace([
            'code' => 'BASICS',
            'name' => 'Nirmal Basics',
            'price_minor' => 149900,
            'currency' => 'INR',
            'grams_per_delivery' => 50,
            'deliveries_per_cycle' => 4,
            'varieties_per_delivery' => 1,
            'billing_interval_months' => 1,
            'is_active' => true,
            'sort_order' => 1,
        ], $overrides));
    }
}

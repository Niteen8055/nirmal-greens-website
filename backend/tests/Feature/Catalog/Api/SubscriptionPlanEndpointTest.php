<?php

namespace Tests\Feature\Catalog\Api;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\SubscriptionPlan;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class SubscriptionPlanEndpointTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_endpoint_is_publicly_accessible(): void
    {
        $this->getJson('/api/v1/catalog/subscription-plans')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_returns_active_plans_only(): void
    {
        $active = SubscriptionPlan::factory()->active()->create(['code' => 'ACTIVE']);
        SubscriptionPlan::factory()->inactive()->create(['code' => 'INACTIVE']);

        $this->getJson('/api/v1/catalog/subscription-plans')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'ACTIVE')
            ->assertJsonPath('data.0.id', $active->id);
    }

    public function test_records_are_ordered_by_sort_order(): void
    {
        $second = SubscriptionPlan::factory()->create(['code' => 'SECOND', 'sort_order' => 2]);
        $first = SubscriptionPlan::factory()->create(['code' => 'FIRST', 'sort_order' => 1]);
        $third = SubscriptionPlan::factory()->create(['code' => 'THIRD', 'sort_order' => 3]);

        $this->getJson('/api/v1/catalog/subscription-plans')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'FIRST')
            ->assertJsonPath('data.1.code', 'SECOND')
            ->assertJsonPath('data.2.code', 'THIRD');
    }

    public function test_equal_sort_order_is_ordered_by_id(): void
    {
        $first = SubscriptionPlan::factory()->create(['code' => 'FIRST', 'sort_order' => 5]);
        $second = SubscriptionPlan::factory()->create(['code' => 'SECOND', 'sort_order' => 5]);

        $this->getJson('/api/v1/catalog/subscription-plans')
            ->assertOk()
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.1.id', $second->id);
    }

    public function test_response_matches_contract_with_correct_casts(): void
    {
        $plan = SubscriptionPlan::factory()->create([
            'code' => 'BASICS',
            'name' => 'Nirmal Basics',
            'description' => null,
            'price_minor' => 149900,
            'currency' => 'INR',
            'grams_per_delivery' => 50,
            'deliveries_per_cycle' => 4,
            'varieties_per_delivery' => 1,
            'billing_interval_months' => 1,
        ]);

        $response = $this->getJson('/api/v1/catalog/subscription-plans')->assertOk();

        $response->assertExactJson([
            'data' => [
                [
                    'id' => $plan->id,
                    'code' => 'BASICS',
                    'name' => 'Nirmal Basics',
                    'description' => null,
                    'price_minor' => 149900,
                    'currency' => 'INR',
                    'grams_per_delivery' => '50.00',
                    'deliveries_per_cycle' => 4,
                    'varieties_per_delivery' => 1,
                    'billing_interval_months' => 1,
                ],
            ],
        ]);

        $this->assertIsInt($response->json('data.0.price_minor'));
        $this->assertIsString($response->json('data.0.grams_per_delivery'));
    }
}

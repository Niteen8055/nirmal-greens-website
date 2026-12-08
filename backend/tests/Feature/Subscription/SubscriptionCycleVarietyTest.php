<?php

namespace Tests\Feature\Subscription;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\Microgreen;
use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\SubscriptionPlan;
use App\Domain\Scheduling\Infrastructure\Persistence\Eloquent\DeliveryWindow;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\Subscription;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\SubscriptionCycle;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\SubscriptionCycleVariety;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class SubscriptionCycleVarietyTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_variety_belongs_to_cycle_and_microgreen(): void
    {
        [$cycle, $microgreen] = $this->context();
        $variety = $this->variety($cycle, $microgreen);

        $this->assertTrue($variety->cycle->is($cycle));
        $this->assertTrue($variety->microgreen->is($microgreen));
        $this->assertSame(1, $variety->sort_order);
        $this->assertSame($cycle->grams_per_delivery, $variety->grams_per_delivery);
    }

    public function test_duplicate_microgreen_in_a_cycle_is_rejected(): void
    {
        [$cycle, $microgreen] = $this->context();
        $this->variety($cycle, $microgreen);

        $this->expectException(QueryException::class);

        $this->variety($cycle, $microgreen, ['sort_order' => 2]);
    }

    public function test_duplicate_sort_position_in_a_cycle_is_rejected(): void
    {
        [$cycle, $microgreen] = $this->context();
        $this->variety($cycle, $microgreen);

        $this->expectException(QueryException::class);

        $this->variety($cycle, Microgreen::factory()->create());
    }

    public function test_invalid_cycle_or_microgreen_is_rejected(): void
    {
        [$cycle, $microgreen] = $this->context();

        foreach ([
            ['subscription_cycle_id' => 999999],
            ['microgreen_id' => 999999],
        ] as $override) {
            try {
                SubscriptionCycleVariety::create([
                    'subscription_cycle_id' => $cycle->id,
                    'microgreen_id' => $microgreen->id,
                    'sort_order' => 1,
                    'grams_per_delivery' => $cycle->grams_per_delivery,
                    ...$override,
                ]);
                $this->fail('Expected foreign-key rejection for '.array_key_first($override));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @return array{SubscriptionCycle, Microgreen}
     */
    private function context(): array
    {
        $user = User::factory()->create();
        $plan = SubscriptionPlan::factory()->create();
        $window = DeliveryWindow::create([
            'code' => 'MORNING',
            'name' => 'Morning',
            'start_time' => '06:00:00',
            'end_time' => '10:00:00',
            'is_active' => true,
        ]);
        $subscription = Subscription::create(['user_id' => $user->id]);
        $cycle = SubscriptionCycle::create([
            'subscription_id' => $subscription->id,
            'subscription_plan_id' => $plan->id,
            'delivery_window_id' => $window->id,
            'cycle_number' => 1,
            'plan_name_snapshot' => $plan->name,
            'amount_minor' => $plan->price_minor,
            'currency' => 'INR',
            'grams_per_delivery' => $plan->grams_per_delivery,
            'deliveries_per_cycle' => 4,
            'varieties_per_delivery' => 1,
            'booking_at' => now(),
        ]);

        return [$cycle, Microgreen::factory()->create()];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function variety(SubscriptionCycle $cycle, Microgreen $microgreen, array $overrides = []): SubscriptionCycleVariety
    {
        return SubscriptionCycleVariety::create([
            'subscription_cycle_id' => $cycle->id,
            'microgreen_id' => $microgreen->id,
            'sort_order' => 1,
            'grams_per_delivery' => $cycle->grams_per_delivery,
            ...$overrides,
        ]);
    }
}

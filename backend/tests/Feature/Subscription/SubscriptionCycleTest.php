<?php

namespace Tests\Feature\Subscription;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\SubscriptionPlan;
use App\Domain\Scheduling\Infrastructure\Persistence\Eloquent\DeliveryWindow;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\Subscription;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\SubscriptionCycle;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SubscriptionCycleTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_cycle_relationships_and_snapshots(): void
    {
        [$subscription, $plan, $window] = $this->context();
        $cycle = $this->cycle($subscription, $plan, $window)->refresh();

        $this->assertTrue($cycle->subscription->is($subscription));
        $this->assertTrue($cycle->plan->is($plan));
        $this->assertTrue($cycle->deliveryWindow->is($window));
        $this->assertSame($plan->name, $cycle->plan_name_snapshot);
        $this->assertSame($plan->price_minor, $cycle->amount_minor);
        $this->assertSame('INR', $cycle->currency);
        $this->assertSame('50.00', $cycle->grams_per_delivery);
        $this->assertSame(4, $cycle->deliveries_per_cycle);
        $this->assertSame(4, $cycle->varieties_per_delivery);
        $this->assertSame('awaiting_payment', $cycle->status);
    }

    public function test_duration_defaults_to_30_and_payment_fields_are_null_before_payment(): void
    {
        [$subscription, $plan, $window] = $this->context();
        $cycle = $this->cycle($subscription, $plan, $window)->refresh();

        $this->assertSame(30, $cycle->cycle_duration_days);
        $this->assertNull($cycle->paid_at);
        $this->assertNull($cycle->period_start_on);
        $this->assertNull($cycle->period_end_on);
    }

    public function test_cycle_number_is_unique_per_subscription(): void
    {
        [$subscription, $plan, $window] = $this->context();
        $this->cycle($subscription, $plan, $window);

        $this->expectException(QueryException::class);

        $this->cycle($subscription, $plan, $window);
    }

    public function test_checkout_key_is_globally_unique(): void
    {
        [$subscription, $plan, $window] = $this->context();
        $this->cycle($subscription, $plan, $window, ['checkout_idempotency_key' => 'key-1', 'checkout_request_hash' => str_repeat('a', 64)]);

        $this->expectException(QueryException::class);

        $this->cycle($subscription, $plan, $window, [
            'cycle_number' => 2,
            'checkout_idempotency_key' => 'key-1',
            'checkout_request_hash' => str_repeat('b', 64),
        ]);
    }

    public function test_multiple_null_checkout_keys_are_allowed(): void
    {
        [$subscription, $plan, $window] = $this->context();
        $this->cycle($subscription, $plan, $window);
        $this->cycle($subscription, $plan, $window, ['cycle_number' => 2]);

        $this->assertSame(2, SubscriptionCycle::whereNull('checkout_idempotency_key')->count());
    }

    public function test_checkout_key_without_hash_is_rejected(): void
    {
        [$subscription, $plan, $window] = $this->context();

        $this->expectException(QueryException::class);

        $this->cycle($subscription, $plan, $window, ['checkout_idempotency_key' => 'key-only']);
    }

    public function test_checkout_hash_without_key_is_rejected(): void
    {
        [$subscription, $plan, $window] = $this->context();

        $this->expectException(QueryException::class);

        $this->cycle($subscription, $plan, $window, ['checkout_request_hash' => str_repeat('a', 64)]);
    }

    public function test_database_check_rejects_unpaired_checkout_columns_on_direct_insert(): void
    {
        [$subscription, $plan, $window] = $this->context();

        $this->expectException(QueryException::class);

        DB::table('subscription_cycles')->insert([
            'subscription_id' => $subscription->id,
            'subscription_plan_id' => $plan->id,
            'delivery_window_id' => $window->id,
            'checkout_idempotency_key' => 'direct-key',
            'checkout_request_hash' => null,
            'cycle_number' => 1,
            'plan_name_snapshot' => $plan->name,
            'amount_minor' => $plan->price_minor,
            'currency' => 'INR',
            'grams_per_delivery' => $plan->grams_per_delivery,
            'deliveries_per_cycle' => 4,
            'varieties_per_delivery' => 4,
            'booking_at' => now(),
            'status' => 'awaiting_payment',
        ]);
    }

    public function test_overlapping_nominal_periods_are_allowed(): void
    {
        [$subscription, $plan, $window] = $this->context();

        $first = $this->cycle($subscription, $plan, $window, [
            'status' => 'paid',
            'paid_at' => now(),
            'period_start_on' => '2026-01-01',
            'period_end_on' => '2026-01-30',
        ]);
        $second = $this->cycle($subscription, $plan, $window, [
            'cycle_number' => 2,
            'status' => 'paid',
            'paid_at' => now(),
            'period_start_on' => '2026-01-20',
            'period_end_on' => '2026-02-18',
        ]);

        $this->assertSame('2026-01-01', $first->period_start_on->toDateString());
        $this->assertSame('2026-02-18', $second->period_end_on->toDateString());
        $this->assertSame(2, SubscriptionCycle::count());
    }

    public function test_invalid_subscription_plan_and_window_are_rejected(): void
    {
        [$subscription, $plan, $window] = $this->context();

        foreach ([
            ['subscription_id' => 999999],
            ['subscription_plan_id' => 999999],
            ['delivery_window_id' => 999999],
        ] as $override) {
            try {
                $this->cycle($subscription, $plan, $window, $override);
                $this->fail('Expected foreign-key rejection for '.array_key_first($override));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @return array{Subscription, SubscriptionPlan, DeliveryWindow}
     */
    private function context(): array
    {
        $user = User::factory()->create();
        $subscription = Subscription::create(['user_id' => $user->id]);
        $plan = SubscriptionPlan::factory()->create(['price_minor' => 149900, 'grams_per_delivery' => 50]);
        $window = DeliveryWindow::create([
            'code' => 'MORNING',
            'name' => 'Morning',
            'start_time' => '06:00:00',
            'end_time' => '10:00:00',
            'is_active' => true,
        ]);

        return [$subscription, $plan, $window];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function cycle(Subscription $subscription, SubscriptionPlan $plan, DeliveryWindow $window, array $overrides = []): SubscriptionCycle
    {
        return SubscriptionCycle::create([
            'subscription_id' => $subscription->id,
            'subscription_plan_id' => $plan->id,
            'delivery_window_id' => $window->id,
            'cycle_number' => 1,
            'plan_name_snapshot' => $plan->name,
            'amount_minor' => $plan->price_minor,
            'currency' => 'INR',
            'grams_per_delivery' => $plan->grams_per_delivery,
            'deliveries_per_cycle' => 4,
            'varieties_per_delivery' => 4,
            'booking_at' => now(),
            ...$overrides,
        ]);
    }
}

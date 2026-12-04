<?php

namespace Tests\Feature\Subscription;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\SubscriptionPlan;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\Subscription;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_subscription_belongs_to_user_and_optional_plan(): void
    {
        $user = User::factory()->create();

        $subscription = Subscription::create(['user_id' => $user->id])->refresh();

        $this->assertTrue($subscription->user->is($user));
        $this->assertNull($subscription->subscription_plan_id);
        $this->assertNull($subscription->plan);
        $this->assertSame('pending', $subscription->status);
        $this->assertSame('manual', $subscription->billing_mode);
        $this->assertNull($subscription->started_at);
        $this->assertNull($subscription->next_cycle_due_on);
    }

    public function test_multiple_subscriptions_per_user_are_allowed(): void
    {
        $user = User::factory()->create();
        $plan = SubscriptionPlan::factory()->create();

        Subscription::create(['user_id' => $user->id]);
        Subscription::create(['user_id' => $user->id, 'subscription_plan_id' => $plan->id]);

        $this->assertSame(2, Subscription::whereBelongsTo($user)->count());
    }

    public function test_invalid_user_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        Subscription::create(['user_id' => 999999]);
    }

    public function test_invalid_plan_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->expectException(QueryException::class);

        Subscription::create(['user_id' => $user->id, 'subscription_plan_id' => 999999]);
    }
}

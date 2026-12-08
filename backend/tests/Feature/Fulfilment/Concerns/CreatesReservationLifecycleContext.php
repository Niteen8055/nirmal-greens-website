<?php

namespace Tests\Feature\Fulfilment\Concerns;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\Microgreen;
use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\SubscriptionPlan;
use App\Domain\Scheduling\Infrastructure\Persistence\Eloquent\DeliverySlot;
use App\Domain\Scheduling\Infrastructure\Persistence\Eloquent\DeliveryWindow;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\Subscription;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\SubscriptionCycle;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\SubscriptionCycleVariety;
use App\Models\User;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

trait CreatesReservationLifecycleContext
{
    private int $lifecycleWindowSequence = 0;

    /**
     * @return array{
     *     customer: User,
     *     cycle: SubscriptionCycle,
     *     slot_ids: list<int>
     * }
     */
    protected function lifecycleContext(): array
    {
        $customer = User::factory()->create();
        $plan = SubscriptionPlan::factory()->create();
        $window = DeliveryWindow::create([
            'code' => 'LIFECYCLE_'.(++$this->lifecycleWindowSequence),
            'name' => 'Morning',
            'start_time' => '06:00:00',
            'end_time' => '10:00:00',
            'is_active' => true,
        ]);
        $slotIds = [];
        $dates = ['2026-12-10', '2026-12-17', '2026-12-24', '2026-12-31'];

        foreach ($dates as $date) {
            $slotIds[] = DeliverySlot::create([
                'delivery_date' => $date,
                'delivery_window_id' => $window->id,
                'capacity' => 10,
            ])->id;
        }

        $subscription = Subscription::create(['user_id' => $customer->id]);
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
            'booking_at' => $this->lifecycleNow(),
        ]);

        foreach ([1, 2, 3, 4] as $sequence) {
            SubscriptionCycleVariety::create([
                'subscription_cycle_id' => $cycle->id,
                'microgreen_id' => Microgreen::factory()->create()->id,
                'sort_order' => $sequence,
                'grams_per_delivery' => $plan->grams_per_delivery,
            ]);
        }

        return [
            'customer' => $customer,
            'cycle' => $cycle,
            'slot_ids' => $slotIds,
        ];
    }

    /**
     * @param  list<int>  $slotIds
     * @return list<int>
     */
    protected function insertReservations(
        int $cycleId,
        array $slotIds,
        string $status = 'held',
        ?DateTimeImmutable $holdExpiresAt = null,
        int $count = 4,
    ): array {
        $holdExpiresAt = ($holdExpiresAt ?? $this->lifecycleHoldExpiry())
            ->setTimezone(new DateTimeZone('UTC'));
        $reservationIds = [];

        foreach (array_slice($slotIds, 0, $count) as $index => $slotId) {
            $reservationIds[] = (int) DB::table('delivery_slot_reservations')->insertGetId([
                'subscription_cycle_id' => $cycleId,
                'sequence_number' => $index + 1,
                'delivery_slot_id' => $slotId,
                'status' => $status,
                'hold_expires_at' => $holdExpiresAt->format('Y-m-d H:i:s'),
            ]);

            if (in_array($status, ['held', 'confirmed'], true)) {
                DB::table('delivery_slots')
                    ->where('id', $slotId)
                    ->increment('reserved_count');
            }
        }

        return $reservationIds;
    }

    protected function lifecycleNow(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-01 10:00:00', new DateTimeZone('UTC'));
    }

    protected function lifecycleHoldExpiry(): DateTimeImmutable
    {
        return $this->lifecycleNow()->modify('+15 minutes');
    }
}

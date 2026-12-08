<?php

namespace Tests\Feature\Fulfilment;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\Microgreen;
use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\SubscriptionPlan;
use App\Domain\Fulfilment\Application\ReserveDeliverySlots;
use App\Domain\Scheduling\Infrastructure\Persistence\Eloquent\DeliverySlot;
use App\Domain\Scheduling\Infrastructure\Persistence\Eloquent\DeliveryWindow;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\Subscription;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\SubscriptionCycle;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\SubscriptionCycleVariety;
use App\Models\User;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Throwable;

class ConcurrentDeliverySlotReservationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_two_customers_compete_for_the_last_slot_without_overbooking(): void
    {
        $context = $this->context();
        $workspace = sys_get_temp_dir().'/nirmal-greens-reservation-'.bin2hex(random_bytes(8));

        mkdir($workspace);

        $startFile = $workspace.'/start';
        $resultFiles = [
            $workspace.'/result-a.json',
            $workspace.'/result-b.json',
        ];

        $children = [];

        try {
            foreach ([
                [$context['cycle_a']->id, $context['customer_a']->id, $resultFiles[0]],
                [$context['cycle_b']->id, $context['customer_b']->id, $resultFiles[1]],
            ] as [$cycleId, $customerId, $resultFile]) {
                $pid = pcntl_fork();

                if ($pid === 0) {
                    try {
                        DB::purge();
                        DB::reconnect();
                        DB::statement('SET SESSION innodb_lock_wait_timeout = 5');

                        while (! is_file($startFile)) {
                            usleep(1_000);
                        }

                        $reservationIds = app(ReserveDeliverySlots::class)->handle(
                            $cycleId,
                            $customerId,
                            $context['slot_ids'],
                            $this->now(),
                        );

                        file_put_contents($resultFile, json_encode([
                            'ok' => true,
                            'cycle_id' => $cycleId,
                            'reservation_ids' => $reservationIds,
                        ]));

                        exit(0);
                    } catch (Throwable $exception) {
                        file_put_contents($resultFile, json_encode([
                            'ok' => false,
                            'cycle_id' => $cycleId,
                            'error' => $exception->getMessage(),
                        ]));

                        exit(1);
                    }
                }

                $children[] = $pid;
            }

            file_put_contents($startFile, 'go');

            foreach ($children as $pid) {
                pcntl_waitpid($pid, $status);
            }

            $results = array_map(
                fn (string $file): array => json_decode((string) file_get_contents($file), true),
                $resultFiles,
            );

            $successes = array_values(array_filter($results, fn (array $result): bool => $result['ok'] === true));
            $failures = array_values(array_filter($results, fn (array $result): bool => $result['ok'] === false));

            $this->assertCount(1, $successes);
            $this->assertCount(1, $failures);
            $this->assertStringContainsString('unavailable', $failures[0]['error']);

            $successfulCycleId = $successes[0]['cycle_id'];
            $failedCycleId = $failures[0]['cycle_id'];

            $this->assertSame([1, 1, 1, 1], DB::table('delivery_slots')->orderBy('id')->pluck('reserved_count')->all());

            $successfulReservations = DB::table('delivery_slot_reservations')
                ->where('subscription_cycle_id', $successfulCycleId)
                ->orderBy('sequence_number')
                ->get();

            $this->assertCount(4, $successfulReservations);
            $this->assertSame(['held', 'held', 'held', 'held'], $successfulReservations->pluck('status')->all());
            $this->assertSame(0, DB::table('delivery_slot_reservations')->where('subscription_cycle_id', $failedCycleId)->count());
            $this->assertSame(4, DB::table('delivery_slot_reservations')->count());
            $this->assertSame(4, DB::table('delivery_audits')->whereIn(
                'delivery_slot_reservation_id',
                $successfulReservations->pluck('id'),
            )->count());
        } finally {
            foreach (glob($workspace.'/*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($workspace);
        }
    }

    /**
     * @return array{
     *     customer_a: User,
     *     customer_b: User,
     *     cycle_a: SubscriptionCycle,
     *     cycle_b: SubscriptionCycle,
     *     slot_ids: list<int>
     * }
     */
    private function context(): array
    {
        $customerA = User::factory()->create();
        $customerB = User::factory()->create();
        $plan = SubscriptionPlan::factory()->create();
        $window = DeliveryWindow::create([
            'code' => 'MORNING',
            'name' => 'Morning',
            'start_time' => '06:00:00',
            'end_time' => '10:00:00',
            'is_active' => true,
        ]);

        $slotIds = [];
        $dates = ['2026-12-10', '2026-12-17', '2026-12-24', '2026-12-31'];

        foreach ($dates as $index => $date) {
            $slotIds[] = DeliverySlot::create([
                'delivery_date' => $date,
                'delivery_window_id' => $window->id,
                'capacity' => $index === 3 ? 1 : 10,
            ])->id;
        }

        $cycleA = $this->cycle($customerA, $plan->id, $window->id);
        $cycleB = $this->cycle($customerB, $plan->id, $window->id);

        foreach ([$cycleA, $cycleB] as $cycle) {
            foreach ([1, 2, 3, 4] as $sequence) {
                SubscriptionCycleVariety::create([
                    'subscription_cycle_id' => $cycle->id,
                    'microgreen_id' => Microgreen::factory()->create()->id,
                    'sort_order' => $sequence,
                    'grams_per_delivery' => $cycle->grams_per_delivery,
                ]);
            }
        }

        return [
            'customer_a' => $customerA,
            'customer_b' => $customerB,
            'cycle_a' => $cycleA,
            'cycle_b' => $cycleB,
            'slot_ids' => $slotIds,
        ];
    }

    private function cycle(User $customer, int $planId, int $windowId): SubscriptionCycle
    {
        $plan = SubscriptionPlan::findOrFail($planId);
        $subscription = Subscription::create(['user_id' => $customer->id]);

        return SubscriptionCycle::create([
            'subscription_id' => $subscription->id,
            'subscription_plan_id' => $plan->id,
            'delivery_window_id' => $windowId,
            'cycle_number' => 1,
            'plan_name_snapshot' => $plan->name,
            'amount_minor' => $plan->price_minor,
            'currency' => 'INR',
            'grams_per_delivery' => $plan->grams_per_delivery,
            'deliveries_per_cycle' => 4,
            'varieties_per_delivery' => 1,
            'booking_at' => $this->now(),
        ]);
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-01 10:00:00', new DateTimeZone('UTC'));
    }
}

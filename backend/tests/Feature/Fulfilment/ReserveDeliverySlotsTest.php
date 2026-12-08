<?php

namespace Tests\Feature\Fulfilment;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\Microgreen;
use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\SubscriptionPlan;
use App\Domain\Fulfilment\Application\Contracts\DeliveryAuditWriter;
use App\Domain\Fulfilment\Application\Contracts\DeliverySlotReservationStore;
use App\Domain\Fulfilment\Application\RecordDeliveryAudit;
use App\Domain\Fulfilment\Application\ReserveDeliverySlots;
use App\Domain\Scheduling\Infrastructure\Persistence\Eloquent\DeliverySlot;
use App\Domain\Scheduling\Infrastructure\Persistence\Eloquent\DeliveryWindow;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\Subscription;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\SubscriptionCycle;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\SubscriptionCycleVariety;
use App\Models\User;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class ReserveDeliverySlotsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private int $windowSequence = 0;

    public function test_reserves_four_slots_and_increments_capacity_once(): void
    {
        $context = $this->context();
        $slotIds = array_reverse($context['slot_ids']);

        $reservationIds = $this->useCase()->handle(
            $context['cycle']->id,
            $context['customer']->id,
            $slotIds,
            $this->now(),
        );

        $this->assertCount(4, $reservationIds);

        $reservations = DB::table('delivery_slot_reservations')->orderBy('sequence_number')->get();

        $this->assertCount(4, $reservations);
        $this->assertSame([1, 2, 3, 4], $reservations->pluck('sequence_number')->all());
        $this->assertSame(['held', 'held', 'held', 'held'], $reservations->pluck('status')->all());
        $this->assertSame($context['slot_ids'], $reservations->pluck('delivery_slot_id')->all());
        $this->assertSame([1, 1, 1, 1], DB::table('delivery_slots')->orderBy('id')->pluck('reserved_count')->all());
    }

    public function test_weekly_spacing_and_shared_expiry(): void
    {
        $context = $this->context();

        $this->useCase()->handle(
            $context['cycle']->id,
            $context['customer']->id,
            $context['slot_ids'],
            $this->now(),
        );

        $reservations = DB::table('delivery_slot_reservations')->orderBy('sequence_number')->get();
        $dates = DB::table('delivery_slots')
            ->whereIn('id', $reservations->pluck('delivery_slot_id'))
            ->orderBy('delivery_date')
            ->pluck('delivery_date')
            ->all();

        $this->assertSame(
            ['2026-12-10', '2026-12-17', '2026-12-24', '2026-12-31'],
            array_map(fn (string $date): string => substr($date, 0, 10), $dates),
        );
        $this->assertSame(1, $reservations->pluck('hold_expires_at')->unique()->count());
        $this->assertSame('2026-12-01 10:15:00', $reservations->first()->hold_expires_at);
    }

    public function test_slots_match_cycle_window_and_variety_sequence(): void
    {
        $context = $this->context();

        $this->useCase()->handle(
            $context['cycle']->id,
            $context['customer']->id,
            $context['slot_ids'],
            $this->now(),
        );

        $reservations = DB::table('delivery_slot_reservations')->orderBy('sequence_number')->get();
        $slotWindows = DB::table('delivery_slots')
            ->whereIn('id', $reservations->pluck('delivery_slot_id'))
            ->pluck('delivery_window_id')
            ->unique()
            ->all();

        $this->assertSame([$context['cycle']->delivery_window_id], $slotWindows);
        $this->assertSame(
            $context['variety_sequences'],
            $reservations->pluck('sequence_number')->all(),
        );
    }

    public function test_unavailable_slot_rejects_all_four(): void
    {
        $context = $this->context();
        DB::table('delivery_slots')->where('id', $context['slot_ids'][2])->update(['reserved_count' => 10]);

        try {
            $this->useCase()->handle(
                $context['cycle']->id,
                $context['customer']->id,
                $context['slot_ids'],
                $this->now(),
            );
            $this->fail('Expected unavailable slot rejection');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('unavailable', $exception->getMessage());
        }

        $this->assertSame(0, DB::table('delivery_slot_reservations')->count());
        $this->assertSame([0, 0, 10, 0], DB::table('delivery_slots')->orderBy('id')->pluck('reserved_count')->all());
    }

    public function test_invalid_slot_rejects_all_four(): void
    {
        $context = $this->context();
        $slotIds = $context['slot_ids'];
        $slotIds[3] = 999999;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('One or more delivery slots do not exist');

        $this->useCase()->handle($context['cycle']->id, $context['customer']->id, $slotIds, $this->now());
    }

    public function test_duplicate_slot_ids_are_rejected(): void
    {
        $context = $this->context();
        $slotIds = $context['slot_ids'];
        $slotIds[3] = $slotIds[0];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Delivery slot IDs must be unique');

        $this->useCase()->handle($context['cycle']->id, $context['customer']->id, $slotIds, $this->now());
    }

    public function test_invalid_weekly_spacing_is_rejected(): void
    {
        $context = $this->context([
            '2026-12-10',
            '2026-12-17',
            '2026-12-24',
            '2027-01-01',
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('spaced exactly seven days apart');

        $this->useCase()->handle(
            $context['cycle']->id,
            $context['customer']->id,
            $context['slot_ids'],
            $this->now(),
        );
    }

    public function test_cycle_not_awaiting_payment_is_rejected_without_changes(): void
    {
        $context = $this->context();
        DB::table('subscription_cycles')->where('id', $context['cycle']->id)->update(['status' => 'paid']);

        try {
            $this->useCase()->handle(
                $context['cycle']->id,
                $context['customer']->id,
                $context['slot_ids'],
                $this->now(),
            );
            $this->fail('Expected cycle status rejection');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('not awaiting payment', $exception->getMessage());
        }

        $this->assertNothingReserved();
    }

    public function test_slot_from_different_window_is_rejected_without_changes(): void
    {
        $context = $this->context();
        $otherWindow = DeliveryWindow::create([
            'code' => 'OTHER_'.(++$this->windowSequence),
            'name' => 'Evening',
            'start_time' => '17:00:00',
            'end_time' => '21:00:00',
            'is_active' => true,
        ]);
        DB::table('delivery_slots')
            ->where('id', $context['slot_ids'][1])
            ->update(['delivery_window_id' => $otherWindow->id]);

        try {
            $this->useCase()->handle(
                $context['cycle']->id,
                $context['customer']->id,
                $context['slot_ids'],
                $this->now(),
            );
            $this->fail('Expected window mismatch rejection');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('cycle delivery window', $exception->getMessage());
        }

        $this->assertNothingReserved();
    }

    public function test_inactive_delivery_window_is_rejected_without_changes(): void
    {
        $context = $this->context();
        DB::table('delivery_windows')
            ->where('id', $context['cycle']->delivery_window_id)
            ->update(['is_active' => false]);

        try {
            $this->useCase()->handle(
                $context['cycle']->id,
                $context['customer']->id,
                $context['slot_ids'],
                $this->now(),
            );
            $this->fail('Expected inactive window rejection');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('inactive', $exception->getMessage());
        }

        $this->assertNothingReserved();
    }

    public function test_wrong_customer_ownership_is_rejected(): void
    {
        $context = $this->context();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('does not belong to this customer');

        $this->useCase()->handle(
            $context['cycle']->id,
            $context['other']->id,
            $context['slot_ids'],
            $this->now(),
        );
    }

    public function test_existing_reservations_prevent_duplicate_creation(): void
    {
        $context = $this->context();
        DB::table('delivery_slot_reservations')->insert([
            'subscription_cycle_id' => $context['cycle']->id,
            'sequence_number' => 1,
            'delivery_slot_id' => $context['slot_ids'][0],
            'status' => 'held',
            'hold_expires_at' => $this->now()->modify('+15 minutes'),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Checkout reservations already exist');

        $this->useCase()->handle(
            $context['cycle']->id,
            $context['customer']->id,
            $context['slot_ids'],
            $this->now(),
        );
    }

    public function test_invalid_variety_sequences_are_rejected(): void
    {
        $context = $this->context();
        SubscriptionCycleVariety::query()
            ->where('subscription_cycle_id', $context['cycle']->id)
            ->where('sort_order', 4)
            ->delete();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('variety sequences 1, 2, 3 and 4');

        $this->useCase()->handle(
            $context['cycle']->id,
            $context['customer']->id,
            $context['slot_ids'],
            $this->now(),
        );
    }

    public function test_audit_writer_failure_rolls_back_reservations_and_capacity(): void
    {
        $context = $this->context();
        $failingAudit = new RecordDeliveryAudit(new class implements DeliveryAuditWriter
        {
            public function write(
                ?int $deliveryId,
                ?int $deliverySlotReservationId,
                string $actorType,
                ?int $actorUserId,
                string $eventType,
                ?array $oldValues,
                ?array $newValues,
                ?string $reason,
            ): void {
                throw new RuntimeException('audit failure');
            }
        });
        $useCase = new ReserveDeliverySlots(
            app(DeliverySlotReservationStore::class),
            $failingAudit,
        );

        try {
            $useCase->handle(
                $context['cycle']->id,
                $context['customer']->id,
                $context['slot_ids'],
                $this->now(),
            );
            $this->fail('Expected audit failure');
        } catch (RuntimeException $exception) {
            $this->assertSame('audit failure', $exception->getMessage());
        }

        $this->assertSame(0, DB::table('delivery_slot_reservations')->count());
        $this->assertSame([0, 0, 0, 0], DB::table('delivery_slots')->orderBy('id')->pluck('reserved_count')->all());
    }

    public function test_database_constraint_failure_rolls_back_capacity(): void
    {
        $context = $this->context();
        $store = app(DeliverySlotReservationStore::class);

        try {
            $store->transaction(function () use ($store, $context): void {
                $store->incrementReservedCount($context['slot_ids'][0]);
                $store->createHeldReservation(
                    $context['cycle']->id,
                    5,
                    $context['slot_ids'][0],
                    $this->now()->modify('+15 minutes'),
                );
            });
            $this->fail('Expected database constraint failure');
        } catch (QueryException) {
            // Expected.
        }

        $this->assertSame(0, DB::table('delivery_slot_reservations')->count());
        $this->assertSame(0, (int) DB::table('delivery_slots')->where('id', $context['slot_ids'][0])->value('reserved_count'));
    }

    public function test_four_customer_audit_events_are_persisted(): void
    {
        $context = $this->context();

        $this->useCase()->handle(
            $context['cycle']->id,
            $context['customer']->id,
            $context['slot_ids'],
            $this->now(),
        );

        $audits = DB::table('delivery_audits')->orderBy('id')->get();

        $this->assertCount(4, $audits);
        $this->assertSame(['customer'], $audits->pluck('actor_type')->unique()->values()->all());
        $this->assertSame([$context['customer']->id], $audits->pluck('actor_user_id')->unique()->values()->all());
        $this->assertSame([null], $audits->pluck('delivery_id')->unique()->values()->all());
        $this->assertSame(
            DB::table('delivery_slot_reservations')->orderBy('sequence_number')->pluck('id')->all(),
            $audits->pluck('delivery_slot_reservation_id')->all(),
        );
        $this->assertSame(['reservation.held'], $audits->pluck('event_type')->unique()->values()->all());
    }

    private function useCase(): ReserveDeliverySlots
    {
        return app(ReserveDeliverySlots::class);
    }

    private function assertNothingReserved(): void
    {
        $this->assertSame(0, DB::table('delivery_slot_reservations')->count());
        $this->assertSame(
            [0, 0, 0, 0],
            DB::table('delivery_slots')->orderBy('id')->pluck('reserved_count')->all(),
        );
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-01 10:00:00', new DateTimeZone('UTC'));
    }

    /**
     * @param  list<string>  $dates
     * @return array{cycle: SubscriptionCycle, customer: User, other: User, slot_ids: list<int>, variety_sequences: list<int>}
     */
    private function context(array $dates = [
        '2026-12-10',
        '2026-12-17',
        '2026-12-24',
        '2026-12-31',
    ]): array
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $plan = SubscriptionPlan::factory()->create();
        $window = DeliveryWindow::create([
            'code' => 'WINDOW_'.(++$this->windowSequence),
            'name' => 'Morning',
            'start_time' => '06:00:00',
            'end_time' => '10:00:00',
            'is_active' => true,
        ]);
        $slotIds = [];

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
            'booking_at' => $this->now(),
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
            'cycle' => $cycle,
            'customer' => $customer,
            'other' => $other,
            'slot_ids' => $slotIds,
            'variety_sequences' => [1, 2, 3, 4],
        ];
    }
}

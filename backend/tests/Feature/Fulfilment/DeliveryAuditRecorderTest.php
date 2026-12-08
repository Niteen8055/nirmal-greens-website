<?php

namespace Tests\Feature\Fulfilment;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\Microgreen;
use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\SubscriptionPlan;
use App\Domain\Fulfilment\Application\RecordDeliveryAudit;
use App\Domain\Fulfilment\Infrastructure\Persistence\Eloquent\DeliveryAudit;
use App\Domain\Scheduling\Infrastructure\Persistence\Eloquent\DeliverySlot;
use App\Domain\Scheduling\Infrastructure\Persistence\Eloquent\DeliveryWindow;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\Subscription;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\SubscriptionCycle;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\SubscriptionCycleVariety;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class DeliveryAuditRecorderTest extends TestCase
{
    use LazilyRefreshDatabase;

    private int $windowSequence = 0;

    public function test_records_full_audit_with_nested_nullable_snapshots(): void
    {
        $context = $this->context();
        $oldValues = ['status' => ['from' => 'scheduled', 'to' => 'packed'], 'meta' => ['nested' => ['x' => 1]]];
        $newValues = ['status' => ['from' => 'packed', 'to' => 'out_for_delivery'], 'flags' => [true, null]];

        $this->recorder()->handle(
            $context['delivery_id'],
            $context['reservation_id'],
            'admin',
            $context['actor']->id,
            'delivery.status_changed',
            $oldValues,
            $newValues,
            'Admin correction',
        );

        $audit = DeliveryAudit::sole();

        $this->assertSame($context['delivery_id'], $audit->delivery_id);
        $this->assertSame($context['reservation_id'], $audit->delivery_slot_reservation_id);
        $this->assertSame('admin', $audit->actor_type);
        $this->assertSame($context['actor']->id, $audit->actor_user_id);
        $this->assertSame('delivery.status_changed', $audit->event_type);
        $this->assertEquals($oldValues, $audit->old_values);
        $this->assertEquals($newValues, $audit->new_values);
        $this->assertSame('Admin correction', $audit->reason);
        $this->assertNotNull($audit->created_at);
        $this->assertFalse($audit->usesTimestamps());
    }

    public function test_preserves_null_snapshots(): void
    {
        $context = $this->context();

        $this->recorder()->handle(
            $context['delivery_id'],
            null,
            'admin',
            $context['actor']->id,
            'delivery.created',
        );

        $audit = DeliveryAudit::sole();

        $this->assertNull($audit->old_values);
        $this->assertNull($audit->new_values);
        $this->assertNull($audit->delivery_slot_reservation_id);
    }

    public function test_system_actor_requires_null_actor_user(): void
    {
        $context = $this->context();

        $this->recorder()->handle(
            null,
            $context['reservation_id'],
            'system',
            null,
            'reservation.expired',
        );

        $this->assertSame('system', DeliveryAudit::sole()->actor_type);
        $this->assertNull(DeliveryAudit::sole()->actor_user_id);
    }

    public function test_delivery_person_actor_with_valid_user_is_accepted(): void
    {
        $context = $this->context();

        $this->recorder()->handle(
            $context['delivery_id'],
            null,
            'delivery_person',
            $context['actor']->id,
            'delivery.out_for_delivery',
        );

        $audit = DeliveryAudit::sole();

        $this->assertSame('delivery_person', $audit->actor_type);
        $this->assertSame($context['actor']->id, $audit->actor_user_id);
    }

    public function test_successful_caller_transaction_persists_audit(): void
    {
        $context = $this->context();

        DB::transaction(function () use ($context): void {
            $this->recorder()->handle(
                $context['delivery_id'],
                null,
                'admin',
                $context['actor']->id,
                'test.committed',
            );
        });

        $this->assertDatabaseHas('delivery_audits', [
            'delivery_id' => $context['delivery_id'],
            'event_type' => 'test.committed',
        ]);
    }

    public function test_delivery_only_and_reservation_only_references_are_accepted(): void
    {
        $context = $this->context();

        $this->recorder()->handle($context['delivery_id'], null, 'customer', $context['actor']->id, 'delivery.viewed');
        $this->recorder()->handle(null, $context['reservation_id'], 'system', null, 'reservation.released');

        $this->assertSame(2, DeliveryAudit::count());
    }

    public function test_rejects_unknown_actor_type(): void
    {
        $context = $this->context();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported audit actor type');

        $this->recorder()->handle($context['delivery_id'], null, 'robot', $context['actor']->id, 'test.event');
    }

    public function test_rejects_system_actor_with_user(): void
    {
        $context = $this->context();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('System audit events must not have an actor user');

        $this->recorder()->handle($context['delivery_id'], null, 'system', $context['actor']->id, 'test.event');
    }

    public function test_rejects_non_system_actor_without_user(): void
    {
        $context = $this->context();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('requires an actor user');

        $this->recorder()->handle($context['delivery_id'], null, 'admin', null, 'test.event');
    }

    public function test_rejects_missing_references(): void
    {
        $context = $this->context();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('requires a delivery or slot reservation reference');

        $this->recorder()->handle(null, null, 'admin', $context['actor']->id, 'test.event');
    }

    public function test_rejects_empty_or_oversized_event_type(): void
    {
        $context = $this->context();

        foreach (['   ', str_repeat('a', 51)] as $eventType) {
            try {
                $this->recorder()->handle($context['delivery_id'], null, 'admin', $context['actor']->id, $eventType);
                $this->fail('Expected event type rejection');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString(
                    'Audit event type must be between 1 and 50 characters',
                    $exception->getMessage(),
                );
            }
        }
    }

    public function test_rejects_oversized_reason(): void
    {
        $context = $this->context();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Audit reason must not exceed 255 characters');

        $this->recorder()->handle(
            $context['delivery_id'],
            null,
            'admin',
            $context['actor']->id,
            'test.event',
            null,
            null,
            str_repeat('a', 256),
        );
    }

    public function test_rejects_mismatched_delivery_and_reservation_pair(): void
    {
        $first = $this->context();
        $second = $this->context();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Delivery and slot reservation references do not match');

        $this->recorder()->handle(
            $first['delivery_id'],
            $second['reservation_id'],
            'admin',
            $first['actor']->id,
            'test.event',
        );
    }

    public function test_invalid_actor_user_failure_propagates_without_audit_row(): void
    {
        $context = $this->context();

        $this->expectException(QueryException::class);

        $this->recorder()->handle($context['delivery_id'], null, 'admin', 999999, 'test.event');
    }

    public function test_recorder_participates_in_caller_transaction(): void
    {
        $context = $this->context();

        try {
            DB::transaction(function () use ($context): void {
                $this->recorder()->handle(
                    $context['delivery_id'],
                    null,
                    'admin',
                    $context['actor']->id,
                    'test.rollback',
                );

                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException) {
            // Expected.
        }

        $this->assertSame(0, DeliveryAudit::count());
    }

    private function recorder(): RecordDeliveryAudit
    {
        return app(RecordDeliveryAudit::class);
    }

    /**
     * @return array{delivery_id: int, reservation_id: int, actor: User}
     */
    private function context(): array
    {
        $customer = User::factory()->create();
        $actor = User::factory()->create();
        $plan = SubscriptionPlan::factory()->create();
        $window = DeliveryWindow::create([
            'code' => 'WINDOW_'.(++$this->windowSequence),
            'name' => 'Morning',
            'start_time' => '06:00:00',
            'end_time' => '10:00:00',
            'is_active' => true,
        ]);
        $slot = DeliverySlot::create([
            'delivery_date' => '2026-12-10',
            'delivery_window_id' => $window->id,
            'capacity' => 10,
        ]);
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
            'booking_at' => now(),
        ]);
        SubscriptionCycleVariety::create([
            'subscription_cycle_id' => $cycle->id,
            'microgreen_id' => Microgreen::factory()->create()->id,
            'sort_order' => 1,
            'grams_per_delivery' => $plan->grams_per_delivery,
        ]);
        $reservationId = (int) DB::table('delivery_slot_reservations')->insertGetId([
            'subscription_cycle_id' => $cycle->id,
            'sequence_number' => 1,
            'delivery_slot_id' => $slot->id,
            'status' => 'confirmed',
            'hold_expires_at' => now()->addMinutes(15),
        ]);
        $deliveryId = (int) DB::table('deliveries')->insertGetId([
            'subscription_cycle_id' => $cycle->id,
            'sequence_number' => 1,
            'delivery_slot_reservation_id' => $reservationId,
            'assigned_microgreen_id' => Microgreen::factory()->create()->id,
            'quantity_grams' => $plan->grams_per_delivery,
            'address_snapshot' => json_encode(['address_line_1' => '1 Test Street']),
            'status' => 'scheduled',
        ]);

        return [
            'delivery_id' => $deliveryId,
            'reservation_id' => $reservationId,
            'actor' => $actor,
        ];
    }
}

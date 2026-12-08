<?php

namespace Tests\Feature\Fulfilment;

use App\Domain\Fulfilment\Application\DeliverySlotReservationLifecycle;
use App\Domain\Fulfilment\Application\PaymentCapture;
use App\Domain\Fulfilment\Application\ReservationLifecycleOutcome;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Feature\Fulfilment\Concerns\CreatesReservationLifecycleContext;
use Tests\TestCase;

class DeliverySlotReservationLifecycleTest extends TestCase
{
    use CreatesReservationLifecycleContext;
    use LazilyRefreshDatabase;

    public function test_payment_captured_one_second_before_expiry_confirms_held_reservations(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations($context['cycle']->id, $context['slot_ids']);

        $result = $this->lifecycle()->confirm(
            $context['cycle']->id,
            $this->capture($this->lifecycleHoldExpiry()->modify('-1 second')),
        );

        $this->assertSame(ReservationLifecycleOutcome::Confirmed, $result->outcome);
        $this->assertTrue($result->reservationTransitioned);
        $this->assertFalse($result->cycleTransitioned);
        $this->assertFalse($result->capacityReleased);
        $this->assertSame(['confirmed', 'confirmed', 'confirmed', 'confirmed'], $this->reservationStatuses($context['cycle']->id));
        $this->assertSame([1, 1, 1, 1], $this->reservedCounts());
        $this->assertSame('awaiting_payment', $this->cycleStatus($context['cycle']->id));
        $this->assertSame(['reservation.confirmed'], $this->auditEventTypes());
        $this->assertSame(4, DB::table('delivery_audits')->count());
    }

    public function test_payment_captured_exactly_at_expiry_expires_held_reservations(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations($context['cycle']->id, $context['slot_ids']);

        $result = $this->lifecycle()->confirm(
            $context['cycle']->id,
            $this->capture($this->lifecycleHoldExpiry()),
        );

        $this->assertSame(ReservationLifecycleOutcome::PaymentAfterHoldExpired, $result->outcome);
        $this->assertTrue($result->reservationTransitioned);
        $this->assertTrue($result->cycleTransitioned);
        $this->assertTrue($result->capacityReleased);
        $this->assertSame(['expired', 'expired', 'expired', 'expired'], $this->reservationStatuses($context['cycle']->id));
        $this->assertSame([0, 0, 0, 0], $this->reservedCounts());
        $this->assertSame('payment_expired', $this->cycleStatus($context['cycle']->id));
        $this->assertSame(['reservation.expired'], $this->auditEventTypes());
        $this->assertSame(4, DB::table('delivery_audits')->count());
    }

    public function test_payment_captured_after_expiry_expires_held_reservations(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations($context['cycle']->id, $context['slot_ids']);

        $result = $this->lifecycle()->confirm(
            $context['cycle']->id,
            $this->capture($this->lifecycleHoldExpiry()->modify('+1 second')),
        );

        $this->assertSame(ReservationLifecycleOutcome::PaymentAfterHoldExpired, $result->outcome);
        $this->assertTrue($result->capacityReleased);
        $this->assertSame(['expired', 'expired', 'expired', 'expired'], $this->reservationStatuses($context['cycle']->id));
        $this->assertSame([0, 0, 0, 0], $this->reservedCounts());
        $this->assertSame('payment_expired', $this->cycleStatus($context['cycle']->id));
    }

    public function test_on_time_capture_with_expired_reservations_hands_off_to_pending_scheduling(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations(
            $context['cycle']->id,
            $context['slot_ids'],
            'expired',
            $this->lifecycleHoldExpiry(),
        );
        $this->setCycleStatus($context['cycle']->id, 'payment_expired');

        $result = $this->lifecycle()->confirm(
            $context['cycle']->id,
            $this->capture($this->lifecycleHoldExpiry()->modify('-1 second')),
        );

        $this->assertSame(ReservationLifecycleOutcome::LatePaymentPendingScheduling, $result->outcome);
        $this->assertFalse($result->reservationTransitioned);
        $this->assertTrue($result->cycleTransitioned);
        $this->assertFalse($result->capacityReleased);
        $this->assertSame('payment_received_pending_scheduling', $this->cycleStatus($context['cycle']->id));
        $this->assertSame(['expired', 'expired', 'expired', 'expired'], $this->reservationStatuses($context['cycle']->id));
        $this->assertSame([0, 0, 0, 0], $this->reservedCounts());
        $this->assertSame(['reservation.late_payment_pending_scheduling'], $this->auditEventTypes());
        $this->assertSame(4, DB::table('delivery_audits')->count());
    }

    public function test_on_time_capture_with_expired_reservations_and_awaiting_cycle_is_conflict(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations(
            $context['cycle']->id,
            $context['slot_ids'],
            'expired',
            $this->lifecycleHoldExpiry(),
        );

        $result = $this->lifecycle()->confirm(
            $context['cycle']->id,
            $this->capture($this->lifecycleHoldExpiry()->modify('-1 second')),
        );

        $this->assertSame(ReservationLifecycleOutcome::IntegrityConflict, $result->outcome);
        $this->assertFalse($result->reservationTransitioned);
        $this->assertFalse($result->cycleTransitioned);
        $this->assertFalse($result->capacityReleased);
        $this->assertSame('awaiting_payment', $this->cycleStatus($context['cycle']->id));
        $this->assertSame(['expired', 'expired', 'expired', 'expired'], $this->reservationStatuses($context['cycle']->id));
        $this->assertSame(0, DB::table('delivery_audits')->count());
    }

    public function test_late_capture_with_expired_reservations_does_not_hand_off(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations(
            $context['cycle']->id,
            $context['slot_ids'],
            'expired',
            $this->lifecycleHoldExpiry(),
        );
        $this->setCycleStatus($context['cycle']->id, 'payment_expired');

        $result = $this->lifecycle()->confirm(
            $context['cycle']->id,
            $this->capture($this->lifecycleHoldExpiry()),
        );

        $this->assertSame(ReservationLifecycleOutcome::PaymentAfterHoldExpired, $result->outcome);
        $this->assertFalse($result->reservationTransitioned);
        $this->assertFalse($result->cycleTransitioned);
        $this->assertFalse($result->capacityReleased);
        $this->assertSame('payment_expired', $this->cycleStatus($context['cycle']->id));
        $this->assertSame(0, DB::table('delivery_audits')->count());
    }

    public function test_on_time_capture_with_pending_scheduling_cycle_is_idempotent(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations(
            $context['cycle']->id,
            $context['slot_ids'],
            'expired',
            $this->lifecycleHoldExpiry(),
        );
        $this->setCycleStatus($context['cycle']->id, 'payment_received_pending_scheduling');

        $result = $this->lifecycle()->confirm(
            $context['cycle']->id,
            $this->capture($this->lifecycleHoldExpiry()->modify('-1 second')),
        );

        $this->assertSame(ReservationLifecycleOutcome::AlreadyPendingScheduling, $result->outcome);
        $this->assertFalse($result->cycleTransitioned);
        $this->assertSame('payment_received_pending_scheduling', $this->cycleStatus($context['cycle']->id));
        $this->assertSame(0, DB::table('delivery_audits')->count());
    }

    public function test_repeated_payment_reference_on_confirmed_reservations_is_a_reservation_no_op(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations(
            $context['cycle']->id,
            $context['slot_ids'],
            'confirmed',
            $this->lifecycleHoldExpiry(),
        );

        $first = $this->lifecycle()->confirm(
            $context['cycle']->id,
            PaymentCapture::fromVerifiedCapture('payment-first', $this->lifecycleNow()),
        );
        $second = $this->lifecycle()->confirm(
            $context['cycle']->id,
            PaymentCapture::fromVerifiedCapture('payment-second', $this->lifecycleNow()),
        );

        $this->assertSame(ReservationLifecycleOutcome::AlreadyConfirmed, $first->outcome);
        $this->assertSame(ReservationLifecycleOutcome::AlreadyConfirmed, $second->outcome);
        $this->assertSame('payment-second', $second->paymentReference);
        $this->assertSame(['confirmed', 'confirmed', 'confirmed', 'confirmed'], $this->reservationStatuses($context['cycle']->id));
        $this->assertSame([1, 1, 1, 1], $this->reservedCounts());
        $this->assertSame(0, DB::table('delivery_audits')->count());
    }

    public function test_successful_callback_on_released_reservations_is_terminal(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations(
            $context['cycle']->id,
            $context['slot_ids'],
            'released',
            $this->lifecycleHoldExpiry(),
        );

        $result = $this->lifecycle()->confirm(
            $context['cycle']->id,
            $this->capture($this->lifecycleNow()),
        );

        $this->assertSame(ReservationLifecycleOutcome::FailedPaymentTerminal, $result->outcome);
        $this->assertFalse($result->reservationTransitioned);
        $this->assertFalse($result->cycleTransitioned);
        $this->assertFalse($result->capacityReleased);
        $this->assertSame(['released', 'released', 'released', 'released'], $this->reservationStatuses($context['cycle']->id));
        $this->assertSame([0, 0, 0, 0], $this->reservedCounts());
        $this->assertSame(0, DB::table('delivery_audits')->count());
    }

    public function test_failed_payment_releases_held_reservations_and_capacity_once(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations($context['cycle']->id, $context['slot_ids']);

        $result = $this->lifecycle()->release(
            $context['cycle']->id,
            'payment-failed',
            'payment_failed',
        );

        $this->assertSame(ReservationLifecycleOutcome::Released, $result->outcome);
        $this->assertTrue($result->reservationTransitioned);
        $this->assertTrue($result->cycleTransitioned);
        $this->assertTrue($result->capacityReleased);
        $this->assertSame(['released', 'released', 'released', 'released'], $this->reservationStatuses($context['cycle']->id));
        $this->assertSame([0, 0, 0, 0], $this->reservedCounts());
        $this->assertSame('payment_expired', $this->cycleStatus($context['cycle']->id));
        $this->assertSame(['reservation.released'], $this->auditEventTypes());
        $this->assertSame(4, DB::table('delivery_audits')->count());
    }

    public function test_repeated_release_is_a_no_op(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations($context['cycle']->id, $context['slot_ids']);

        $this->lifecycle()->release($context['cycle']->id, 'payment-failed', 'payment_failed');
        $result = $this->lifecycle()->release($context['cycle']->id, 'payment-failed', 'payment_failed');

        $this->assertSame(ReservationLifecycleOutcome::AlreadyReleased, $result->outcome);
        $this->assertFalse($result->capacityReleased);
        $this->assertSame(4, DB::table('delivery_audits')->count());
    }

    public function test_expiry_worker_expires_overdue_reservations_and_is_idempotent(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations($context['cycle']->id, $context['slot_ids']);
        $now = $this->lifecycleHoldExpiry()->modify('+1 second');

        $first = $this->lifecycle()->expire($context['cycle']->id, $now);
        $second = $this->lifecycle()->expire($context['cycle']->id, $now->modify('+1 minute'));

        $this->assertSame(ReservationLifecycleOutcome::Expired, $first->outcome);
        $this->assertTrue($first->reservationTransitioned);
        $this->assertTrue($first->cycleTransitioned);
        $this->assertTrue($first->capacityReleased);
        $this->assertSame(ReservationLifecycleOutcome::AlreadyExpired, $second->outcome);
        $this->assertFalse($second->capacityReleased);
        $this->assertSame(['expired', 'expired', 'expired', 'expired'], $this->reservationStatuses($context['cycle']->id));
        $this->assertSame([0, 0, 0, 0], $this->reservedCounts());
        $this->assertSame('payment_expired', $this->cycleStatus($context['cycle']->id));
        $this->assertSame(['reservation.expired'], $this->auditEventTypes());
        $this->assertSame(4, DB::table('delivery_audits')->count());
    }

    public function test_expiry_worker_rejects_a_hold_that_has_not_expired(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations($context['cycle']->id, $context['slot_ids']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Reservation hold has not expired');

        $this->lifecycle()->expire(
            $context['cycle']->id,
            $this->lifecycleHoldExpiry()->modify('-1 second'),
        );
    }

    public function test_mixed_reservation_statuses_are_an_integrity_conflict(): void
    {
        $context = $this->lifecycleContext();
        $reservationIds = $this->insertReservations($context['cycle']->id, $context['slot_ids']);
        DB::table('delivery_slot_reservations')
            ->where('id', $reservationIds[0])
            ->update(['status' => 'released']);

        $result = $this->lifecycle()->confirm(
            $context['cycle']->id,
            $this->capture($this->lifecycleNow()),
        );

        $this->assertSame(ReservationLifecycleOutcome::IntegrityConflict, $result->outcome);
        $this->assertSame(
            ['released', 'held', 'held', 'held'],
            $this->reservationStatuses($context['cycle']->id),
        );
        $this->assertSame([1, 1, 1, 1], $this->reservedCounts());
        $this->assertSame(0, DB::table('delivery_audits')->count());
    }

    public function test_incomplete_reservation_set_is_an_integrity_conflict(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations($context['cycle']->id, $context['slot_ids'], count: 3);

        $result = $this->lifecycle()->confirm(
            $context['cycle']->id,
            $this->capture($this->lifecycleNow()),
        );

        $this->assertSame(ReservationLifecycleOutcome::IntegrityConflict, $result->outcome);
        $this->assertSame(['held', 'held', 'held'], $this->reservationStatuses($context['cycle']->id));
        $this->assertSame([1, 1, 1, 0], $this->reservedCounts());
        $this->assertSame(0, DB::table('delivery_audits')->count());
    }

    public function test_audit_rows_record_old_and_new_values_with_payment_reference(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations($context['cycle']->id, $context['slot_ids']);

        $this->lifecycle()->confirm(
            $context['cycle']->id,
            PaymentCapture::fromVerifiedCapture('payment-audit', $this->lifecycleNow()),
        );

        $audit = DB::table('delivery_audits')->orderBy('id')->first();
        $oldValues = json_decode((string) $audit->old_values, true);
        $newValues = json_decode((string) $audit->new_values, true);

        $this->assertSame('held', $oldValues['status']);
        $this->assertSame('confirmed', $newValues['status']);
        $this->assertSame('payment-audit', $newValues['payment_reference']);
        $this->assertSame('system', $audit->actor_type);
        $this->assertNull($audit->actor_user_id);
    }

    private function lifecycle(): DeliverySlotReservationLifecycle
    {
        return app(DeliverySlotReservationLifecycle::class);
    }

    private function capture(DateTimeImmutable $capturedAt): PaymentCapture
    {
        return PaymentCapture::fromVerifiedCapture('payment-reference', $capturedAt);
    }

    /**
     * @return list<string>
     */
    private function reservationStatuses(int $cycleId): array
    {
        return DB::table('delivery_slot_reservations')
            ->where('subscription_cycle_id', $cycleId)
            ->orderBy('sequence_number')
            ->pluck('status')
            ->all();
    }

    /**
     * @return list<int>
     */
    private function reservedCounts(): array
    {
        return DB::table('delivery_slots')
            ->orderBy('id')
            ->pluck('reserved_count')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    private function cycleStatus(int $cycleId): string
    {
        return (string) DB::table('subscription_cycles')
            ->where('id', $cycleId)
            ->value('status');
    }

    private function setCycleStatus(int $cycleId, string $status): void
    {
        DB::table('subscription_cycles')->where('id', $cycleId)->update(['status' => $status]);
    }

    /**
     * @return list<string>
     */
    private function auditEventTypes(): array
    {
        return DB::table('delivery_audits')
            ->orderBy('id')
            ->pluck('event_type')
            ->unique()
            ->values()
            ->all();
    }
}

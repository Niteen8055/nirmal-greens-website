<?php

namespace App\Domain\Fulfilment\Application;

use App\Domain\Fulfilment\Application\Contracts\DeliverySlotReservationStore;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;

final class DeliverySlotReservationLifecycle
{
    private const ACTOR_TYPE = 'system';

    public function __construct(
        private readonly DeliverySlotReservationStore $store,
        private readonly RecordDeliveryAudit $audit,
    ) {}

    public function confirm(int $cycleId, PaymentCapture $capture): ReservationLifecycleResult
    {
        return $this->store->transaction(function () use ($cycleId, $capture): ReservationLifecycleResult {
            $cycle = $this->store->lockCycleWithSubscriptionOwner($cycleId);

            if ($cycle === null) {
                return $this->conflict($cycleId, 'subscription_cycle_not_found', $capture->paymentReference());
            }

            $reservations = $this->normaliseReservations($this->store->lockReservationsForCycle($cycleId));
            $classification = $this->classify($reservations);

            if ($classification['status'] === ReservationSetStatus::Incomplete
                || $classification['status'] === ReservationSetStatus::Inconsistent) {
                return $this->conflict($cycleId, $classification['reason'], $capture->paymentReference());
            }

            $holdExpiresAt = $reservations[0]['hold_expires_at'];
            $onTime = $capture->isBefore($holdExpiresAt);

            return match ($classification['status']) {
                ReservationSetStatus::Held => $onTime
                    ? $this->confirmHeld($cycle, $reservations, $capture)
                    : $this->expireHeld(
                        $cycle,
                        $reservations,
                        'payment_after_hold_expired',
                        ReservationLifecycleOutcome::PaymentAfterHoldExpired,
                        $capture->paymentReference(),
                    ),
                ReservationSetStatus::Confirmed => $this->result(
                    $cycleId,
                    ReservationLifecycleOutcome::AlreadyConfirmed,
                    $capture->paymentReference(),
                ),
                ReservationSetStatus::Expired => $onTime
                    ? $this->handoffExpired($cycle, $reservations, $capture)
                    : $this->paymentAfterHoldExpiredForExpiredSet($cycle, $capture),
                ReservationSetStatus::Released => $this->result(
                    $cycleId,
                    ReservationLifecycleOutcome::FailedPaymentTerminal,
                    $capture->paymentReference(),
                ),
                ReservationSetStatus::Incomplete,
                ReservationSetStatus::Inconsistent => $this->conflict(
                    $cycleId,
                    $classification['reason'],
                    $capture->paymentReference(),
                ),
            };
        });
    }

    public function release(
        int $cycleId,
        ?string $paymentReference,
        string $reason,
    ): ReservationLifecycleResult {
        return $this->store->transaction(function () use (
            $cycleId,
            $paymentReference,
            $reason,
        ): ReservationLifecycleResult {
            $cycle = $this->store->lockCycleWithSubscriptionOwner($cycleId);

            if ($cycle === null) {
                return $this->conflict($cycleId, 'subscription_cycle_not_found', $paymentReference);
            }

            $reservations = $this->normaliseReservations($this->store->lockReservationsForCycle($cycleId));
            $classification = $this->classify($reservations);

            if ($classification['status'] === ReservationSetStatus::Incomplete
                || $classification['status'] === ReservationSetStatus::Inconsistent) {
                return $this->conflict($cycleId, $classification['reason'], $paymentReference);
            }

            return match ($classification['status']) {
                ReservationSetStatus::Held => $this->releaseHeld(
                    $cycle,
                    $reservations,
                    $paymentReference,
                    $reason,
                ),
                ReservationSetStatus::Confirmed => $this->result(
                    $cycleId,
                    ReservationLifecycleOutcome::AlreadyConfirmed,
                    $paymentReference,
                ),
                ReservationSetStatus::Expired => $this->alreadyExpired($cycle, $paymentReference),
                ReservationSetStatus::Released => $this->result(
                    $cycleId,
                    ReservationLifecycleOutcome::AlreadyReleased,
                    $paymentReference,
                ),
                ReservationSetStatus::Incomplete,
                ReservationSetStatus::Inconsistent => $this->conflict(
                    $cycleId,
                    $classification['reason'],
                    $paymentReference,
                ),
            };
        });
    }

    public function expire(int $cycleId, DateTimeImmutable $nowUtc): ReservationLifecycleResult
    {
        $nowUtc = $nowUtc->setTimezone(new DateTimeZone('UTC'));

        return $this->store->transaction(function () use ($cycleId, $nowUtc): ReservationLifecycleResult {
            $cycle = $this->store->lockCycleWithSubscriptionOwner($cycleId);

            if ($cycle === null) {
                return $this->conflict($cycleId, 'subscription_cycle_not_found');
            }

            $reservations = $this->normaliseReservations($this->store->lockReservationsForCycle($cycleId));
            $classification = $this->classify($reservations);

            if ($classification['status'] === ReservationSetStatus::Incomplete
                || $classification['status'] === ReservationSetStatus::Inconsistent) {
                return $this->conflict($cycleId, $classification['reason']);
            }

            return match ($classification['status']) {
                ReservationSetStatus::Held => $this->expireOverdueHeld($cycle, $reservations, $nowUtc),
                ReservationSetStatus::Confirmed => $this->result(
                    $cycleId,
                    ReservationLifecycleOutcome::AlreadyConfirmed,
                ),
                ReservationSetStatus::Expired => $this->alreadyExpired($cycle),
                ReservationSetStatus::Released => $this->result(
                    $cycleId,
                    ReservationLifecycleOutcome::AlreadyReleased,
                ),
                ReservationSetStatus::Incomplete,
                ReservationSetStatus::Inconsistent => $this->conflict(
                    $cycleId,
                    $classification['reason'],
                ),
            };
        });
    }

    /**
     * @param  array{id: int, status: string, delivery_window_id: int, owner_user_id: int}  $cycle
     * @param  list<array{
     *     id: int,
     *     subscription_cycle_id: int,
     *     sequence_number: int,
     *     delivery_slot_id: int,
     *     status: string,
     *     hold_expires_at: DateTimeImmutable
     * }>  $reservations
     */
    private function confirmHeld(
        array $cycle,
        array $reservations,
        PaymentCapture $capture,
    ): ReservationLifecycleResult {
        foreach ($reservations as $reservation) {
            $this->store->updateReservationStatus($reservation['id'], 'held', 'confirmed');
        }

        $this->auditTransitions(
            $reservations,
            'held',
            'confirmed',
            'reservation.confirmed',
            null,
            (string) $cycle['status'],
            $capture->paymentReference(),
        );

        return $this->result(
            (int) $cycle['id'],
            ReservationLifecycleOutcome::Confirmed,
            $capture->paymentReference(),
            reservationTransitioned: true,
        );
    }

    /**
     * @param  array{id: int, status: string, delivery_window_id: int, owner_user_id: int}  $cycle
     * @param  list<array{
     *     id: int,
     *     subscription_cycle_id: int,
     *     sequence_number: int,
     *     delivery_slot_id: int,
     *     status: string,
     *     hold_expires_at: DateTimeImmutable
     * }>  $reservations
     */
    private function releaseHeld(
        array $cycle,
        array $reservations,
        ?string $paymentReference,
        string $reason,
    ): ReservationLifecycleResult {
        $cycleConflict = $this->heldCycleConflict((string) $cycle['status']);

        if ($cycleConflict !== null) {
            return $this->conflict((int) $cycle['id'], $cycleConflict, $paymentReference);
        }

        foreach ($reservations as $reservation) {
            $this->store->updateReservationStatus($reservation['id'], 'held', 'released');
        }

        $this->releaseCapacity($reservations);
        $cycleTransitioned = $this->moveCycleToPaymentExpired($cycle);

        $this->auditTransitions(
            $reservations,
            'held',
            'released',
            'reservation.released',
            $reason,
            'payment_expired',
            $paymentReference,
        );

        return $this->result(
            (int) $cycle['id'],
            ReservationLifecycleOutcome::Released,
            $paymentReference,
            reservationTransitioned: true,
            cycleTransitioned: $cycleTransitioned,
            capacityReleased: true,
        );
    }

    /**
     * @param  array{id: int, status: string, delivery_window_id: int, owner_user_id: int}  $cycle
     * @param  list<array{
     *     id: int,
     *     subscription_cycle_id: int,
     *     sequence_number: int,
     *     delivery_slot_id: int,
     *     status: string,
     *     hold_expires_at: DateTimeImmutable
     * }>  $reservations
     */
    private function expireOverdueHeld(
        array $cycle,
        array $reservations,
        DateTimeImmutable $nowUtc,
    ): ReservationLifecycleResult {
        if ($nowUtc < $reservations[0]['hold_expires_at']) {
            throw new InvalidArgumentException('Reservation hold has not expired.');
        }

        return $this->expireHeld(
            $cycle,
            $reservations,
            'hold_expired',
            ReservationLifecycleOutcome::Expired,
        );
    }

    /**
     * @param  array{id: int, status: string, delivery_window_id: int, owner_user_id: int}  $cycle
     * @param  list<array{
     *     id: int,
     *     subscription_cycle_id: int,
     *     sequence_number: int,
     *     delivery_slot_id: int,
     *     status: string,
     *     hold_expires_at: DateTimeImmutable
     * }>  $reservations
     */
    private function expireHeld(
        array $cycle,
        array $reservations,
        string $reason,
        ReservationLifecycleOutcome $outcome,
        ?string $paymentReference = null,
    ): ReservationLifecycleResult {
        $cycleConflict = $this->heldCycleConflict((string) $cycle['status']);

        if ($cycleConflict !== null) {
            return $this->conflict((int) $cycle['id'], $cycleConflict, $paymentReference);
        }

        foreach ($reservations as $reservation) {
            $this->store->updateReservationStatus($reservation['id'], 'held', 'expired');
        }

        $this->releaseCapacity($reservations);
        $cycleTransitioned = $this->moveCycleToPaymentExpired($cycle);

        $this->auditTransitions(
            $reservations,
            'held',
            'expired',
            'reservation.expired',
            $reason,
            'payment_expired',
            $paymentReference,
        );

        return $this->result(
            (int) $cycle['id'],
            $outcome,
            $paymentReference,
            reservationTransitioned: true,
            cycleTransitioned: $cycleTransitioned,
            capacityReleased: true,
        );
    }

    /**
     * @param  array{id: int, status: string, delivery_window_id: int, owner_user_id: int}  $cycle
     * @param  list<array{
     *     id: int,
     *     subscription_cycle_id: int,
     *     sequence_number: int,
     *     delivery_slot_id: int,
     *     status: string,
     *     hold_expires_at: DateTimeImmutable
     * }>  $reservations
     */
    private function handoffExpired(
        array $cycle,
        array $reservations,
        PaymentCapture $capture,
    ): ReservationLifecycleResult {
        $cycleStatus = (string) $cycle['status'];

        if ($cycleStatus === 'payment_received_pending_scheduling') {
            return $this->result(
                (int) $cycle['id'],
                ReservationLifecycleOutcome::AlreadyPendingScheduling,
                $capture->paymentReference(),
            );
        }

        if ($cycleStatus !== 'payment_expired') {
            return $this->conflict(
                (int) $cycle['id'],
                'expired_reservations_require_payment_expired_cycle',
                $capture->paymentReference(),
            );
        }

        $this->store->updateCycleStatus(
            (int) $cycle['id'],
            'payment_expired',
            'payment_received_pending_scheduling',
        );

        $this->auditTransitions(
            $reservations,
            'expired',
            'expired',
            'reservation.late_payment_pending_scheduling',
            'late_webhook_on_time_capture',
            'payment_received_pending_scheduling',
            $capture->paymentReference(),
        );

        return $this->result(
            (int) $cycle['id'],
            ReservationLifecycleOutcome::LatePaymentPendingScheduling,
            $capture->paymentReference(),
            cycleTransitioned: true,
        );
    }

    /**
     * @param  array{id: int, status: string, delivery_window_id: int, owner_user_id: int}  $cycle
     */
    private function paymentAfterHoldExpiredForExpiredSet(
        array $cycle,
        PaymentCapture $capture,
    ): ReservationLifecycleResult {
        $cycleConflict = $this->expiredCycleConflict((string) $cycle['status']);

        if ($cycleConflict !== null) {
            return $this->conflict((int) $cycle['id'], $cycleConflict, $capture->paymentReference());
        }

        return $this->result(
            (int) $cycle['id'],
            ReservationLifecycleOutcome::PaymentAfterHoldExpired,
            $capture->paymentReference(),
        );
    }

    /**
     * @param  array{id: int, status: string, delivery_window_id: int, owner_user_id: int}  $cycle
     */
    private function alreadyExpired(
        array $cycle,
        ?string $paymentReference = null,
    ): ReservationLifecycleResult {
        $cycleConflict = $this->expiredCycleConflict((string) $cycle['status']);

        if ($cycleConflict !== null) {
            return $this->conflict((int) $cycle['id'], $cycleConflict, $paymentReference);
        }

        return $this->result(
            (int) $cycle['id'],
            ReservationLifecycleOutcome::AlreadyExpired,
            $paymentReference,
        );
    }

    /**
     * @param  array{id: int, status: string, delivery_window_id: int, owner_user_id: int}  $cycle
     */
    private function moveCycleToPaymentExpired(array $cycle): bool
    {
        if ((string) $cycle['status'] === 'payment_expired') {
            return false;
        }

        $this->store->updateCycleStatus((int) $cycle['id'], 'awaiting_payment', 'payment_expired');

        return true;
    }

    /**
     * @param  list<array{
     *     id: int,
     *     subscription_cycle_id: int,
     *     sequence_number: int,
     *     delivery_slot_id: int,
     *     status: string,
     *     hold_expires_at: DateTimeImmutable
     * }>  $reservations
     */
    private function releaseCapacity(array $reservations): void
    {
        $slotIds = array_map(
            fn (array $reservation): int => $reservation['delivery_slot_id'],
            $reservations,
        );
        $slots = $this->store->lockSlots($slotIds);

        if (count($slots) !== 4) {
            throw new RuntimeException('One or more reserved delivery slots no longer exist.');
        }

        foreach ($reservations as $reservation) {
            $this->store->decrementReservedCount($reservation['delivery_slot_id']);
        }
    }

    /**
     * @param  list<array{
     *     id: int,
     *     subscription_cycle_id: int,
     *     sequence_number: int,
     *     delivery_slot_id: int,
     *     status: string,
     *     hold_expires_at: DateTimeImmutable
     * }>  $reservations
     */
    private function auditTransitions(
        array $reservations,
        string $fromStatus,
        string $toStatus,
        string $eventType,
        ?string $reason,
        string $cycleStatusAfter,
        ?string $paymentReference = null,
    ): void {
        foreach ($reservations as $reservation) {
            $oldValues = [
                'status' => $fromStatus,
                'delivery_slot_id' => $reservation['delivery_slot_id'],
                'sequence_number' => $reservation['sequence_number'],
                'hold_expires_at' => $reservation['hold_expires_at']->format(DATE_ATOM),
            ];
            $newValues = [
                'status' => $toStatus,
                'delivery_slot_id' => $reservation['delivery_slot_id'],
                'sequence_number' => $reservation['sequence_number'],
                'hold_expires_at' => $reservation['hold_expires_at']->format(DATE_ATOM),
                'cycle_status' => $cycleStatusAfter,
            ];

            if ($paymentReference !== null) {
                $newValues['payment_reference'] = $paymentReference;
            }

            $this->audit->handle(
                null,
                $reservation['id'],
                self::ACTOR_TYPE,
                null,
                $eventType,
                $oldValues,
                $newValues,
                $reason,
            );
        }
    }

    /**
     * @param  list<array{
     *     id: int,
     *     subscription_cycle_id: int,
     *     sequence_number: int,
     *     delivery_slot_id: int,
     *     status: string,
     *     hold_expires_at: DateTimeImmutable
     * }>  $reservations
     * @return array{status: ReservationSetStatus, reason: ?string}
     */
    private function classify(array $reservations): array
    {
        if (count($reservations) !== 4) {
            return [
                'status' => ReservationSetStatus::Incomplete,
                'reason' => 'reservation_set_requires_four_rows',
            ];
        }

        $sequences = array_map(
            fn (array $reservation): int => $reservation['sequence_number'],
            $reservations,
        );
        sort($sequences);

        if ($sequences !== [1, 2, 3, 4]) {
            return [
                'status' => ReservationSetStatus::Incomplete,
                'reason' => 'reservation_set_requires_sequences_1_to_4',
            ];
        }

        $slotIds = array_unique(array_map(
            fn (array $reservation): int => $reservation['delivery_slot_id'],
            $reservations,
        ));

        if (count($slotIds) !== 4) {
            return [
                'status' => ReservationSetStatus::Incomplete,
                'reason' => 'reservation_set_requires_unique_slots',
            ];
        }

        $statuses = array_unique(array_map(
            fn (array $reservation): string => $reservation['status'],
            $reservations,
        ));

        if (count($statuses) !== 1) {
            return [
                'status' => ReservationSetStatus::Inconsistent,
                'reason' => 'reservation_set_has_mixed_statuses',
            ];
        }

        $expiries = array_unique(array_map(
            fn (array $reservation): string => $reservation['hold_expires_at']->format('Y-m-d H:i:s'),
            $reservations,
        ));

        if (count($expiries) !== 1) {
            return [
                'status' => ReservationSetStatus::Inconsistent,
                'reason' => 'reservation_set_has_mixed_expiry_timestamps',
            ];
        }

        $status = ReservationSetStatus::tryFrom($statuses[0]);

        if ($status === null || in_array($status, [
            ReservationSetStatus::Incomplete,
            ReservationSetStatus::Inconsistent,
        ], true)) {
            return [
                'status' => ReservationSetStatus::Inconsistent,
                'reason' => 'reservation_set_has_unknown_status',
            ];
        }

        return ['status' => $status, 'reason' => null];
    }

    /**
     * @param  list<array{
     *     id: int,
     *     subscription_cycle_id: int,
     *     sequence_number: int,
     *     delivery_slot_id: int,
     *     status: string,
     *     hold_expires_at: string
     * }>  $reservations
     * @return list<array{
     *     id: int,
     *     subscription_cycle_id: int,
     *     sequence_number: int,
     *     delivery_slot_id: int,
     *     status: string,
     *     hold_expires_at: DateTimeImmutable
     * }>
     */
    private function normaliseReservations(array $reservations): array
    {
        return array_map(function (array $reservation): array {
            $holdExpiresAt = DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i:s',
                $reservation['hold_expires_at'],
                new DateTimeZone('UTC'),
            );

            if ($holdExpiresAt === false) {
                throw new RuntimeException('Reservation hold expiry is invalid.');
            }

            return [
                'id' => $reservation['id'],
                'subscription_cycle_id' => $reservation['subscription_cycle_id'],
                'sequence_number' => $reservation['sequence_number'],
                'delivery_slot_id' => $reservation['delivery_slot_id'],
                'status' => $reservation['status'],
                'hold_expires_at' => $holdExpiresAt,
            ];
        }, $reservations);
    }

    private function heldCycleConflict(string $cycleStatus): ?string
    {
        if (in_array($cycleStatus, ['awaiting_payment', 'payment_expired'], true)) {
            return null;
        }

        return "unexpected_cycle_status:{$cycleStatus}";
    }

    private function expiredCycleConflict(string $cycleStatus): ?string
    {
        if ($cycleStatus === 'awaiting_payment') {
            return 'expired_reservations_with_awaiting_payment_cycle';
        }

        if (in_array($cycleStatus, [
            'payment_expired',
            'payment_received_pending_scheduling',
        ], true)) {
            return null;
        }

        return "unexpected_cycle_status:{$cycleStatus}";
    }

    private function result(
        int $cycleId,
        ReservationLifecycleOutcome $outcome,
        ?string $paymentReference = null,
        bool $reservationTransitioned = false,
        bool $cycleTransitioned = false,
        bool $capacityReleased = false,
    ): ReservationLifecycleResult {
        return new ReservationLifecycleResult(
            $cycleId,
            $outcome,
            $reservationTransitioned,
            $cycleTransitioned,
            $capacityReleased,
            $paymentReference,
        );
    }

    private function conflict(
        int $cycleId,
        ?string $reason,
        ?string $paymentReference = null,
    ): ReservationLifecycleResult {
        return new ReservationLifecycleResult(
            $cycleId,
            ReservationLifecycleOutcome::IntegrityConflict,
            false,
            false,
            false,
            $paymentReference,
            $reason,
        );
    }
}

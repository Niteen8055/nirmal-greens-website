<?php

namespace App\Domain\Fulfilment\Application;

use App\Domain\Fulfilment\Application\Contracts\DeliverySlotReservationStore;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;

final class ReserveDeliverySlots
{
    private const HOLD_MINUTES = 15;

    private const BUSINESS_TIMEZONE = 'Asia/Kolkata';

    public function __construct(
        private readonly DeliverySlotReservationStore $store,
        private readonly RecordDeliveryAudit $audit,
    ) {}

    /**
     * @param  list<int>  $deliverySlotIds
     * @return list<int> Reservation IDs in delivery sequence order.
     */
    public function handle(
        int $subscriptionCycleId,
        int $customerUserId,
        array $deliverySlotIds,
        ?DateTimeImmutable $now = null,
    ): array {
        $now = ($now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('UTC'));
        $holdExpiresAt = $now->modify('+'.self::HOLD_MINUTES.' minutes');

        $this->validateSlotIds($deliverySlotIds);

        return $this->store->transaction(function () use (
            $subscriptionCycleId,
            $customerUserId,
            $deliverySlotIds,
            $holdExpiresAt,
        ): array {
            $cycle = $this->store->lockCycleWithSubscriptionOwner($subscriptionCycleId);

            if ($cycle === null) {
                throw new InvalidArgumentException('Subscription cycle not found.');
            }

            if ((int) $cycle['owner_user_id'] !== $customerUserId) {
                throw new RuntimeException('Subscription cycle does not belong to this customer.');
            }

            if ($cycle['status'] !== 'awaiting_payment') {
                throw new RuntimeException('Subscription cycle is not awaiting payment.');
            }

            if ($this->store->existingReservationCount($subscriptionCycleId) > 0) {
                throw new RuntimeException('Checkout reservations already exist for this subscription cycle.');
            }

            $sequences = $this->store->cycleVarietySequences($subscriptionCycleId);

            if ($sequences !== [1, 2, 3, 4]) {
                throw new InvalidArgumentException('Subscription cycle must contain variety sequences 1, 2, 3 and 4.');
            }

            $slots = $this->store->lockSlots($deliverySlotIds);

            if (count($slots) !== 4) {
                throw new InvalidArgumentException('One or more delivery slots do not exist.');
            }

            $windowId = (int) $cycle['delivery_window_id'];

            if (! $this->store->windowIsActive($windowId)) {
                throw new RuntimeException('The selected delivery window is inactive.');
            }

            foreach ($slots as $slot) {
                if ((int) $slot['delivery_window_id'] !== $windowId) {
                    throw new InvalidArgumentException('Every delivery slot must use the cycle delivery window.');
                }

                if ((int) $slot['reserved_count'] >= (int) $slot['capacity']) {
                    throw new RuntimeException('One or more delivery slots are unavailable.');
                }
            }

            usort($slots, fn (array $left, array $right): int => [
                $left['delivery_date'],
                $left['id'],
            ] <=> [
                $right['delivery_date'],
                $right['id'],
            ]);

            $this->validateWeeklySpacing($slots);

            foreach ($slots as $slot) {
                $this->store->incrementReservedCount((int) $slot['id']);
            }

            $reservationIds = [];

            foreach ($slots as $index => $slot) {
                $sequenceNumber = $index + 1;
                $reservationId = $this->store->createHeldReservation(
                    $subscriptionCycleId,
                    $sequenceNumber,
                    (int) $slot['id'],
                    $holdExpiresAt,
                );

                $reservationIds[] = $reservationId;

                $this->audit->handle(
                    null,
                    $reservationId,
                    'customer',
                    $customerUserId,
                    'reservation.held',
                    null,
                    [
                        'status' => 'held',
                        'delivery_slot_id' => (int) $slot['id'],
                        'sequence_number' => $sequenceNumber,
                        'hold_expires_at' => $holdExpiresAt->format(DATE_ATOM),
                    ],
                );
            }

            return $reservationIds;
        });
    }

    /**
     * @param  list<int>  $deliverySlotIds
     */
    private function validateSlotIds(array $deliverySlotIds): void
    {
        if (count($deliverySlotIds) !== 4) {
            throw new InvalidArgumentException('Exactly four delivery slots are required.');
        }

        foreach ($deliverySlotIds as $slotId) {
            if (! is_int($slotId) || $slotId <= 0) {
                throw new InvalidArgumentException('Delivery slot IDs must be positive integers.');
            }
        }

        if (count(array_unique($deliverySlotIds)) !== 4) {
            throw new InvalidArgumentException('Delivery slot IDs must be unique.');
        }
    }

    /**
     * @param  list<array{id: int, delivery_date: string, delivery_window_id: int, capacity: int, reserved_count: int}>  $slots
     */
    private function validateWeeklySpacing(array $slots): void
    {
        $firstDate = $this->parseBusinessDate($slots[0]['delivery_date']);

        foreach ($slots as $index => $slot) {
            $expected = $firstDate->modify('+'.(7 * $index).' days')->format('Y-m-d');

            if ($slot['delivery_date'] !== $expected) {
                throw new InvalidArgumentException('Delivery slots must be spaced exactly seven days apart.');
            }
        }
    }

    private function parseBusinessDate(string $date): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $date,
            new DateTimeZone(self::BUSINESS_TIMEZONE),
        );

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('Delivery slot date is invalid.');
        }

        return $parsed;
    }
}

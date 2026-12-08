<?php

namespace App\Domain\Fulfilment\Application\Contracts;

use DateTimeImmutable;

interface DeliverySlotReservationStore
{
    public function transaction(callable $callback): mixed;

    /**
     * @return array{id: int, subscription_id: int, status: string, delivery_window_id: int}|null
     */
    public function lockCycle(int $cycleId): ?array;

    public function lockSubscriptionOwner(int $subscriptionId): ?int;

    /**
     * Locks the subscription before the cycle, then revalidates the parent relationship.
     *
     * @return array{id: int, subscription_id: int, status: string, delivery_window_id: int, owner_user_id: int}|null
     */
    public function lockCycleWithSubscriptionOwner(int $cycleId): ?array;

    public function existingReservationCount(int $cycleId): int;

    /**
     * @return list<int>
     */
    public function cycleVarietySequences(int $cycleId): array;

    /**
     * @param  list<int>  $slotIds
     * @return list<array{id: int, delivery_date: string, delivery_window_id: int, capacity: int, reserved_count: int}>
     */
    public function lockSlots(array $slotIds): array;

    public function windowIsActive(int $windowId): bool;

    public function incrementReservedCount(int $slotId): void;

    public function createHeldReservation(
        int $cycleId,
        int $sequenceNumber,
        int $slotId,
        DateTimeImmutable $holdExpiresAt,
    ): int;

    /**
     * @return list<array{
     *     id: int,
     *     subscription_cycle_id: int,
     *     sequence_number: int,
     *     delivery_slot_id: int,
     *     status: string,
     *     hold_expires_at: string
     * }>
     */
    public function lockReservationsForCycle(int $cycleId): array;

    /**
     * @return list<array{cycle_id: int, cursor_id: int}>
     */
    public function overdueHeldCycleCandidates(
        DateTimeImmutable $nowUtc,
        int $afterReservationId,
        int $limit,
    ): array;

    public function updateReservationStatus(
        int $reservationId,
        string $expectedStatus,
        string $newStatus,
    ): void;

    public function decrementReservedCount(int $slotId): void;

    public function updateCycleStatus(
        int $cycleId,
        string $expectedStatus,
        string $newStatus,
    ): void;
}

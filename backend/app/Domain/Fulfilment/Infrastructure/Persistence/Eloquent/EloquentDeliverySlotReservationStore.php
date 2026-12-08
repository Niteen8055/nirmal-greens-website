<?php

namespace App\Domain\Fulfilment\Infrastructure\Persistence\Eloquent;

use App\Domain\Fulfilment\Application\Contracts\DeliverySlotReservationStore;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class EloquentDeliverySlotReservationStore implements DeliverySlotReservationStore
{
    public function transaction(callable $callback): mixed
    {
        return DB::transaction($callback);
    }

    public function lockCycle(int $cycleId): ?array
    {
        $cycle = DB::table('subscription_cycles')
            ->where('id', $cycleId)
            ->lockForUpdate()
            ->first([
                'id',
                'subscription_id',
                'status',
                'delivery_window_id',
            ]);

        return $cycle === null ? null : (array) $cycle;
    }

    public function lockSubscriptionOwner(int $subscriptionId): ?int
    {
        $subscription = DB::table('subscriptions')
            ->where('id', $subscriptionId)
            ->lockForUpdate()
            ->first(['user_id']);

        return $subscription === null ? null : (int) $subscription->user_id;
    }

    public function lockCycleWithSubscriptionOwner(int $cycleId): ?array
    {
        $subscriptionId = DB::table('subscription_cycles')
            ->where('id', $cycleId)
            ->value('subscription_id');

        if ($subscriptionId === null) {
            return null;
        }

        $ownerUserId = DB::table('subscriptions')
            ->where('id', $subscriptionId)
            ->lockForUpdate()
            ->value('user_id');

        if ($ownerUserId === null) {
            return null;
        }

        $cycle = DB::table('subscription_cycles')
            ->where('id', $cycleId)
            ->lockForUpdate()
            ->first(['id', 'subscription_id', 'status', 'delivery_window_id']);

        if ($cycle === null) {
            return null;
        }

        if ((int) $cycle->subscription_id !== (int) $subscriptionId) {
            throw new RuntimeException('Subscription cycle parent relationship changed while locking.');
        }

        return [
            'id' => (int) $cycle->id,
            'subscription_id' => (int) $cycle->subscription_id,
            'status' => $cycle->status,
            'delivery_window_id' => (int) $cycle->delivery_window_id,
            'owner_user_id' => (int) $ownerUserId,
        ];
    }

    public function existingReservationCount(int $cycleId): int
    {
        return DB::table('delivery_slot_reservations')
            ->where('subscription_cycle_id', $cycleId)
            ->count();
    }

    public function cycleVarietySequences(int $cycleId): array
    {
        return DB::table('subscription_cycle_varieties')
            ->where('subscription_cycle_id', $cycleId)
            ->orderBy('sort_order')
            ->pluck('sort_order')
            ->map(fn (mixed $sequence): int => (int) $sequence)
            ->all();
    }

    public function lockSlots(array $slotIds): array
    {
        $orderedIds = $slotIds;
        sort($orderedIds);

        $slots = [];

        foreach ($orderedIds as $slotId) {
            $slot = DB::table('delivery_slots')
                ->where('id', $slotId)
                ->lockForUpdate()
                ->first([
                    'id',
                    'delivery_date',
                    'delivery_window_id',
                    'capacity',
                    'reserved_count',
                ]);

            if ($slot !== null) {
                $slots[] = (array) $slot;
            }
        }

        return $slots;
    }

    public function windowIsActive(int $windowId): bool
    {
        return DB::table('delivery_windows')
            ->where('id', $windowId)
            ->where('is_active', true)
            ->exists();
    }

    public function incrementReservedCount(int $slotId): void
    {
        DB::table('delivery_slots')
            ->where('id', $slotId)
            ->increment('reserved_count');
    }

    public function createHeldReservation(
        int $cycleId,
        int $sequenceNumber,
        int $slotId,
        DateTimeImmutable $holdExpiresAt,
    ): int {
        return (int) DB::table('delivery_slot_reservations')->insertGetId([
            'subscription_cycle_id' => $cycleId,
            'sequence_number' => $sequenceNumber,
            'delivery_slot_id' => $slotId,
            'status' => 'held',
            'hold_expires_at' => $holdExpiresAt
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d H:i:s'),
        ]);
    }

    public function lockReservationsForCycle(int $cycleId): array
    {
        return DB::table('delivery_slot_reservations')
            ->where('subscription_cycle_id', $cycleId)
            ->orderBy('id')
            ->lockForUpdate()
            ->get([
                'id',
                'subscription_cycle_id',
                'sequence_number',
                'delivery_slot_id',
                'status',
                'hold_expires_at',
            ])
            ->map(fn (object $reservation): array => [
                'id' => (int) $reservation->id,
                'subscription_cycle_id' => (int) $reservation->subscription_cycle_id,
                'sequence_number' => (int) $reservation->sequence_number,
                'delivery_slot_id' => (int) $reservation->delivery_slot_id,
                'status' => (string) $reservation->status,
                'hold_expires_at' => (string) $reservation->hold_expires_at,
            ])
            ->all();
    }

    public function overdueHeldCycleCandidates(
        DateTimeImmutable $nowUtc,
        int $afterReservationId,
        int $limit,
    ): array {
        return DB::table('delivery_slot_reservations')
            ->select('subscription_cycle_id')
            ->selectRaw('MIN(id) AS cursor_id')
            ->where('status', 'held')
            ->where('hold_expires_at', '<=', $nowUtc
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d H:i:s'))
            ->groupBy('subscription_cycle_id')
            ->havingRaw('MIN(id) > ?', [$afterReservationId])
            ->orderByRaw('MIN(id)')
            ->limit($limit)
            ->get()
            ->map(fn (object $candidate): array => [
                'cycle_id' => (int) $candidate->subscription_cycle_id,
                'cursor_id' => (int) $candidate->cursor_id,
            ])
            ->all();
    }

    public function updateReservationStatus(
        int $reservationId,
        string $expectedStatus,
        string $newStatus,
    ): void {
        $updated = DB::table('delivery_slot_reservations')
            ->where('id', $reservationId)
            ->where('status', $expectedStatus)
            ->update([
                'status' => $newStatus,
                'updated_at' => now(),
            ]);

        if ($updated !== 1) {
            throw new RuntimeException(
                "Reservation [{$reservationId}] was not in expected status [{$expectedStatus}].",
            );
        }
    }

    public function decrementReservedCount(int $slotId): void
    {
        $updated = DB::table('delivery_slots')
            ->where('id', $slotId)
            ->where('reserved_count', '>', 0)
            ->decrement('reserved_count');

        if ($updated !== 1) {
            throw new RuntimeException(
                "Delivery slot [{$slotId}] capacity could not be released exactly once.",
            );
        }
    }

    public function updateCycleStatus(
        int $cycleId,
        string $expectedStatus,
        string $newStatus,
    ): void {
        $updated = DB::table('subscription_cycles')
            ->where('id', $cycleId)
            ->where('status', $expectedStatus)
            ->update([
                'status' => $newStatus,
                'updated_at' => now(),
            ]);

        if ($updated !== 1) {
            throw new RuntimeException(
                "Subscription cycle [{$cycleId}] was not in expected status [{$expectedStatus}].",
            );
        }
    }
}

<?php

namespace App\Domain\Fulfilment\Infrastructure\Persistence\Eloquent;

use App\Domain\Fulfilment\Application\Contracts\DeliveryAuditWriter;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class EloquentDeliveryAuditWriter implements DeliveryAuditWriter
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
        if ($deliveryId !== null && $deliverySlotReservationId !== null) {
            $matchingReservationId = DB::table('deliveries')
                ->where('id', $deliveryId)
                ->value('delivery_slot_reservation_id');

            if ($matchingReservationId === null || (int) $matchingReservationId !== $deliverySlotReservationId) {
                throw new InvalidArgumentException('Delivery and slot reservation references do not match.');
            }
        }

        DeliveryAudit::create([
            'delivery_id' => $deliveryId,
            'delivery_slot_reservation_id' => $deliverySlotReservationId,
            'actor_type' => $actorType,
            'actor_user_id' => $actorUserId,
            'event_type' => $eventType,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'reason' => $reason,
        ]);
    }
}

<?php

namespace App\Domain\Fulfilment\Application\Contracts;

interface DeliveryAuditWriter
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
    ): void;
}

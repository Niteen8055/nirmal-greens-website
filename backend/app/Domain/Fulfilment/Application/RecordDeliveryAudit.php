<?php

namespace App\Domain\Fulfilment\Application;

use App\Domain\Fulfilment\Application\Contracts\DeliveryAuditWriter;
use InvalidArgumentException;

final class RecordDeliveryAudit
{
    private const ACTOR_TYPES = ['admin', 'delivery_person', 'customer', 'system'];

    public function __construct(private readonly DeliveryAuditWriter $writer) {}

    /**
     * Must run inside the caller's transaction. This handler never commits.
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function handle(
        ?int $deliveryId,
        ?int $deliverySlotReservationId,
        string $actorType,
        ?int $actorUserId,
        string $eventType,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $reason = null,
    ): void {
        if (! in_array($actorType, self::ACTOR_TYPES, true)) {
            throw new InvalidArgumentException("Unsupported audit actor type [{$actorType}].");
        }

        if ($actorType === 'system' && $actorUserId !== null) {
            throw new InvalidArgumentException('System audit events must not have an actor user.');
        }

        if ($actorType !== 'system' && $actorUserId === null) {
            throw new InvalidArgumentException("Audit actor type [{$actorType}] requires an actor user.");
        }

        if ($deliveryId === null && $deliverySlotReservationId === null) {
            throw new InvalidArgumentException('An audit event requires a delivery or slot reservation reference.');
        }

        $eventType = trim($eventType);

        if ($eventType === '' || mb_strlen($eventType) > 50) {
            throw new InvalidArgumentException('Audit event type must be between 1 and 50 characters.');
        }

        if ($reason !== null && mb_strlen($reason) > 255) {
            throw new InvalidArgumentException('Audit reason must not exceed 255 characters.');
        }

        $this->writer->write(
            $deliveryId,
            $deliverySlotReservationId,
            $actorType,
            $actorUserId,
            $eventType,
            $oldValues,
            $newValues,
            $reason,
        );
    }
}

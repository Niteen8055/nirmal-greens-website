<?php

namespace App\Domain\Fulfilment\Application;

final readonly class ReservationLifecycleResult
{
    public function __construct(
        public int $cycleId,
        public ReservationLifecycleOutcome $outcome,
        public bool $reservationTransitioned,
        public bool $cycleTransitioned,
        public bool $capacityReleased,
        public ?string $paymentReference,
        public ?string $conflictReason = null,
    ) {}
}

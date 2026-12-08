<?php

namespace App\Domain\Fulfilment\Application;

use App\Domain\Fulfilment\Application\Contracts\DeliverySlotReservationStore;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ExpireOverdueDeliverySlotReservations
{
    private const BATCH_SIZE = 100;

    public function __construct(
        private readonly DeliverySlotReservationStore $store,
        private readonly DeliverySlotReservationLifecycle $lifecycle,
    ) {}

    /**
     * @return array{
     *     processed: int,
     *     expired: list<int>,
     *     failed: list<array{cycle_id: int, reason: string}>
     * }
     */
    public function handle(?DateTimeImmutable $nowUtc = null): array
    {
        $nowUtc = ($nowUtc ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('UTC'));
        $cursorId = 0;
        $processed = 0;
        $expired = [];
        $failed = [];

        while (true) {
            $candidates = $this->store->overdueHeldCycleCandidates(
                $nowUtc,
                $cursorId,
                self::BATCH_SIZE,
            );

            if ($candidates === []) {
                break;
            }

            foreach ($candidates as $candidate) {
                $cursorId = $candidate['cursor_id'];
                $processed++;

                try {
                    $result = $this->lifecycle->expire($candidate['cycle_id'], $nowUtc);
                } catch (Throwable $exception) {
                    $reason = $exception->getMessage();
                    $failed[] = ['cycle_id' => $candidate['cycle_id'], 'reason' => $reason];

                    Log::error('delivery-slot-reservation-expiry.cycle-failed', [
                        'subscription_cycle_id' => $candidate['cycle_id'],
                        'reason' => $reason,
                        'exception_class' => $exception::class,
                    ]);

                    continue;
                }

                if ($result->outcome === ReservationLifecycleOutcome::IntegrityConflict) {
                    $reason = $result->conflictReason ?? 'integrity_conflict';
                    $failed[] = ['cycle_id' => $candidate['cycle_id'], 'reason' => $reason];

                    Log::error('delivery-slot-reservation-expiry.cycle-failed', [
                        'subscription_cycle_id' => $candidate['cycle_id'],
                        'reason' => $reason,
                        'exception_class' => null,
                    ]);

                    continue;
                }

                $expired[] = $candidate['cycle_id'];
            }
        }

        return [
            'processed' => $processed,
            'expired' => $expired,
            'failed' => $failed,
        ];
    }
}

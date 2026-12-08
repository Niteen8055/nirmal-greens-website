<?php

namespace Tests\Feature\Fulfilment;

use App\Domain\Fulfilment\Application\DeliverySlotReservationLifecycle;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fulfilment\Concerns\CreatesReservationLifecycleContext;
use Tests\TestCase;
use Throwable;

class ConcurrentReservationReleaseAndExpiryTest extends TestCase
{
    use CreatesReservationLifecycleContext;
    use DatabaseMigrations;

    public function test_release_and_expiry_race_performs_one_transition_without_mixed_state(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations(
            $context['cycle']->id,
            $context['slot_ids'],
            holdExpiresAt: (new DateTimeImmutable('now', new DateTimeZone('UTC')))
                ->modify('-1 hour'),
        );

        $workspace = sys_get_temp_dir().'/nirmal-greens-lifecycle-'.bin2hex(random_bytes(8));
        mkdir($workspace);

        $startFile = $workspace.'/start';
        $resultFiles = [
            $workspace.'/release.json',
            $workspace.'/expire.json',
        ];

        $children = [];

        try {
            foreach ([
                ['release', $resultFiles[0]],
                ['expire', $resultFiles[1]],
            ] as [$operation, $resultFile]) {
                $pid = pcntl_fork();

                if ($pid === 0) {
                    try {
                        DB::purge();
                        DB::reconnect();
                        DB::statement('SET SESSION innodb_lock_wait_timeout = 5');

                        while (! is_file($startFile)) {
                            usleep(1_000);
                        }

                        $lifecycle = app(DeliverySlotReservationLifecycle::class);

                        $result = $operation === 'release'
                            ? $lifecycle->release($context['cycle']->id, 'payment-failed', 'payment_failed')
                            : $lifecycle->expire(
                                $context['cycle']->id,
                                new DateTimeImmutable('now', new DateTimeZone('UTC')),
                            );

                        file_put_contents($resultFile, json_encode([
                            'ok' => true,
                            'operation' => $operation,
                            'outcome' => $result->outcome->value,
                            'reservation_transitioned' => $result->reservationTransitioned,
                            'cycle_transitioned' => $result->cycleTransitioned,
                            'capacity_released' => $result->capacityReleased,
                        ]));

                        exit(0);
                    } catch (Throwable $exception) {
                        file_put_contents($resultFile, json_encode([
                            'ok' => false,
                            'operation' => $operation,
                            'error' => $exception->getMessage(),
                        ]));

                        exit(1);
                    }
                }

                $children[] = $pid;
            }

            file_put_contents($startFile, 'go');

            foreach ($children as $pid) {
                pcntl_waitpid($pid, $status);
            }

            $results = array_map(
                fn (string $file): array => json_decode((string) file_get_contents($file), true),
                $resultFiles,
            );

            foreach ($results as $result) {
                $this->assertTrue($result['ok'], (string) ($result['error'] ?? ''));
            }

            $transitioned = array_values(array_filter(
                $results,
                fn (array $result): bool => $result['reservation_transitioned'] === true,
            ));
            $noOps = array_values(array_filter(
                $results,
                fn (array $result): bool => $result['reservation_transitioned'] === false,
            ));

            $this->assertCount(1, $transitioned);
            $this->assertCount(1, $noOps);
            $this->assertContains($transitioned[0]['outcome'], ['released', 'expired']);
            $this->assertContains($noOps[0]['outcome'], ['already_released', 'already_expired']);

            $statuses = array_values(array_unique($this->reservationStatuses($context['cycle']->id)));

            $this->assertCount(1, $statuses);
            $this->assertContains($statuses[0], ['released', 'expired']);
            $this->assertSame('payment_expired', $this->cycleStatus($context['cycle']->id));
            $this->assertSame([0, 0, 0, 0], $this->reservedCounts($context['slot_ids']));
            $this->assertSame(4, DB::table('delivery_audits')->count());

            $eventTypes = DB::table('delivery_audits')
                ->pluck('event_type')
                ->unique()
                ->values()
                ->all();

            $this->assertCount(1, $eventTypes);
            $this->assertContains($eventTypes[0], ['reservation.released', 'reservation.expired']);
        } finally {
            foreach (glob($workspace.'/*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($workspace);
        }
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
     * @param  list<int>  $slotIds
     * @return list<int>
     */
    private function reservedCounts(array $slotIds): array
    {
        return DB::table('delivery_slots')
            ->whereIn('id', $slotIds)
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
}

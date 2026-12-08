<?php

namespace Tests\Feature\Fulfilment;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Fulfilment\Concerns\CreatesReservationLifecycleContext;
use Tests\TestCase;

class ExpireOverdueSlotReservationsCommandTest extends TestCase
{
    use CreatesReservationLifecycleContext;
    use LazilyRefreshDatabase;

    public function test_command_expires_overdue_cycles_and_returns_success(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations(
            $context['cycle']->id,
            $context['slot_ids'],
            holdExpiresAt: $this->hoursAgo(1),
        );

        $this->artisan('reservations:expire-overdue')
            ->assertExitCode(Command::SUCCESS);

        $this->assertSame(
            ['expired', 'expired', 'expired', 'expired'],
            $this->reservationStatuses($context['cycle']->id),
        );
        $this->assertSame([0, 0, 0, 0], $this->reservedCounts($context['slot_ids']));
        $this->assertSame('payment_expired', $this->cycleStatus($context['cycle']->id));
        $this->assertSame(4, DB::table('delivery_audits')->count());
    }

    public function test_command_does_not_process_a_future_hold(): void
    {
        $context = $this->lifecycleContext();
        $this->insertReservations(
            $context['cycle']->id,
            $context['slot_ids'],
            holdExpiresAt: $this->hoursFromNow(24),
        );

        $this->artisan('reservations:expire-overdue')
            ->assertExitCode(Command::SUCCESS);

        $this->assertSame(
            ['held', 'held', 'held', 'held'],
            $this->reservationStatuses($context['cycle']->id),
        );
        $this->assertSame([1, 1, 1, 1], $this->reservedCounts($context['slot_ids']));
        $this->assertSame('awaiting_payment', $this->cycleStatus($context['cycle']->id));
        $this->assertSame(0, DB::table('delivery_audits')->count());
    }

    public function test_command_continues_after_failure_logs_cycle_and_returns_failure(): void
    {
        Log::spy();

        $expiredContext = $this->lifecycleContext();
        $this->insertReservations(
            $expiredContext['cycle']->id,
            $expiredContext['slot_ids'],
            holdExpiresAt: $this->hoursAgo(1),
        );

        $invalidContext = $this->lifecycleContext();
        $this->insertReservations(
            $invalidContext['cycle']->id,
            $invalidContext['slot_ids'],
            holdExpiresAt: $this->hoursAgo(1),
            count: 3,
        );

        $this->artisan('reservations:expire-overdue')
            ->assertExitCode(Command::FAILURE);

        $this->assertSame(
            ['expired', 'expired', 'expired', 'expired'],
            $this->reservationStatuses($expiredContext['cycle']->id),
        );
        $this->assertSame(
            ['held', 'held', 'held'],
            $this->reservationStatuses($invalidContext['cycle']->id),
        );
        $this->assertSame([0, 0, 0, 0], $this->reservedCounts($expiredContext['slot_ids']));
        $this->assertSame([1, 1, 1, 0], $this->reservedCounts($invalidContext['slot_ids']));
        $this->assertSame('payment_expired', $this->cycleStatus($expiredContext['cycle']->id));
        $this->assertSame('awaiting_payment', $this->cycleStatus($invalidContext['cycle']->id));

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn (string $message, array $context): bool => $message === 'delivery-slot-reservation-expiry.cycle-failed'
                && $context['subscription_cycle_id'] === $invalidContext['cycle']->id
                && $context['reason'] === 'reservation_set_requires_four_rows');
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

    private function hoursAgo(int $hours): DateTimeImmutable
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify("-{$hours} hours");
    }

    private function hoursFromNow(int $hours): DateTimeImmutable
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify("+{$hours} hours");
    }
}

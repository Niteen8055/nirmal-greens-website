<?php

namespace Tests\Feature\Fulfilment;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\Microgreen;
use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\SubscriptionPlan;
use App\Domain\Scheduling\Infrastructure\Persistence\Eloquent\DeliverySlot;
use App\Domain\Scheduling\Infrastructure\Persistence\Eloquent\DeliveryWindow;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\Subscription;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\SubscriptionCycle;
use App\Domain\Subscription\Infrastructure\Persistence\Eloquent\SubscriptionCycleVariety;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DeliverySlotReservationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_table_columns_and_nullability(): void
    {
        $this->assertTrue(Schema::hasTable('delivery_slot_reservations'));

        $columns = collect(Schema::getColumns('delivery_slot_reservations'))->keyBy('name');

        foreach (['subscription_cycle_id', 'sequence_number', 'delivery_slot_id', 'status', 'hold_expires_at'] as $name) {
            $this->assertArrayHasKey($name, $columns);
            $this->assertFalse($columns[$name]['nullable'], "{$name} must not be nullable");
        }

        $this->assertNull($columns['status']['default']);
        $this->assertTrue($columns['created_at']['nullable']);
        $this->assertTrue($columns['updated_at']['nullable']);
    }

    public function test_unique_constraints_exist(): void
    {
        $indexes = collect(Schema::getIndexes('delivery_slot_reservations'));

        $cycleSequence = $indexes->firstWhere('name', 'delivery_slot_reservations_cycle_sequence_unique');
        $this->assertNotNull($cycleSequence);
        $this->assertTrue($cycleSequence['unique']);
        $this->assertSame(['subscription_cycle_id', 'sequence_number'], $cycleSequence['columns']);

        $idCycleSequence = $indexes->firstWhere('name', 'delivery_slot_reservations_id_cycle_sequence_unique');
        $this->assertNotNull($idCycleSequence);
        $this->assertTrue($idCycleSequence['unique']);
        $this->assertSame(['id', 'subscription_cycle_id', 'sequence_number'], $idCycleSequence['columns']);

        $cycleSlot = $indexes->firstWhere('name', 'delivery_slot_reservations_cycle_slot_unique');
        $this->assertNotNull($cycleSlot);
        $this->assertTrue($cycleSlot['unique']);
        $this->assertSame(['subscription_cycle_id', 'delivery_slot_id'], $cycleSlot['columns']);

        $this->assertNotNull($indexes->firstWhere('name', 'delivery_slot_reservations_delivery_slot_id_index'));
    }

    public function test_foreign_keys_are_restrict_and_composite(): void
    {
        $foreignKeys = collect(Schema::getForeignKeys('delivery_slot_reservations'));

        $cycle = $foreignKeys->first(fn (array $key): bool => $key['columns'] === ['subscription_cycle_id']);
        $this->assertSame('subscription_cycles', $cycle['foreign_table']);
        $this->assertSame('restrict', $cycle['on_delete']);

        $slot = $foreignKeys->first(fn (array $key): bool => $key['columns'] === ['delivery_slot_id']);
        $this->assertSame('delivery_slots', $slot['foreign_table']);
        $this->assertSame('restrict', $slot['on_delete']);

        $variety = $foreignKeys->first(
            fn (array $key): bool => $key['columns'] === ['subscription_cycle_id', 'sequence_number'],
        );
        $this->assertSame('subscription_cycle_varieties', $variety['foreign_table']);
        $this->assertSame(['subscription_cycle_id', 'sort_order'], $variety['foreign_columns']);
        $this->assertSame('restrict', $variety['on_delete']);
    }

    public function test_valid_sequence_range_is_accepted(): void
    {
        [$cycle, $slot] = $this->context();
        $secondSlot = $this->slot($slot->delivery_window_id, '2026-12-17');
        $this->variety($cycle, 1);
        $this->variety($cycle, 4);

        $this->reservation($cycle, $slot, 1);
        $this->reservation($cycle, $secondSlot, 4);

        $this->assertSame(2, DB::table('delivery_slot_reservations')->count());
    }

    public function test_invalid_sequence_numbers_are_rejected(): void
    {
        [$cycle, $slot] = $this->context();
        $this->variety($cycle, 0);
        $this->variety($cycle, 5);

        foreach ([0, 5] as $sequence) {
            try {
                $this->reservation($cycle, $slot, $sequence);
                $this->fail("Expected sequence {$sequence} rejection");
            } catch (QueryException $exception) {
                $this->assertStringContainsString(
                    'delivery_slot_reservations_sequence_number_check',
                    $exception->getMessage(),
                );
            }
        }
    }

    public function test_all_statuses_are_accepted(): void
    {
        [$cycle, $slot] = $this->context();
        $slots = [
            $slot,
            $this->slot($slot->delivery_window_id, '2026-12-17'),
            $this->slot($slot->delivery_window_id, '2026-12-24'),
            $this->slot($slot->delivery_window_id, '2026-12-31'),
        ];

        foreach (['held', 'confirmed', 'expired', 'released'] as $index => $status) {
            $sequence = $index + 1;
            $this->variety($cycle, $sequence);
            $this->reservation($cycle, $slots[$index], $sequence, $status);
        }

        $this->assertSame(4, DB::table('delivery_slot_reservations')->count());
    }

    public function test_duplicate_cycle_slot_is_rejected(): void
    {
        [$cycle, $slot] = $this->context();
        $this->variety($cycle, 1);
        $this->variety($cycle, 2);
        $this->reservation($cycle, $slot, 1);

        $this->expectException(QueryException::class);

        $this->reservation($cycle, $slot, 2);
    }

    public function test_invalid_status_is_rejected(): void
    {
        [$cycle, $slot] = $this->context();
        $this->variety($cycle, 1);

        $this->expectException(QueryException::class);

        $this->reservation($cycle, $slot, 1, 'pending');
    }

    public function test_foreign_keys_reject_invalid_references(): void
    {
        [$cycle, $slot] = $this->context();
        $this->variety($cycle, 1);

        foreach ([
            ['subscription_cycle_id' => 999999],
            ['delivery_slot_id' => 999999],
        ] as $override) {
            try {
                DB::table('delivery_slot_reservations')->insert([
                    'subscription_cycle_id' => $cycle->id,
                    'sequence_number' => 1,
                    'delivery_slot_id' => $slot->id,
                    'status' => 'held',
                    'hold_expires_at' => now()->addMinutes(15),
                    ...$override,
                ]);
                $this->fail('Expected foreign-key rejection for '.array_key_first($override));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_composite_variety_foreign_key_requires_matching_sequence(): void
    {
        [$cycle, $slot] = $this->context();
        $this->variety($cycle, 1);

        $this->expectException(QueryException::class);

        $this->reservation($cycle, $slot, 2);
    }

    public function test_unique_cycle_sequence_is_enforced(): void
    {
        [$cycle, $slot] = $this->context();
        $secondSlot = $this->slot($slot->delivery_window_id, '2026-12-17');
        $this->variety($cycle, 1);
        $this->reservation($cycle, $slot, 1);

        $this->expectException(QueryException::class);

        $this->reservation($cycle, $secondSlot, 1);
    }

    public function test_deletes_are_restricted(): void
    {
        [$cycle, $slot] = $this->context();
        $variety = $this->variety($cycle, 1);
        $this->reservation($cycle, $slot, 1);

        foreach ([
            ['delivery_slots', $slot->id],
            ['subscription_cycle_varieties', $variety->id],
            ['subscription_cycles', $cycle->id],
        ] as [$table, $id]) {
            try {
                DB::table($table)->where('id', $id)->delete();
                $this->fail("Expected delete restriction on {$table}");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @return array{SubscriptionCycle, DeliverySlot}
     */
    private function context(): array
    {
        $user = User::factory()->create();
        $plan = SubscriptionPlan::factory()->create();
        $window = DeliveryWindow::create([
            'code' => 'MORNING',
            'name' => 'Morning',
            'start_time' => '06:00:00',
            'end_time' => '10:00:00',
            'is_active' => true,
        ]);
        $slot = DeliverySlot::create([
            'delivery_date' => '2026-12-10',
            'delivery_window_id' => $window->id,
            'capacity' => 10,
        ]);
        $subscription = Subscription::create(['user_id' => $user->id]);
        $cycle = SubscriptionCycle::create([
            'subscription_id' => $subscription->id,
            'subscription_plan_id' => $plan->id,
            'delivery_window_id' => $window->id,
            'cycle_number' => 1,
            'plan_name_snapshot' => $plan->name,
            'amount_minor' => $plan->price_minor,
            'currency' => 'INR',
            'grams_per_delivery' => $plan->grams_per_delivery,
            'deliveries_per_cycle' => 4,
            'varieties_per_delivery' => 1,
            'booking_at' => now(),
        ]);

        return [$cycle, $slot];
    }

    private function variety(SubscriptionCycle $cycle, int $sequence): SubscriptionCycleVariety
    {
        return SubscriptionCycleVariety::create([
            'subscription_cycle_id' => $cycle->id,
            'microgreen_id' => Microgreen::factory()->create()->id,
            'sort_order' => $sequence,
            'grams_per_delivery' => $cycle->grams_per_delivery,
        ]);
    }

    private function slot(int $windowId, string $date): DeliverySlot
    {
        return DeliverySlot::create([
            'delivery_date' => $date,
            'delivery_window_id' => $windowId,
            'capacity' => 10,
        ]);
    }

    private function reservation(
        SubscriptionCycle $cycle,
        DeliverySlot $slot,
        int $sequence,
        string $status = 'held',
    ): void {
        DB::table('delivery_slot_reservations')->insert([
            'subscription_cycle_id' => $cycle->id,
            'sequence_number' => $sequence,
            'delivery_slot_id' => $slot->id,
            'status' => $status,
            'hold_expires_at' => now()->addMinutes(15),
        ]);
    }
}

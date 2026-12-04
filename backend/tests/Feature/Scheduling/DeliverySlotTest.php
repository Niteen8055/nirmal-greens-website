<?php

namespace Tests\Feature\Scheduling;

use App\Domain\Scheduling\Infrastructure\Persistence\Eloquent\DeliverySlot;
use App\Domain\Scheduling\Infrastructure\Persistence\Eloquent\DeliveryWindow;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class DeliverySlotTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_slot_belongs_to_a_valid_delivery_window(): void
    {
        $window = $this->window();
        $slot = $this->slot($window);

        $this->assertTrue($slot->window->is($window));
        $this->assertSame($window->id, $slot->delivery_window_id);
    }

    public function test_invalid_delivery_window_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        DeliverySlot::create([
            'delivery_date' => '2026-12-10',
            'delivery_window_id' => 999999,
            'capacity' => 10,
        ]);
    }

    public function test_duplicate_date_and_window_is_rejected(): void
    {
        $window = $this->window();
        $this->slot($window);

        $this->expectException(QueryException::class);

        $this->slot($window);
    }

    public function test_capacity_must_be_positive(): void
    {
        $window = $this->window();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('capacity must be greater than zero');

        DeliverySlot::create([
            'delivery_date' => '2026-12-10',
            'delivery_window_id' => $window->id,
            'capacity' => 0,
        ]);
    }

    public function test_reserved_count_cannot_exceed_capacity(): void
    {
        $window = $this->window();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Reserved count must be between zero and capacity');

        DeliverySlot::create([
            'delivery_date' => '2026-12-10',
            'delivery_window_id' => $window->id,
            'capacity' => 5,
            'reserved_count' => 6,
        ]);
    }

    public function test_available_capacity_is_derived_from_capacity_and_reserved_count(): void
    {
        $window = $this->window();

        $partial = $this->slot($window, ['delivery_date' => '2026-12-10', 'capacity' => 10, 'reserved_count' => 4]);
        $full = $this->slot($window, ['delivery_date' => '2026-12-11', 'capacity' => 10, 'reserved_count' => 10]);

        $this->assertSame(6, $partial->availableCapacity());
        $this->assertSame(0, $full->availableCapacity());
        $this->assertSame([$partial->id], DeliverySlot::available()->pluck('id')->all());
    }

    public function test_database_rejects_zero_capacity(): void
    {
        $window = $this->window();

        $this->expectException(QueryException::class);

        $this->insertSlotRow($window, ['capacity' => 0]);
    }

    public function test_database_rejects_negative_reserved_count(): void
    {
        $window = $this->window();

        $this->expectException(QueryException::class);

        $this->insertSlotRow($window, ['reserved_count' => -1]);
    }

    public function test_database_rejects_reserved_count_above_capacity(): void
    {
        $window = $this->window();

        $this->expectException(QueryException::class);

        $this->insertSlotRow($window, ['capacity' => 5, 'reserved_count' => 6]);
    }

    public function test_unsupported_driver_is_rejected(): void
    {
        DB::partialMock()->shouldReceive('getDriverName')->andReturn('pgsql');

        $migration = require database_path('migrations/2026_12_03_024613_create_delivery_slots_table.php');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('unsupported driver [pgsql]');

        $migration->up();
    }

    public function test_delivery_slot_check_constraints_exist_and_are_enforced(): void
    {
        $constraints = DB::select(
            "SELECT tc.CONSTRAINT_NAME, cc.CHECK_CLAUSE, tc.ENFORCED
             FROM information_schema.TABLE_CONSTRAINTS tc
             JOIN information_schema.CHECK_CONSTRAINTS cc
               ON cc.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA
              AND cc.CONSTRAINT_NAME = tc.CONSTRAINT_NAME
             WHERE tc.TABLE_SCHEMA = DATABASE()
               AND tc.TABLE_NAME = 'delivery_slots'
               AND tc.CONSTRAINT_TYPE = 'CHECK'",
        );

        $names = collect($constraints)->pluck('CONSTRAINT_NAME')->sort()->values()->all();

        $this->assertSame([
            'delivery_slots_capacity_positive_check',
            'delivery_slots_reserved_count_non_negative_check',
            'delivery_slots_reserved_within_capacity_check',
        ], $names);

        foreach ($constraints as $constraint) {
            $this->assertSame('YES', $constraint->ENFORCED);
            $this->assertNotEmpty($constraint->CHECK_CLAUSE);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function insertSlotRow(DeliveryWindow $window, array $attributes): void
    {
        DB::table('delivery_slots')->insert([
            'delivery_date' => '2026-12-10',
            'delivery_window_id' => $window->id,
            'capacity' => 10,
            'reserved_count' => 0,
            ...$attributes,
        ]);
    }

    private function window(): DeliveryWindow
    {
        return DeliveryWindow::create([
            'code' => 'MORNING',
            'name' => 'Morning',
            'start_time' => '06:00:00',
            'end_time' => '10:00:00',
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function slot(DeliveryWindow $window, array $attributes = []): DeliverySlot
    {
        return DeliverySlot::create([
            'delivery_date' => '2026-12-10',
            'delivery_window_id' => $window->id,
            'capacity' => 10,
            'reserved_count' => 0,
            ...$attributes,
        ]);
    }
}

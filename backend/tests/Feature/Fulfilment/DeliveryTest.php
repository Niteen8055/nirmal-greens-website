<?php

namespace Tests\Feature\Fulfilment;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\Microgreen;
use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\SubscriptionPlan;
use App\Domain\Identity\Infrastructure\Persistence\Eloquent\CustomerAddress;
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

class DeliveryTest extends TestCase
{
    use LazilyRefreshDatabase;

    private int $windowSequence = 0;

    private const STATUSES = [
        'pending_scheduling',
        'scheduled',
        'packed',
        'out_for_delivery',
        'rescheduling_required',
        'delivered',
    ];

    public function test_columns_types_and_nullability(): void
    {
        $columns = collect(Schema::getColumns('deliveries'))->keyBy('name');

        foreach ([
            'subscription_cycle_id',
            'sequence_number',
            'delivery_slot_reservation_id',
            'assigned_microgreen_id',
            'quantity_grams',
            'address_snapshot',
            'status',
        ] as $name) {
            $this->assertFalse($columns[$name]['nullable'], "{$name} must not be nullable");
        }

        foreach (['customer_address_id', 'assigned_to_user_id', 'packed_at', 'delivered_at'] as $name) {
            $this->assertTrue($columns[$name]['nullable'], "{$name} must be nullable");
        }

        $this->assertStringContainsString('tinyint', strtolower($columns['sequence_number']['type_name']));
        $this->assertStringContainsString('decimal', strtolower($columns['quantity_grams']['type_name']));
        $this->assertStringContainsString('json', strtolower($columns['address_snapshot']['type_name']));
        $this->assertNull($columns['status']['default']);
    }

    public function test_all_delivery_statuses_are_accepted(): void
    {
        foreach (self::STATUSES as $status) {
            $context = $this->context();
            $this->delivery($context, ['status' => $status]);
        }

        $this->assertSame(6, DB::table('deliveries')->count());
    }

    public function test_invalid_delivery_status_is_rejected_by_check(): void
    {
        $context = $this->context();

        $this->expectException(QueryException::class);

        $this->delivery($context, ['status' => 'pending_payment']);
    }

    public function test_valid_sequence_numbers_are_accepted(): void
    {
        $context = $this->context();
        $reservationIds = [1 => $context['reservation_id']];
        $slots = [1 => $context['slot']];

        for ($sequence = 2; $sequence <= 4; $sequence++) {
            $slots[$sequence] = DeliverySlot::create([
                'delivery_date' => '2026-12-'.(10 + (7 * ($sequence - 1))),
                'delivery_window_id' => $context['slot']->delivery_window_id,
                'capacity' => 10,
            ]);
            $reservationIds[$sequence] = $this->addSequence($context['cycle'], $slots[$sequence], $sequence);
        }

        foreach ($reservationIds as $sequence => $reservationId) {
            $this->delivery($context, [
                'sequence_number' => $sequence,
                'delivery_slot_reservation_id' => $reservationId,
            ]);
        }

        $this->assertSame(4, DB::table('deliveries')->count());
    }

    public function test_sequence_check_exists_and_is_enforced(): void
    {
        $checks = DB::select(
            "SELECT tc.CONSTRAINT_NAME, cc.CHECK_CLAUSE, tc.ENFORCED
             FROM information_schema.TABLE_CONSTRAINTS tc
             JOIN information_schema.CHECK_CONSTRAINTS cc
               ON cc.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA
              AND cc.CONSTRAINT_NAME = tc.CONSTRAINT_NAME
             WHERE tc.TABLE_SCHEMA = DATABASE()
               AND tc.TABLE_NAME = 'deliveries'
               AND tc.CONSTRAINT_TYPE = 'CHECK'",
        );

        $byName = collect($checks)->keyBy('CONSTRAINT_NAME');

        foreach ([
            'deliveries_sequence_number_check',
            'deliveries_quantity_grams_check',
            'deliveries_status_check',
        ] as $name) {
            $this->assertArrayHasKey($name, $byName);
            $this->assertSame('YES', $byName[$name]->ENFORCED);
        }

        $this->assertStringContainsString(
            'sequence_number',
            $byName['deliveries_sequence_number_check']->CHECK_CLAUSE,
        );
        $this->assertStringContainsString(
            'between 1 and 4',
            strtolower($byName['deliveries_sequence_number_check']->CHECK_CLAUSE),
        );
        $this->assertStringContainsString(
            'quantity_grams',
            $byName['deliveries_quantity_grams_check']->CHECK_CLAUSE,
        );
        $this->assertStringContainsString(
            '> 0',
            $byName['deliveries_quantity_grams_check']->CHECK_CLAUSE,
        );
        $this->assertStringContainsString(
            'status',
            $byName['deliveries_status_check']->CHECK_CLAUSE,
        );
        $this->assertStringContainsString(
            'scheduled',
            $byName['deliveries_status_check']->CHECK_CLAUSE,
        );
    }

    public function test_positive_quantity_is_accepted(): void
    {
        $context = $this->context();

        $this->delivery($context, ['quantity_grams' => $context['cycle']->grams_per_delivery]);

        $this->assertSame($context['cycle']->grams_per_delivery, DB::table('deliveries')->value('quantity_grams'));
    }

    public function test_zero_and_negative_quantity_are_rejected_by_check(): void
    {
        $context = $this->context();

        foreach ([0, -1] as $quantity) {
            try {
                $this->delivery($context, ['quantity_grams' => $quantity]);
                $this->fail("Expected quantity {$quantity} rejection");
            } catch (QueryException $exception) {
                $this->assertStringContainsString(
                    'deliveries_quantity_grams_check',
                    $exception->getMessage(),
                );
            }
        }
    }

    public function test_unique_cycle_and_sequence_is_enforced(): void
    {
        $context = $this->context();
        $this->delivery($context);

        $this->expectException(QueryException::class);

        $this->delivery($context);
    }

    public function test_unique_reservation_index_exists(): void
    {
        $index = collect(Schema::getIndexes('deliveries'))
            ->firstWhere('name', 'deliveries_reservation_unique');

        $this->assertNotNull($index);
        $this->assertTrue($index['unique']);
        $this->assertSame(['delivery_slot_reservation_id'], $index['columns']);
    }

    public function test_composite_reservation_foreign_key_rejects_mismatch(): void
    {
        $first = $this->context();
        $second = $this->context();

        $this->expectException(QueryException::class);

        $this->delivery($second, ['delivery_slot_reservation_id' => $first['reservation_id']]);
    }

    public function test_composite_variety_foreign_key_rejects_mismatch(): void
    {
        $context = $this->context(withVariety: false);
        $this->varietyOnly($context['cycle'], 2);

        try {
            $this->delivery($context);
            $this->fail('Expected composite variety foreign-key rejection');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'deliveries_cycle_variety_foreign',
                $exception->getMessage(),
            );
        }
    }

    public function test_composite_variety_foreign_key_metadata(): void
    {
        $foreignKey = collect(Schema::getForeignKeys('deliveries'))
            ->first(fn (array $key): bool => $key['columns'] === ['subscription_cycle_id', 'sequence_number']);

        $this->assertSame('subscription_cycle_varieties', $foreignKey['foreign_table']);
        $this->assertSame(['subscription_cycle_id', 'sort_order'], $foreignKey['foreign_columns']);
        $this->assertSame('restrict', $foreignKey['on_delete']);
    }

    public function test_invalid_microgreen_address_and_delivery_person_are_rejected(): void
    {
        $context = $this->context();

        foreach ([
            ['assigned_microgreen_id' => 999999],
            ['customer_address_id' => 999999],
            ['assigned_to_user_id' => 999999],
        ] as $override) {
            try {
                $this->delivery($context, $override);
                $this->fail('Expected foreign-key rejection for '.array_key_first($override));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_microgreen_and_delivery_person_deletes_are_restricted(): void
    {
        $context = $this->context();
        $assignedMicrogreen = Microgreen::factory()->create();
        $deliveryPerson = User::factory()->create();

        $this->delivery($context, [
            'assigned_microgreen_id' => $assignedMicrogreen->id,
            'assigned_to_user_id' => $deliveryPerson->id,
        ]);

        foreach ([
            ['microgreens', $assignedMicrogreen->id],
            ['users', $deliveryPerson->id],
        ] as [$table, $id]) {
            try {
                DB::table($table)->where('id', $id)->delete();
                $this->fail("Expected delete restriction on {$table}");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_address_delete_sets_null_and_preserves_snapshot(): void
    {
        $context = $this->context();
        $address = $this->address($context['user']);
        $snapshot = ['address_line_1' => '1 Test Street', 'city' => 'Bengaluru'];

        $this->delivery($context, [
            'customer_address_id' => $address->id,
            'address_snapshot' => json_encode($snapshot),
        ]);

        DB::table('customer_addresses')->where('id', $address->id)->delete();

        $delivery = DB::table('deliveries')->first();

        $this->assertNull($delivery->customer_address_id);
        $this->assertEquals($snapshot, json_decode($delivery->address_snapshot, true));
    }

    /**
     * @return array{cycle: SubscriptionCycle, slot: DeliverySlot, reservation_id: int, user: User}
     */
    private function context(bool $withVariety = true): array
    {
        $user = User::factory()->create();
        $plan = SubscriptionPlan::factory()->create();
        $window = DeliveryWindow::create([
            'code' => 'WINDOW_'.(++$this->windowSequence),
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

        if ($withVariety) {
            $reservationId = $this->addSequence($cycle, $slot, 1);
        } else {
            $originalForeignKeyChecks = (int) DB::selectOne(
                'SELECT @@SESSION.FOREIGN_KEY_CHECKS AS enabled',
            )->enabled;

            DB::statement('SET SESSION FOREIGN_KEY_CHECKS = 0');

            try {
                $reservationId = (int) DB::table('delivery_slot_reservations')->insertGetId([
                    'subscription_cycle_id' => $cycle->id,
                    'sequence_number' => 1,
                    'delivery_slot_id' => $slot->id,
                    'status' => 'confirmed',
                    'hold_expires_at' => now()->addMinutes(15),
                ]);
            } finally {
                DB::statement('SET SESSION FOREIGN_KEY_CHECKS = '.$originalForeignKeyChecks);
            }
        }

        return [
            'cycle' => $cycle,
            'slot' => $slot,
            'reservation_id' => $reservationId,
            'user' => $user,
        ];
    }

    private function addSequence(SubscriptionCycle $cycle, DeliverySlot $slot, int $sequence): int
    {
        $this->varietyOnly($cycle, $sequence);

        return (int) DB::table('delivery_slot_reservations')->insertGetId([
            'subscription_cycle_id' => $cycle->id,
            'sequence_number' => $sequence,
            'delivery_slot_id' => $slot->id,
            'status' => 'confirmed',
            'hold_expires_at' => now()->addMinutes(15),
        ]);
    }

    private function varietyOnly(SubscriptionCycle $cycle, int $sequence): void
    {
        SubscriptionCycleVariety::create([
            'subscription_cycle_id' => $cycle->id,
            'microgreen_id' => Microgreen::factory()->create()->id,
            'sort_order' => $sequence,
            'grams_per_delivery' => $cycle->grams_per_delivery,
        ]);
    }

    /**
     * @param  array{cycle: SubscriptionCycle, slot: DeliverySlot, reservation_id: int, user: User}  $context
     * @param  array<string, mixed>  $overrides
     */
    private function delivery(array $context, array $overrides = []): void
    {
        DB::table('deliveries')->insert([
            'subscription_cycle_id' => $context['cycle']->id,
            'sequence_number' => 1,
            'delivery_slot_reservation_id' => $context['reservation_id'],
            'assigned_microgreen_id' => Microgreen::factory()->create()->id,
            'quantity_grams' => $context['cycle']->grams_per_delivery,
            'customer_address_id' => null,
            'address_snapshot' => json_encode(['address_line_1' => '1 Test Street']),
            'status' => 'scheduled',
            'assigned_to_user_id' => null,
            'packed_at' => null,
            'delivered_at' => null,
            ...$overrides,
        ]);
    }

    private function address(User $user): CustomerAddress
    {
        return CustomerAddress::create([
            'user_id' => $user->id,
            'label' => 'Home',
            'contact_name' => 'Test Customer',
            'contact_phone' => '+919999999999',
            'address_line_1' => '1 Test Street',
            'area' => 'Indiranagar',
            'city' => 'Bengaluru',
            'state' => 'Karnataka',
            'postal_code' => '560038',
            'country_code' => 'IN',
            'is_default' => true,
        ]);
    }
}

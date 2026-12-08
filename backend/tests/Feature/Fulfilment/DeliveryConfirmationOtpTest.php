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

class DeliveryConfirmationOtpTest extends TestCase
{
    use LazilyRefreshDatabase;

    private int $windowSequence = 0;

    public function test_table_exists(): void
    {
        $this->assertTrue(Schema::hasTable('delivery_confirmation_otps'));
    }

    public function test_columns_and_nullability(): void
    {
        $columns = collect(Schema::getColumns('delivery_confirmation_otps'))->keyBy('name');

        foreach ([
            'delivery_id',
            'delivery_attempt_id',
            'generation_number',
            'recipient_email',
            'code_hash',
            'attempts_count',
        ] as $name) {
            $this->assertFalse($columns[$name]['nullable'], "{$name} must not be nullable");
        }

        foreach ([
            'sent_at',
            'consumed_at',
            'invalidated_at',
            'generated_by_user_id',
            'created_at',
            'updated_at',
        ] as $name) {
            $this->assertTrue($columns[$name]['nullable'], "{$name} must be nullable");
        }

        $this->assertArrayNotHasKey('expires_at', $columns);
        $this->assertStringContainsString('smallint', strtolower($columns['generation_number']['type_name']));
        $this->assertStringContainsString('varchar', strtolower($columns['recipient_email']['type_name']));
        $this->assertStringContainsString('varchar', strtolower($columns['code_hash']['type_name']));
        $this->assertStringContainsString('tinyint', strtolower($columns['attempts_count']['type_name']));
        $this->assertSame('0', (string) $columns['attempts_count']['default']);
    }

    public function test_indexes_exist(): void
    {
        $indexes = collect(Schema::getIndexes('delivery_confirmation_otps'));

        $unique = $indexes->firstWhere('name', 'delivery_confirmation_otps_attempt_generation_unique');
        $this->assertNotNull($unique);
        $this->assertTrue($unique['unique']);
        $this->assertSame(['delivery_attempt_id', 'generation_number'], $unique['columns']);

        $lookup = $indexes->firstWhere('name', 'delivery_confirmation_otps_lookup_index');
        $this->assertNotNull($lookup);
        $this->assertFalse($lookup['unique']);
        $this->assertSame(
            ['delivery_id', 'delivery_attempt_id', 'consumed_at', 'invalidated_at'],
            $lookup['columns'],
        );
    }

    public function test_check_constraints_exist_and_are_enforced(): void
    {
        $checks = DB::select(
            "SELECT tc.CONSTRAINT_NAME, cc.CHECK_CLAUSE, tc.ENFORCED
             FROM information_schema.TABLE_CONSTRAINTS tc
             JOIN information_schema.CHECK_CONSTRAINTS cc
               ON cc.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA
              AND cc.CONSTRAINT_NAME = tc.CONSTRAINT_NAME
             WHERE tc.TABLE_SCHEMA = DATABASE()
               AND tc.TABLE_NAME = 'delivery_confirmation_otps'
               AND tc.CONSTRAINT_TYPE = 'CHECK'",
        );

        $byName = collect($checks)->keyBy('CONSTRAINT_NAME');

        foreach ([
            'delivery_confirmation_otps_generation_number_check',
            'delivery_confirmation_otps_attempts_count_check',
        ] as $name) {
            $this->assertArrayHasKey($name, $byName);
            $this->assertSame('YES', $byName[$name]->ENFORCED);
            $this->assertNotEmpty($byName[$name]->CHECK_CLAUSE);
        }
    }

    public function test_generation_zero_is_rejected_by_check(): void
    {
        $context = $this->context();

        try {
            $this->otp($context, ['generation_number' => 0]);
            $this->fail('Expected generation 0 rejection');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'delivery_confirmation_otps_generation_number_check',
                $exception->getMessage(),
            );
        }
    }

    public function test_attempts_count_six_is_rejected_by_check(): void
    {
        $context = $this->context();

        try {
            $this->otp($context, ['attempts_count' => 6]);
            $this->fail('Expected attempts count 6 rejection');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'delivery_confirmation_otps_attempts_count_check',
                $exception->getMessage(),
            );
        }
    }

    public function test_foreign_key_metadata(): void
    {
        $foreignKeys = collect(Schema::getForeignKeys('delivery_confirmation_otps'));

        $delivery = $foreignKeys->first(fn (array $key): bool => $key['columns'] === ['delivery_id']);
        $this->assertSame('deliveries', $delivery['foreign_table']);
        $this->assertSame('restrict', $delivery['on_delete']);

        $attempt = $foreignKeys->first(
            fn (array $key): bool => $key['columns'] === ['delivery_attempt_id', 'delivery_id'],
        );
        $this->assertSame('delivery_attempts', $attempt['foreign_table']);
        $this->assertSame(['id', 'delivery_id'], $attempt['foreign_columns']);
        $this->assertSame('restrict', $attempt['on_delete']);

        $generator = $foreignKeys->first(
            fn (array $key): bool => $key['columns'] === ['generated_by_user_id'],
        );
        $this->assertSame('users', $generator['foreign_table']);
        $this->assertSame('set null', $generator['on_delete']);
    }

    public function test_mismatched_delivery_and_attempt_is_rejected_by_composite_fk(): void
    {
        $first = $this->context();
        $second = $this->context();

        try {
            $this->otp($first, ['delivery_id' => $second['delivery_id']]);
            $this->fail('Expected composite attempt/delivery rejection');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'delivery_confirmation_otps_attempt_delivery_foreign',
                $exception->getMessage(),
            );
        }
    }

    public function test_invalid_references_are_rejected(): void
    {
        $context = $this->context();

        foreach ([
            ['delivery_id' => 999999],
            ['generated_by_user_id' => 999999],
        ] as $override) {
            try {
                $this->otp($context, $override);
                $this->fail('Expected foreign-key rejection for '.array_key_first($override));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_delivery_and_attempt_deletes_are_restricted(): void
    {
        $context = $this->context();
        $this->otp($context);

        foreach ([
            ['table' => 'deliveries', 'id' => $context['delivery_id']],
            ['table' => 'delivery_attempts', 'id' => $context['attempt_id']],
        ] as $target) {
            try {
                DB::table($target['table'])->where('id', $target['id'])->delete();
                $this->fail("Expected delete restriction on {$target['table']}");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_deleting_generator_user_sets_null(): void
    {
        $context = $this->context();
        $this->otp($context, ['generated_by_user_id' => $context['admin']->id]);

        DB::table('users')->where('id', $context['admin']->id)->delete();

        $this->assertNull(DB::table('delivery_confirmation_otps')->value('generated_by_user_id'));
    }

    public function test_generation_number_is_unique_per_attempt(): void
    {
        $context = $this->context();
        $this->otp($context);

        $this->expectException(QueryException::class);

        $this->otp($context);
    }

    public function test_different_attempts_can_each_start_at_generation_one(): void
    {
        $context = $this->context();
        $secondAttemptId = $this->attempt($context, 2);

        $this->otp($context);
        $this->otp([
            ...$context,
            'attempt_id' => $secondAttemptId,
        ]);

        $this->assertSame(2, DB::table('delivery_confirmation_otps')->where('generation_number', 1)->count());
    }

    /**
     * @return array{delivery_id: int, attempt_id: int, delivery_person: User, admin: User}
     */
    private function context(): array
    {
        $customer = User::factory()->create();
        $deliveryPerson = User::factory()->create();
        $admin = User::factory()->create();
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
        $subscription = Subscription::create(['user_id' => $customer->id]);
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
        SubscriptionCycleVariety::create([
            'subscription_cycle_id' => $cycle->id,
            'microgreen_id' => Microgreen::factory()->create()->id,
            'sort_order' => 1,
            'grams_per_delivery' => $plan->grams_per_delivery,
        ]);
        $reservationId = (int) DB::table('delivery_slot_reservations')->insertGetId([
            'subscription_cycle_id' => $cycle->id,
            'sequence_number' => 1,
            'delivery_slot_id' => $slot->id,
            'status' => 'confirmed',
            'hold_expires_at' => now()->addMinutes(15),
        ]);
        $deliveryId = (int) DB::table('deliveries')->insertGetId([
            'subscription_cycle_id' => $cycle->id,
            'sequence_number' => 1,
            'delivery_slot_reservation_id' => $reservationId,
            'assigned_microgreen_id' => Microgreen::factory()->create()->id,
            'quantity_grams' => $plan->grams_per_delivery,
            'address_snapshot' => json_encode(['address_line_1' => '1 Test Street']),
            'status' => 'out_for_delivery',
            'assigned_to_user_id' => $deliveryPerson->id,
        ]);
        $context = [
            'delivery_id' => $deliveryId,
            'attempt_id' => 0,
            'delivery_person' => $deliveryPerson,
            'admin' => $admin,
            'slot' => $slot,
        ];
        $context['attempt_id'] = $this->attempt($context, 1);

        return $context;
    }

    /**
     * @param  array{delivery_id: int, attempt_id: int, delivery_person: User, admin: User, slot: DeliverySlot}  $context
     */
    private function attempt(array $context, int $attemptNumber): int
    {
        return (int) DB::table('delivery_attempts')->insertGetId([
            'delivery_id' => $context['delivery_id'],
            'attempt_number' => $attemptNumber,
            'delivery_slot_id' => $context['slot']->id,
            'status' => 'out_for_delivery',
            'performed_by_user_id' => $context['delivery_person']->id,
            'started_at' => now(),
        ]);
    }

    /**
     * @param  array{delivery_id: int, attempt_id: int, delivery_person: User, admin: User, slot: DeliverySlot}  $context
     * @param  array<string, mixed>  $overrides
     */
    private function otp(array $context, array $overrides = []): void
    {
        DB::table('delivery_confirmation_otps')->insert([
            'delivery_id' => $context['delivery_id'],
            'delivery_attempt_id' => $context['attempt_id'],
            'generation_number' => 1,
            'recipient_email' => 'customer@example.com',
            'code_hash' => 'hashed-code',
            'attempts_count' => 0,
            'sent_at' => null,
            'consumed_at' => null,
            'invalidated_at' => null,
            'generated_by_user_id' => null,
            ...$overrides,
        ]);
    }
}

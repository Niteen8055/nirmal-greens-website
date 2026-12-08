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

class DeliveryAttemptTest extends TestCase
{
    use LazilyRefreshDatabase;

    private int $windowSequence = 0;

    public function test_table_exists(): void
    {
        $this->assertTrue(Schema::hasTable('delivery_attempts'));
    }

    public function test_columns_and_nullability(): void
    {
        $columns = collect(Schema::getColumns('delivery_attempts'))->keyBy('name');

        foreach ([
            'delivery_id',
            'attempt_number',
            'delivery_slot_id',
            'status',
            'performed_by_user_id',
            'started_at',
        ] as $name) {
            $this->assertFalse($columns[$name]['nullable'], "{$name} must not be nullable");
        }

        foreach (['failure_reason', 'notes', 'completed_at', 'created_at', 'updated_at'] as $name) {
            $this->assertTrue($columns[$name]['nullable'], "{$name} must be nullable");
        }

        $this->assertNull($columns['status']['default']);
    }

    public function test_all_attempt_statuses_are_accepted(): void
    {
        $context = $this->context();

        foreach (['out_for_delivery', 'failed', 'delivered', 'voided'] as $index => $status) {
            $this->attempt($context, [
                'attempt_number' => $index + 1,
                'status' => $status,
                'failure_reason' => $status === 'failed' ? 'customer_unavailable' : null,
                'completed_at' => $status === 'out_for_delivery' ? null : now(),
            ]);
        }

        $this->assertSame(4, DB::table('delivery_attempts')->count());
    }

    public function test_invalid_attempt_status_is_rejected(): void
    {
        $context = $this->context();

        $this->expectException(QueryException::class);

        $this->attempt($context, ['status' => 'pending']);
    }

    public function test_positive_attempt_number_is_accepted(): void
    {
        $context = $this->context();

        $this->attempt($context, ['attempt_number' => 1]);

        $this->assertSame(1, (int) DB::table('delivery_attempts')->value('attempt_number'));
    }

    public function test_zero_attempt_number_is_rejected_by_check(): void
    {
        $context = $this->context();

        try {
            $this->attempt($context, ['attempt_number' => 0]);
            $this->fail('Expected attempt number 0 rejection');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'delivery_attempts_attempt_number_check',
                $exception->getMessage(),
            );
        }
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
               AND tc.TABLE_NAME = 'delivery_attempts'
               AND tc.CONSTRAINT_TYPE = 'CHECK'",
        );

        $byName = collect($checks)->keyBy('CONSTRAINT_NAME');

        foreach ([
            'delivery_attempts_attempt_number_check',
            'delivery_attempts_status_check',
            'delivery_attempts_failure_reason_check',
        ] as $name) {
            $this->assertArrayHasKey($name, $byName);
            $this->assertSame('YES', $byName[$name]->ENFORCED);
            $this->assertNotEmpty($byName[$name]->CHECK_CLAUSE);
        }
    }

    public function test_failed_attempt_without_reason_is_rejected(): void
    {
        $context = $this->context();

        $this->expectException(QueryException::class);

        $this->attempt($context, ['status' => 'failed', 'failure_reason' => null]);
    }

    public function test_failed_attempt_with_empty_reason_is_rejected(): void
    {
        $context = $this->context();

        $this->expectException(QueryException::class);

        $this->attempt($context, ['status' => 'failed', 'failure_reason' => '   ']);
    }

    public function test_failed_attempt_with_reason_is_accepted(): void
    {
        $context = $this->context();

        $this->attempt($context, [
            'status' => 'failed',
            'failure_reason' => 'customer_unavailable',
            'notes' => 'Called twice',
            'completed_at' => now(),
        ]);

        $this->assertDatabaseHas('delivery_attempts', [
            'status' => 'failed',
            'failure_reason' => 'customer_unavailable',
        ]);
    }

    public function test_non_failed_attempt_may_have_null_reason(): void
    {
        $context = $this->context();

        $this->attempt($context, ['status' => 'out_for_delivery', 'failure_reason' => null]);

        $this->assertSame(1, DB::table('delivery_attempts')->whereNull('failure_reason')->count());
    }

    public function test_duplicate_attempt_number_for_same_delivery_is_rejected(): void
    {
        $context = $this->context();
        $this->attempt($context);

        $this->expectException(QueryException::class);

        $this->attempt($context);
    }

    public function test_composite_id_delivery_unique_index_exists(): void
    {
        $index = collect(Schema::getIndexes('delivery_attempts'))
            ->firstWhere('name', 'delivery_attempts_id_delivery_id_unique');

        $this->assertNotNull($index);
        $this->assertTrue($index['unique']);
        $this->assertSame(['id', 'delivery_id'], $index['columns']);
    }

    public function test_invalid_foreign_keys_are_rejected(): void
    {
        $context = $this->context();

        foreach ([
            ['delivery_id' => 999999],
            ['delivery_slot_id' => 999999],
            ['performed_by_user_id' => 999999],
        ] as $override) {
            try {
                $this->attempt($context, $override);
                $this->fail('Expected foreign-key rejection for '.array_key_first($override));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_deletes_are_restricted(): void
    {
        $context = $this->context();
        $this->attempt($context);

        foreach ([
            ['table' => 'deliveries', 'id' => $context['delivery_id']],
            ['table' => 'delivery_slots', 'id' => $context['slot']->id],
            ['table' => 'users', 'id' => $context['user']->id],
        ] as $target) {
            try {
                DB::table($target['table'])->where('id', $target['id'])->delete();

                $this->fail("Expected delete restriction on {$target['table']}");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @return array{delivery_id: int, slot: DeliverySlot, user: User}
     */
    private function context(): array
    {
        $customer = User::factory()->create();
        $deliveryPerson = User::factory()->create();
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
            'status' => 'scheduled',
        ]);

        return [
            'delivery_id' => $deliveryId,
            'slot' => $slot,
            'user' => $deliveryPerson,
        ];
    }

    /**
     * @param  array{delivery_id: int, slot: DeliverySlot, user: User}  $context
     * @param  array<string, mixed>  $overrides
     */
    private function attempt(array $context, array $overrides = []): void
    {
        DB::table('delivery_attempts')->insert([
            'delivery_id' => $context['delivery_id'],
            'attempt_number' => 1,
            'delivery_slot_id' => $context['slot']->id,
            'status' => 'out_for_delivery',
            'failure_reason' => null,
            'notes' => null,
            'performed_by_user_id' => $context['user']->id,
            'started_at' => now(),
            'completed_at' => null,
            ...$overrides,
        ]);
    }
}

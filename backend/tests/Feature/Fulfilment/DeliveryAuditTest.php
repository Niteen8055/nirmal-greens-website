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

class DeliveryAuditTest extends TestCase
{
    use LazilyRefreshDatabase;

    private int $windowSequence = 0;

    public function test_table_exists(): void
    {
        $this->assertTrue(Schema::hasTable('delivery_audits'));
    }

    public function test_columns_types_and_nullability(): void
    {
        $columns = collect(Schema::getColumns('delivery_audits'))->keyBy('name');

        foreach (['delivery_id', 'delivery_slot_reservation_id', 'actor_user_id'] as $name) {
            $this->assertArrayHasKey($name, $columns);
            $this->assertTrue($columns[$name]['nullable'], "{$name} must be nullable");
        }

        $this->assertFalse($columns['actor_type']['nullable']);
        $this->assertFalse($columns['event_type']['nullable']);
        $this->assertTrue($columns['old_values']['nullable']);
        $this->assertTrue($columns['new_values']['nullable']);
        $this->assertTrue($columns['reason']['nullable']);
        $this->assertFalse($columns['created_at']['nullable']);
        $this->assertArrayNotHasKey('updated_at', $columns);

        $this->assertStringContainsString('varchar', strtolower($columns['actor_type']['type_name']));
        $this->assertStringContainsString('varchar', strtolower($columns['event_type']['type_name']));
        $this->assertStringContainsString('json', strtolower($columns['old_values']['type_name']));
        $this->assertStringContainsString('json', strtolower($columns['new_values']['type_name']));
    }

    public function test_indexes_exist_with_correct_column_order(): void
    {
        $indexes = collect(Schema::getIndexes('delivery_audits'));

        $delivery = $indexes->firstWhere('name', 'delivery_audits_delivery_id_created_at_index');
        $this->assertNotNull($delivery);
        $this->assertSame(['delivery_id', 'created_at'], $delivery['columns']);

        $reservation = $indexes->firstWhere('name', 'delivery_audits_reservation_id_created_at_index');
        $this->assertNotNull($reservation);
        $this->assertSame(['delivery_slot_reservation_id', 'created_at'], $reservation['columns']);
    }

    public function test_foreign_keys_have_correct_targets_and_delete_behaviour(): void
    {
        $foreignKeys = collect(Schema::getForeignKeys('delivery_audits'));

        $delivery = $foreignKeys->first(fn (array $key): bool => $key['columns'] === ['delivery_id']);
        $this->assertSame('deliveries', $delivery['foreign_table']);
        $this->assertSame('restrict', $delivery['on_delete']);

        $reservation = $foreignKeys->first(
            fn (array $key): bool => $key['columns'] === ['delivery_slot_reservation_id'],
        );
        $this->assertSame('delivery_slot_reservations', $reservation['foreign_table']);
        $this->assertSame('restrict', $reservation['on_delete']);

        $actor = $foreignKeys->first(fn (array $key): bool => $key['columns'] === ['actor_user_id']);
        $this->assertSame('users', $actor['foreign_table']);
        $this->assertSame('restrict', $actor['on_delete']);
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
               AND tc.TABLE_NAME = 'delivery_audits'
               AND tc.CONSTRAINT_TYPE = 'CHECK'",
        );

        $byName = collect($checks)->keyBy('CONSTRAINT_NAME');

        foreach (['delivery_audits_actor_type_check', 'delivery_audits_reference_check'] as $name) {
            $this->assertArrayHasKey($name, $byName);
            $this->assertSame('YES', $byName[$name]->ENFORCED);
        }

        $this->assertStringContainsString('actor_type', $byName['delivery_audits_actor_type_check']->CHECK_CLAUSE);
        $this->assertStringContainsString(
            'delivery_id',
            $byName['delivery_audits_reference_check']->CHECK_CLAUSE,
        );
    }

    public function test_valid_actor_types_are_accepted(): void
    {
        $context = $this->context();

        foreach (['admin', 'delivery_person', 'customer', 'system'] as $actorType) {
            $this->audit($context, ['actor_type' => $actorType]);
        }

        $this->assertSame(4, DB::table('delivery_audits')->count());
    }

    public function test_invalid_actor_type_is_rejected_by_named_check(): void
    {
        $context = $this->context();

        try {
            $this->audit($context, ['actor_type' => 'robot']);
            $this->fail('Expected actor type rejection');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'delivery_audits_actor_type_check',
                $exception->getMessage(),
            );
        }
    }

    public function test_uppercase_actor_type_is_rejected_by_named_check(): void
    {
        $context = $this->context();

        try {
            $this->audit($context, ['actor_type' => 'ADMIN']);
            $this->fail('Expected uppercase actor type rejection');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'delivery_audits_actor_type_check',
                $exception->getMessage(),
            );
        }
    }

    public function test_record_without_delivery_or_reservation_is_rejected(): void
    {
        $context = $this->context();

        try {
            $this->audit($context, ['delivery_id' => null, 'delivery_slot_reservation_id' => null]);
            $this->fail('Expected reference check rejection');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'delivery_audits_reference_check',
                $exception->getMessage(),
            );
        }
    }

    public function test_delivery_only_reservation_only_and_both_references_are_accepted(): void
    {
        $context = $this->context();

        $this->audit($context, [
            'delivery_id' => $context['delivery_id'],
            'delivery_slot_reservation_id' => null,
        ]);
        $this->audit($context, [
            'delivery_id' => null,
            'delivery_slot_reservation_id' => $context['reservation_id'],
        ]);
        $this->audit($context);

        $this->assertSame(3, DB::table('delivery_audits')->count());
    }

    public function test_invalid_references_are_rejected(): void
    {
        $context = $this->context();

        foreach ([
            ['delivery_id' => 999999, 'delivery_slot_reservation_id' => null],
            ['delivery_id' => null, 'delivery_slot_reservation_id' => 999999],
            ['delivery_id' => $context['delivery_id'], 'actor_user_id' => 999999],
        ] as $override) {
            try {
                $this->audit($context, $override);
                $this->fail('Expected foreign-key rejection');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_delivery_delete_is_restricted(): void
    {
        $context = $this->context();
        $this->audit($context, ['delivery_slot_reservation_id' => null]);

        $this->expectException(QueryException::class);

        DB::table('deliveries')->where('id', $context['delivery_id'])->delete();
    }

    public function test_reservation_delete_is_restricted(): void
    {
        $context = $this->context();
        $this->audit($context, ['delivery_id' => null]);

        DB::table('deliveries')->where('id', $context['delivery_id'])->delete();

        $this->expectException(QueryException::class);

        DB::table('delivery_slot_reservations')->where('id', $context['reservation_id'])->delete();
    }

    public function test_deleting_actor_user_is_restricted_and_keeps_audit(): void
    {
        $context = $this->context();
        $this->audit($context, ['actor_user_id' => $context['actor']->id]);

        try {
            DB::table('users')->where('id', $context['actor']->id)->delete();
            $this->fail('Expected actor user delete restriction');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $audit = DB::table('delivery_audits')->first();

        $this->assertNotNull($audit);
        $this->assertSame($context['actor']->id, $audit->actor_user_id);
    }

    public function test_audit_rows_cannot_be_updated(): void
    {
        $context = $this->context();
        $this->audit($context);
        $auditId = (int) DB::table('delivery_audits')->value('id');

        $this->expectException(QueryException::class);

        DB::table('delivery_audits')->where('id', $auditId)->update(['reason' => 'changed']);
    }

    public function test_audit_rows_cannot_be_deleted(): void
    {
        $context = $this->context();
        $this->audit($context);
        $auditId = (int) DB::table('delivery_audits')->value('id');

        $this->expectException(QueryException::class);

        DB::table('delivery_audits')->where('id', $auditId)->delete();
    }

    /**
     * @return array{delivery_id: int, reservation_id: int, actor: User}
     */
    private function context(): array
    {
        $customer = User::factory()->create();
        $actor = User::factory()->create();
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
            'reservation_id' => $reservationId,
            'actor' => $actor,
        ];
    }

    /**
     * @param  array{delivery_id: int, reservation_id: int, actor: User}  $context
     * @param  array<string, mixed>  $overrides
     */
    private function audit(array $context, array $overrides = []): void
    {
        DB::table('delivery_audits')->insert([
            'delivery_id' => $context['delivery_id'],
            'delivery_slot_reservation_id' => $context['reservation_id'],
            'actor_type' => 'system',
            'actor_user_id' => null,
            'event_type' => 'test.event',
            'old_values' => null,
            'new_values' => null,
            'reason' => null,
            'created_at' => now(),
            ...$overrides,
        ]);
    }
}

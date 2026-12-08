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

class FulfilmentSchemaIntegrityTest extends TestCase
{
    use LazilyRefreshDatabase;

    private int $windowSequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dropAuditTriggers();
    }

    protected function tearDown(): void
    {
        $this->createAuditTriggers();

        parent::tearDown();
    }

    public function test_composite_delivery_reservation_index_and_foreign_key_exist(): void
    {
        $index = collect(Schema::getIndexes('deliveries'))
            ->firstWhere('name', 'deliveries_id_reservation_unique');

        $this->assertNotNull($index);
        $this->assertTrue($index['unique']);
        $this->assertSame(['id', 'delivery_slot_reservation_id'], $index['columns']);

        $foreignKey = collect(Schema::getForeignKeys('delivery_audits'))
            ->firstWhere('name', 'delivery_audits_delivery_reservation_foreign');

        $this->assertNotNull($foreignKey);
        $this->assertSame(['delivery_id', 'delivery_slot_reservation_id'], $foreignKey['columns']);
        $this->assertSame('deliveries', $foreignKey['foreign_table']);
        $this->assertSame(['id', 'delivery_slot_reservation_id'], $foreignKey['foreign_columns']);
        $this->assertSame('restrict', $foreignKey['on_delete']);
    }

    public function test_matching_delivery_and_reservation_audit_is_accepted(): void
    {
        $context = $this->context();

        $this->audit($context);

        $this->assertSame(1, DB::table('delivery_audits')->count());
    }

    public function test_mismatched_delivery_and_reservation_audit_is_rejected(): void
    {
        $first = $this->context();
        $second = $this->context();

        try {
            $this->audit($first, ['delivery_id' => $second['delivery_id']]);
            $this->fail('Expected composite audit rejection');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'delivery_audits_delivery_reservation_foreign',
                $exception->getMessage(),
            );
        }
    }

    public function test_delivery_only_and_reservation_only_audits_remain_valid(): void
    {
        $context = $this->context();

        $this->audit($context, ['delivery_slot_reservation_id' => null]);
        $this->audit($context, ['delivery_id' => null]);

        $this->assertSame(2, DB::table('delivery_audits')->count());
    }

    public function test_all_approved_failure_reasons_are_accepted(): void
    {
        $context = $this->context();

        foreach (['customer_unavailable', 'customer_refused', 'address_not_found', 'other'] as $index => $reason) {
            $this->attempt($context, [
                'attempt_number' => $index + 1,
                'status' => 'failed',
                'failure_reason' => $reason,
                'completed_at' => now(),
            ]);
        }

        $this->assertSame(4, DB::table('delivery_attempts')->count());
    }

    public function test_unsupported_and_uppercase_failure_reasons_are_rejected(): void
    {
        $context = $this->context();

        foreach (['weather', 'OTHER'] as $reason) {
            try {
                $this->attempt($context, [
                    'status' => 'failed',
                    'failure_reason' => $reason,
                    'completed_at' => now(),
                ]);
                $this->fail("Expected failure reason {$reason} rejection");
            } catch (QueryException $exception) {
                $this->assertStringContainsString(
                    'delivery_attempts_failure_reason_allowed_check',
                    $exception->getMessage(),
                );
            }
        }
    }

    public function test_null_failure_reason_remains_valid_for_non_failed_attempt(): void
    {
        $context = $this->context();

        $this->attempt($context, ['status' => 'out_for_delivery', 'failure_reason' => null]);

        $this->assertSame(1, DB::table('delivery_attempts')->whereNull('failure_reason')->count());
    }

    public function test_failed_attempt_still_requires_non_empty_reason(): void
    {
        $context = $this->context();

        $this->expectException(QueryException::class);

        $this->attempt($context, ['status' => 'failed', 'failure_reason' => '   ']);
    }

    public function test_created_at_is_not_null_and_defaults_when_omitted(): void
    {
        $context = $this->context();
        $column = collect(Schema::getColumns('delivery_audits'))->firstWhere('name', 'created_at');

        $this->assertFalse($column['nullable']);
        $this->assertStringContainsString('CURRENT_TIMESTAMP', strtoupper((string) $column['default']));

        DB::table('delivery_audits')->insert([
            'delivery_id' => $context['delivery_id'],
            'delivery_slot_reservation_id' => $context['reservation_id'],
            'actor_type' => 'system',
            'event_type' => 'test.default_timestamp',
        ]);

        $this->assertNotNull(DB::table('delivery_audits')->value('created_at'));
    }

    public function test_failed_migration_restores_original_null_timestamps_and_cleans_schema(): void
    {
        $migration = require database_path(
            'migrations/2026_12_04_192722_add_fulfilment_schema_integrity_constraints.php',
        );

        $migration->down();
        $context = $this->context();

        $nullAuditId = (int) DB::table('delivery_audits')->insertGetId([
            'delivery_id' => $context['delivery_id'],
            'delivery_slot_reservation_id' => $context['reservation_id'],
            'actor_type' => 'system',
            'event_type' => 'test.null_timestamp',
            'created_at' => null,
        ]);
        $keptAuditId = (int) DB::table('delivery_audits')->insertGetId([
            'delivery_id' => $context['delivery_id'],
            'delivery_slot_reservation_id' => $context['reservation_id'],
            'actor_type' => 'system',
            'event_type' => 'test.kept_timestamp',
            'created_at' => '2026-01-02 03:04:05',
        ]);

        DB::statement('CREATE INDEX `deliveries_id_reservation_unique` ON `deliveries` (`status`)');

        try {
            $migration->up();
            $this->fail('Expected conflicting index failure');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'deliveries_id_reservation_unique',
                $exception->getMessage(),
            );
        }

        $this->assertNotNull(
            collect(Schema::getIndexes('deliveries'))->firstWhere('name', 'deliveries_id_reservation_unique'),
        );
        $this->assertTrue(
            collect(Schema::getColumns('delivery_audits'))->firstWhere('name', 'created_at')['nullable'],
        );
        $this->assertNull(DB::table('delivery_audits')->where('id', $nullAuditId)->value('created_at'));
        $this->assertSame(
            '2026-01-02 03:04:05',
            DB::table('delivery_audits')->where('id', $keptAuditId)->value('created_at'),
        );
        $this->assertNull(
            collect(Schema::getForeignKeys('delivery_audits'))
                ->firstWhere('name', 'delivery_audits_delivery_reservation_foreign'),
        );
        $this->assertFalse($this->checkExists('delivery_attempts_failure_reason_allowed_check'));

        DB::statement('DROP INDEX `deliveries_id_reservation_unique` ON `deliveries`');

        $migration->up();

        $this->assertNotNull(
            collect(Schema::getIndexes('deliveries'))->firstWhere('name', 'deliveries_id_reservation_unique'),
        );
        $this->assertNotNull(DB::table('delivery_audits')->where('id', $nullAuditId)->value('created_at'));
        $this->assertSame(
            '2026-01-02 03:04:05',
            DB::table('delivery_audits')->where('id', $keptAuditId)->value('created_at'),
        );
    }

    public function test_failed_check_creation_cleans_schema_and_restores_null_timestamp(): void
    {
        $migration = require database_path(
            'migrations/2026_12_04_192722_add_fulfilment_schema_integrity_constraints.php',
        );

        $migration->down();
        $context = $this->context();

        $auditId = (int) DB::table('delivery_audits')->insertGetId([
            'delivery_id' => $context['delivery_id'],
            'delivery_slot_reservation_id' => $context['reservation_id'],
            'actor_type' => 'system',
            'event_type' => 'test.check_failure',
            'created_at' => null,
        ]);

        DB::statement(
            'ALTER TABLE `delivery_attempts` '
            .'ADD CONSTRAINT `delivery_attempts_failure_reason_allowed_check` '
            .'CHECK (`status` IS NOT NULL)',
        );

        try {
            $migration->up();
            $this->fail('Expected duplicate CHECK constraint failure');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'delivery_attempts_failure_reason_allowed_check',
                $exception->getMessage(),
            );
        }

        $this->assertTrue($this->checkExists('delivery_attempts_failure_reason_allowed_check'));
        $this->assertNull(
            collect(Schema::getForeignKeys('delivery_audits'))
                ->firstWhere('name', 'delivery_audits_delivery_reservation_foreign'),
        );
        $this->assertNull(
            collect(Schema::getIndexes('deliveries'))->firstWhere('name', 'deliveries_id_reservation_unique'),
        );
        $this->assertTrue(
            collect(Schema::getColumns('delivery_audits'))->firstWhere('name', 'created_at')['nullable'],
        );
        $this->assertNull(DB::table('delivery_audits')->where('id', $auditId)->value('created_at'));
        $this->assertSame(1, DB::table('delivery_audits')->where('id', $auditId)->count());

        DB::statement(
            'ALTER TABLE `delivery_attempts` '
            .'DROP CHECK `delivery_attempts_failure_reason_allowed_check`',
        );

        $migration->up();

        $this->assertTrue($this->checkExists('delivery_attempts_failure_reason_allowed_check'));
        $this->assertNotNull(
            collect(Schema::getForeignKeys('delivery_audits'))
                ->firstWhere('name', 'delivery_audits_delivery_reservation_foreign'),
        );
        $this->assertNotNull(
            collect(Schema::getIndexes('deliveries'))->firstWhere('name', 'deliveries_id_reservation_unique'),
        );
        $this->assertFalse(
            collect(Schema::getColumns('delivery_audits'))->firstWhere('name', 'created_at')['nullable'],
        );
        $this->assertNotNull(DB::table('delivery_audits')->where('id', $auditId)->value('created_at'));
    }

    public function test_migration_backfills_null_audit_created_at(): void
    {
        $migration = require database_path(
            'migrations/2026_12_04_192722_add_fulfilment_schema_integrity_constraints.php',
        );

        $migration->down();

        $context = $this->context();

        DB::table('delivery_audits')->insert([
            'delivery_id' => $context['delivery_id'],
            'delivery_slot_reservation_id' => $context['reservation_id'],
            'actor_type' => 'system',
            'event_type' => 'test.backfill',
            'created_at' => null,
        ]);

        $this->assertNull(DB::table('delivery_audits')->value('created_at'));

        $migration->up();

        $audit = DB::table('delivery_audits')->first();
        $column = collect(Schema::getColumns('delivery_audits'))->firstWhere('name', 'created_at');

        $this->assertNotNull($audit);
        $this->assertNotNull($audit->created_at);
        $this->assertFalse($column['nullable']);
        $this->assertStringContainsString('CURRENT_TIMESTAMP', strtoupper((string) $column['default']));
        $this->assertSame(1, DB::table('delivery_audits')->count());
    }

    public function test_migration_rollback_and_reapply_preserves_schema(): void
    {
        $migration = require database_path(
            'migrations/2026_12_04_192722_add_fulfilment_schema_integrity_constraints.php',
        );

        $migration->down();

        $this->assertTrue(
            collect(Schema::getColumns('delivery_audits'))->firstWhere('name', 'created_at')['nullable'],
        );
        $this->assertNull(
            collect(Schema::getIndexes('deliveries'))->firstWhere('name', 'deliveries_id_reservation_unique'),
        );
        $this->assertNull(
            collect(Schema::getForeignKeys('delivery_audits'))
                ->firstWhere('name', 'delivery_audits_delivery_reservation_foreign'),
        );
        $this->assertFalse($this->checkExists('delivery_attempts_failure_reason_allowed_check'));

        $migration->up();

        $this->assertFalse(
            collect(Schema::getColumns('delivery_audits'))->firstWhere('name', 'created_at')['nullable'],
        );
        $this->assertNotNull(
            collect(Schema::getIndexes('deliveries'))->firstWhere('name', 'deliveries_id_reservation_unique'),
        );
        $this->assertNotNull(
            collect(Schema::getForeignKeys('delivery_audits'))
                ->firstWhere('name', 'delivery_audits_delivery_reservation_foreign'),
        );
        $this->assertTrue($this->checkExists('delivery_attempts_failure_reason_allowed_check'));
    }

    private function checkExists(string $name): bool
    {
        return DB::selectOne(
            'SELECT COUNT(*) AS total FROM information_schema.CHECK_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = ?',
            [$name],
        )->total > 0;
    }

    /**
     * @return array{delivery_id: int, reservation_id: int, slot: DeliverySlot, delivery_person: User}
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
            'status' => 'out_for_delivery',
            'assigned_to_user_id' => $deliveryPerson->id,
        ]);

        return [
            'delivery_id' => $deliveryId,
            'reservation_id' => $reservationId,
            'slot' => $slot,
            'delivery_person' => $deliveryPerson,
        ];
    }

    /**
     * @param  array{delivery_id: int, reservation_id: int, slot: DeliverySlot, delivery_person: User}  $context
     * @param  array<string, mixed>  $overrides
     */
    private function audit(array $context, array $overrides = []): void
    {
        DB::table('delivery_audits')->insert([
            'delivery_id' => $context['delivery_id'],
            'delivery_slot_reservation_id' => $context['reservation_id'],
            'actor_type' => 'system',
            'event_type' => 'test.event',
            'created_at' => now(),
            ...$overrides,
        ]);
    }

    /**
     * @param  array{delivery_id: int, reservation_id: int, slot: DeliverySlot, delivery_person: User}  $context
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
            'performed_by_user_id' => $context['delivery_person']->id,
            'started_at' => now(),
            ...$overrides,
        ]);
    }

    private function dropAuditTriggers(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS `delivery_audits_append_only_update`');
        DB::unprepared('DROP TRIGGER IF EXISTS `delivery_audits_append_only_delete`');
    }

    private function createAuditTriggers(): void
    {
        DB::unprepared(
            'CREATE TRIGGER `delivery_audits_append_only_update` '
            .'BEFORE UPDATE ON `delivery_audits` FOR EACH ROW '
            ."SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'delivery_audits are append-only'",
        );

        DB::unprepared(
            'CREATE TRIGGER `delivery_audits_append_only_delete` '
            .'BEFORE DELETE ON `delivery_audits` FOR EACH ROW '
            ."SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'delivery_audits are append-only'",
        );
    }
}

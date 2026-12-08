<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver !== 'mysql') {
            throw new RuntimeException(
                "delivery_audits migration supports only mysql; unsupported driver [{$driver}].",
            );
        }

        Schema::create('delivery_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->nullable();
            $table->foreignId('delivery_slot_reservation_id')->nullable();
            $table->string('actor_type', 20);
            $table->foreignId('actor_user_id')->nullable();
            $table->string('event_type', 50);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('reason', 255)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(
                ['delivery_id', 'created_at'],
                'delivery_audits_delivery_id_created_at_index',
            );
            $table->index(
                ['delivery_slot_reservation_id', 'created_at'],
                'delivery_audits_reservation_id_created_at_index',
            );

            $table->foreign('delivery_id', 'delivery_audits_delivery_id_foreign')
                ->references('id')
                ->on('deliveries')
                ->restrictOnDelete();

            $table->foreign(
                'delivery_slot_reservation_id',
                'delivery_audits_delivery_slot_reservation_id_foreign',
            )
                ->references('id')
                ->on('delivery_slot_reservations')
                ->restrictOnDelete();

            $table->foreign('actor_user_id', 'delivery_audits_actor_user_id_foreign')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });

        try {
            DB::statement(
                'ALTER TABLE `delivery_audits` '
                .'ADD CONSTRAINT `delivery_audits_actor_type_check` '
                ."CHECK (CAST(`actor_type` AS BINARY) IN (CAST('admin' AS BINARY), CAST('delivery_person' AS BINARY), CAST('customer' AS BINARY), CAST('system' AS BINARY))), "
                .'ADD CONSTRAINT `delivery_audits_reference_check` '
                .'CHECK (`delivery_id` IS NOT NULL OR `delivery_slot_reservation_id` IS NOT NULL)',
            );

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
        } catch (Throwable $exception) {
            try {
                Schema::dropIfExists('delivery_audits');
            } catch (Throwable) {
                // Preserve the original CHECK failure.
            }

            throw $exception;
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_audits');
    }
};

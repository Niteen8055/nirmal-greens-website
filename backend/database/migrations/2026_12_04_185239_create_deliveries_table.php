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
                "deliveries migration supports only mysql; unsupported driver [{$driver}].",
            );
        }

        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_cycle_id');
            $table->unsignedTinyInteger('sequence_number');
            $table->foreignId('delivery_slot_reservation_id');
            $table->foreignId('assigned_microgreen_id');
            $table->decimal('quantity_grams', 8, 2);
            $table->foreignId('customer_address_id')->nullable();
            $table->json('address_snapshot');
            $table->string('status', 30);
            $table->foreignId('assigned_to_user_id')->nullable();
            $table->timestamp('packed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['subscription_cycle_id', 'sequence_number'],
                'deliveries_cycle_sequence_unique',
            );
            $table->unique('delivery_slot_reservation_id', 'deliveries_reservation_unique');
            $table->index(
                ['status', 'assigned_to_user_id'],
                'deliveries_status_assigned_to_user_id_index',
            );
            $table->index(
                ['status', 'sequence_number'],
                'deliveries_status_sequence_number_index',
            );

            $table->foreign(
                ['delivery_slot_reservation_id', 'subscription_cycle_id', 'sequence_number'],
                'deliveries_reservation_cycle_sequence_foreign',
            )
                ->references(['id', 'subscription_cycle_id', 'sequence_number'])
                ->on('delivery_slot_reservations')
                ->restrictOnDelete();

            $table->foreign(
                ['subscription_cycle_id', 'sequence_number'],
                'deliveries_cycle_variety_foreign',
            )
                ->references(['subscription_cycle_id', 'sort_order'])
                ->on('subscription_cycle_varieties')
                ->restrictOnDelete();

            $table->foreign('assigned_microgreen_id', 'deliveries_assigned_microgreen_id_foreign')
                ->references('id')
                ->on('microgreens')
                ->restrictOnDelete();

            $table->foreign('customer_address_id', 'deliveries_customer_address_id_foreign')
                ->references('id')
                ->on('customer_addresses')
                ->nullOnDelete();

            $table->foreign('assigned_to_user_id', 'deliveries_assigned_to_user_id_foreign')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });

        try {
            DB::statement(
                'ALTER TABLE `deliveries` '
                .'ADD CONSTRAINT `deliveries_sequence_number_check` '
                .'CHECK (`sequence_number` BETWEEN 1 AND 4), '
                .'ADD CONSTRAINT `deliveries_quantity_grams_check` '
                .'CHECK (`quantity_grams` > 0), '
                .'ADD CONSTRAINT `deliveries_status_check` '
                ."CHECK (`status` IN ('pending_scheduling', 'scheduled', 'packed', 'out_for_delivery', 'rescheduling_required', 'delivered'))",
            );
        } catch (Throwable $exception) {
            try {
                Schema::dropIfExists('deliveries');
            } catch (Throwable) {
                // Preserve the original CHECK failure.
            }

            throw $exception;
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('deliveries');
    }
};

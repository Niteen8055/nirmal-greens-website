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
                "delivery_slot_reservations migration supports only mysql; unsupported driver [{$driver}].",
            );
        }

        Schema::create('delivery_slot_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_cycle_id');
            $table->unsignedTinyInteger('sequence_number');
            $table->foreignId('delivery_slot_id');
            $table->string('status', 20);
            $table->timestamp('hold_expires_at');
            $table->timestamps();

            $table->unique(
                ['subscription_cycle_id', 'sequence_number'],
                'delivery_slot_reservations_cycle_sequence_unique',
            );
            $table->unique(
                ['id', 'subscription_cycle_id', 'sequence_number'],
                'delivery_slot_reservations_id_cycle_sequence_unique',
            );
            $table->unique(
                ['subscription_cycle_id', 'delivery_slot_id'],
                'delivery_slot_reservations_cycle_slot_unique',
            );
            $table->index('delivery_slot_id', 'delivery_slot_reservations_delivery_slot_id_index');
            $table->index(
                ['status', 'hold_expires_at'],
                'delivery_slot_reservations_status_expiry_index',
            );

            $table->foreign('subscription_cycle_id', 'delivery_slot_reservations_subscription_cycle_id_foreign')
                ->references('id')
                ->on('subscription_cycles')
                ->restrictOnDelete();

            $table->foreign('delivery_slot_id', 'delivery_slot_reservations_delivery_slot_id_foreign')
                ->references('id')
                ->on('delivery_slots')
                ->restrictOnDelete();

            $table->foreign(
                ['subscription_cycle_id', 'sequence_number'],
                'delivery_slot_reservations_cycle_variety_foreign',
            )
                ->references(['subscription_cycle_id', 'sort_order'])
                ->on('subscription_cycle_varieties')
                ->restrictOnDelete();
        });

        try {
            DB::statement(
                'ALTER TABLE `delivery_slot_reservations` '
                .'ADD CONSTRAINT `delivery_slot_reservations_sequence_number_check` '
                .'CHECK (`sequence_number` BETWEEN 1 AND 4), '
                .'ADD CONSTRAINT `delivery_slot_reservations_status_check` '
                ."CHECK (`status` IN ('held', 'confirmed', 'expired', 'released'))",
            );
        } catch (Throwable $exception) {
            try {
                Schema::dropIfExists('delivery_slot_reservations');
            } catch (Throwable) {
                // Preserve the original CHECK failure.
            }

            throw $exception;
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_slot_reservations');
    }
};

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
                "delivery_attempts migration supports only mysql; unsupported driver [{$driver}].",
            );
        }

        Schema::create('delivery_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id');
            $table->unsignedSmallInteger('attempt_number');
            $table->foreignId('delivery_slot_id');
            $table->string('status', 20);
            $table->string('failure_reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('performed_by_user_id');
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['delivery_id', 'attempt_number'],
                'delivery_attempts_delivery_attempt_number_unique',
            );
            $table->unique(
                ['id', 'delivery_id'],
                'delivery_attempts_id_delivery_id_unique',
            );
            $table->index(
                ['delivery_id', 'status'],
                'delivery_attempts_delivery_id_status_index',
            );
            $table->index('delivery_slot_id', 'delivery_attempts_delivery_slot_id_index');

            $table->foreign('delivery_id', 'delivery_attempts_delivery_id_foreign')
                ->references('id')
                ->on('deliveries')
                ->restrictOnDelete();

            $table->foreign('delivery_slot_id', 'delivery_attempts_delivery_slot_id_foreign')
                ->references('id')
                ->on('delivery_slots')
                ->restrictOnDelete();

            $table->foreign('performed_by_user_id', 'delivery_attempts_performed_by_user_id_foreign')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });

        try {
            DB::statement(
                'ALTER TABLE `delivery_attempts` '
                .'ADD CONSTRAINT `delivery_attempts_attempt_number_check` '
                .'CHECK (`attempt_number` > 0), '
                .'ADD CONSTRAINT `delivery_attempts_status_check` '
                ."CHECK (`status` IN ('out_for_delivery', 'failed', 'delivered', 'voided')), "
                .'ADD CONSTRAINT `delivery_attempts_failure_reason_check` '
                ."CHECK (`status` <> 'failed' OR (`failure_reason` IS NOT NULL AND TRIM(`failure_reason`) <> ''))",
            );
        } catch (Throwable $exception) {
            try {
                Schema::dropIfExists('delivery_attempts');
            } catch (Throwable) {
                // Preserve the original CHECK failure.
            }

            throw $exception;
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_attempts');
    }
};

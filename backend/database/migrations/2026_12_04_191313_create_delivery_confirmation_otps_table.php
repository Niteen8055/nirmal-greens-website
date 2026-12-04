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
                "delivery_confirmation_otps migration supports only mysql; unsupported driver [{$driver}].",
            );
        }

        Schema::create('delivery_confirmation_otps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id');
            $table->foreignId('delivery_attempt_id');
            $table->unsignedSmallInteger('generation_number');
            $table->string('recipient_email', 255);
            $table->string('code_hash', 255);
            $table->unsignedTinyInteger('attempts_count')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->foreignId('generated_by_user_id')->nullable();
            $table->timestamps();

            $table->unique(
                ['delivery_attempt_id', 'generation_number'],
                'delivery_confirmation_otps_attempt_generation_unique',
            );
            $table->index(
                ['delivery_id', 'delivery_attempt_id', 'consumed_at', 'invalidated_at'],
                'delivery_confirmation_otps_lookup_index',
            );

            $table->foreign('delivery_id', 'delivery_confirmation_otps_delivery_id_foreign')
                ->references('id')
                ->on('deliveries')
                ->restrictOnDelete();

            $table->foreign(
                ['delivery_attempt_id', 'delivery_id'],
                'delivery_confirmation_otps_attempt_delivery_foreign',
            )
                ->references(['id', 'delivery_id'])
                ->on('delivery_attempts')
                ->restrictOnDelete();

            $table->foreign('generated_by_user_id', 'delivery_confirmation_otps_generated_by_user_id_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        try {
            DB::statement(
                'ALTER TABLE `delivery_confirmation_otps` '
                .'ADD CONSTRAINT `delivery_confirmation_otps_generation_number_check` '
                .'CHECK (`generation_number` > 0), '
                .'ADD CONSTRAINT `delivery_confirmation_otps_attempts_count_check` '
                .'CHECK (`attempts_count` BETWEEN 0 AND 5)',
            );
        } catch (Throwable $exception) {
            try {
                Schema::dropIfExists('delivery_confirmation_otps');
            } catch (Throwable) {
                // Preserve the original CHECK failure.
            }

            throw $exception;
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_confirmation_otps');
    }
};

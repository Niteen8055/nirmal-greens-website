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
                "delivery_slots migration supports only mysql; unsupported driver [{$driver}].",
            );
        }

        Schema::create('delivery_slots', function (Blueprint $table) {
            $table->id();
            $table->date('delivery_date');
            $table->foreignId('delivery_window_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('capacity');
            $table->unsignedInteger('reserved_count')->default(0);
            $table->timestamps();

            $table->unique(['delivery_date', 'delivery_window_id']);
        });

        try {
            DB::statement(
                'ALTER TABLE `delivery_slots` '
                .'ADD CONSTRAINT `delivery_slots_capacity_positive_check` CHECK (`capacity` > 0), '
                .'ADD CONSTRAINT `delivery_slots_reserved_count_non_negative_check` CHECK (`reserved_count` >= 0), '
                .'ADD CONSTRAINT `delivery_slots_reserved_within_capacity_check` CHECK (`reserved_count` <= `capacity`)',
            );
        } catch (Throwable $exception) {
            try {
                Schema::dropIfExists('delivery_slots');
            } catch (Throwable) {
                // Preserve the original CHECK failure below.
            }

            throw $exception;
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_slots');
    }
};

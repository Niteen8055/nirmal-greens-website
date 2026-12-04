<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_schedule_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('booking_weekday');
            $table->time('cutoff_time')->nullable();
            $table->string('cutoff_condition', 20);
            $table->unsignedTinyInteger('target_week_offset')->default(1);
            $table->unsignedTinyInteger('target_weekday')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['booking_weekday', 'cutoff_condition']);
            $table->index(['booking_weekday', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_schedule_rules');
    }
};

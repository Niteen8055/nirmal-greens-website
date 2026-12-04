<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_cycle_varieties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_cycle_id');
            $table->foreignId('microgreen_id');
            $table->unsignedTinyInteger('sort_order');
            $table->decimal('grams_per_delivery', 8, 2);
            $table->timestamps();

            $table->unique(['subscription_cycle_id', 'microgreen_id'], 'subscription_cycle_varieties_cycle_microgreen_unique');
            $table->unique(['subscription_cycle_id', 'sort_order'], 'subscription_cycle_varieties_cycle_sort_unique');
            $table->index('microgreen_id');

            $table->foreign('subscription_cycle_id')->references('id')->on('subscription_cycles')->restrictOnDelete();
            $table->foreign('microgreen_id')->references('id')->on('microgreens')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_cycle_varieties');
    }
};

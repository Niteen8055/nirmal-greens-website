<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('subscription_plan_id')->nullable();
            $table->string('status', 30)->default('pending');
            $table->string('billing_mode', 20)->default('manual');
            $table->timestamp('started_at')->nullable();
            $table->date('next_cycle_due_on')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index('status');
            $table->index('next_cycle_due_on');
            $table->index('subscription_plan_id');

            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('subscription_plan_id')->references('id')->on('subscription_plans')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};

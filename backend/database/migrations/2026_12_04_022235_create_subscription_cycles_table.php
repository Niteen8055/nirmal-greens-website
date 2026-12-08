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
                "subscription_cycles migration supports only mysql; unsupported driver [{$driver}].",
            );
        }

        Schema::create('subscription_cycles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id');
            $table->foreignId('subscription_plan_id');
            $table->foreignId('delivery_window_id');
            $table->string('checkout_idempotency_key', 64)->nullable();
            $table->char('checkout_request_hash', 64)->nullable();
            $table->unsignedInteger('cycle_number');
            $table->string('plan_name_snapshot', 120);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->decimal('grams_per_delivery', 8, 2);
            $table->unsignedTinyInteger('deliveries_per_cycle');
            $table->unsignedTinyInteger('varieties_per_delivery');
            $table->unsignedTinyInteger('cycle_duration_days')->default(30);
            $table->timestamp('booking_at');
            $table->timestamp('paid_at')->nullable();
            $table->date('period_start_on')->nullable();
            $table->date('period_end_on')->nullable();
            $table->string('status', 50)->default('awaiting_payment');
            $table->timestamps();

            $table->unique(['subscription_id', 'cycle_number']);
            $table->unique('checkout_idempotency_key');
            $table->index('status');
            $table->index('subscription_plan_id');
            $table->index('delivery_window_id');

            $table->foreign('subscription_id')->references('id')->on('subscriptions')->restrictOnDelete();
            $table->foreign('subscription_plan_id')->references('id')->on('subscription_plans')->restrictOnDelete();
            $table->foreign('delivery_window_id')->references('id')->on('delivery_windows')->restrictOnDelete();
        });

        try {
            DB::statement(
                'ALTER TABLE `subscription_cycles` ADD CONSTRAINT `subscription_cycles_checkout_columns_paired_check` '
                .'CHECK ((`checkout_idempotency_key` IS NULL AND `checkout_request_hash` IS NULL) '
                .'OR (`checkout_idempotency_key` IS NOT NULL AND `checkout_request_hash` IS NOT NULL))',
            );
        } catch (Throwable $exception) {
            // MySQL DDL auto-commits, so drop the partially created table before retrying.
            try {
                Schema::dropIfExists('subscription_cycles');
            } catch (Throwable) {
                // Preserve the original CHECK failure below.
            }

            throw $exception;
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_cycles');
    }
};

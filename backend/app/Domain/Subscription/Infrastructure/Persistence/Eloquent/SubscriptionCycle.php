<?php

namespace App\Domain\Subscription\Infrastructure\Persistence\Eloquent;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\SubscriptionPlan;
use App\Domain\Scheduling\Infrastructure\Persistence\Eloquent\DeliveryWindow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'subscription_id',
    'subscription_plan_id',
    'delivery_window_id',
    'checkout_idempotency_key',
    'checkout_request_hash',
    'cycle_number',
    'plan_name_snapshot',
    'amount_minor',
    'currency',
    'grams_per_delivery',
    'deliveries_per_cycle',
    'varieties_per_delivery',
    'cycle_duration_days',
    'booking_at',
    'paid_at',
    'period_start_on',
    'period_end_on',
    'status',
])]
class SubscriptionCycle extends Model
{
    protected $table = 'subscription_cycles';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cycle_number' => 'integer',
            'amount_minor' => 'integer',
            'grams_per_delivery' => 'decimal:2',
            'deliveries_per_cycle' => 'integer',
            'varieties_per_delivery' => 'integer',
            'cycle_duration_days' => 'integer',
            'booking_at' => 'datetime',
            'paid_at' => 'datetime',
            'period_start_on' => 'date',
            'period_end_on' => 'date',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function deliveryWindow(): BelongsTo
    {
        return $this->belongsTo(DeliveryWindow::class, 'delivery_window_id');
    }

    public function varieties(): HasMany
    {
        return $this->hasMany(SubscriptionCycleVariety::class);
    }

    #[Scope]
    protected function awaitingPayment(Builder $query): void
    {
        $query->where('status', 'awaiting_payment');
    }
}

<?php

namespace App\Domain\Subscription\Infrastructure\Persistence\Eloquent;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\Microgreen;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'subscription_cycle_id',
    'microgreen_id',
    'sort_order',
    'grams_per_delivery',
])]
class SubscriptionCycleVariety extends Model
{
    protected $table = 'subscription_cycle_varieties';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'grams_per_delivery' => 'decimal:2',
        ];
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(SubscriptionCycle::class, 'subscription_cycle_id');
    }

    public function microgreen(): BelongsTo
    {
        return $this->belongsTo(Microgreen::class);
    }
}

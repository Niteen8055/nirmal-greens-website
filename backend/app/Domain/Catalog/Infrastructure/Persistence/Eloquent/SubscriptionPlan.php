<?php

namespace App\Domain\Catalog\Infrastructure\Persistence\Eloquent;

use Database\Factories\SubscriptionPlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

#[UseFactory(SubscriptionPlanFactory::class)]
#[Fillable([
    'code',
    'name',
    'description',
    'price_minor',
    'currency',
    'grams_per_delivery',
    'deliveries_per_cycle',
    'varieties_per_delivery',
    'billing_interval_months',
    'is_active',
    'sort_order',
])]
class SubscriptionPlan extends Model
{
    protected $table = 'subscription_plans';

    /** @use HasFactory<SubscriptionPlanFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (SubscriptionPlan $plan): void {
            if ($plan->price_minor <= 0) {
                throw new InvalidArgumentException('Plan price must be greater than zero.');
            }

            if ((float) $plan->grams_per_delivery <= 0) {
                throw new InvalidArgumentException('Plan weight must be greater than zero.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_minor' => 'integer',
            'grams_per_delivery' => 'decimal:2',
            'deliveries_per_cycle' => 'integer',
            'varieties_per_delivery' => 'integer',
            'billing_interval_months' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }
}

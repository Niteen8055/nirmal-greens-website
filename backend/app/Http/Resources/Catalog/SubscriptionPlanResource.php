<?php

namespace App\Http\Resources\Catalog;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\SubscriptionPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionPlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SubscriptionPlan $plan */
        $plan = $this->resource;

        return [
            'id' => $plan->id,
            'code' => $plan->code,
            'name' => $plan->name,
            'description' => $plan->description,
            'price_minor' => $plan->price_minor,
            'currency' => $plan->currency,
            'grams_per_delivery' => $plan->grams_per_delivery,
            'deliveries_per_cycle' => $plan->deliveries_per_cycle,
            'varieties_per_delivery' => $plan->varieties_per_delivery,
            'billing_interval_months' => $plan->billing_interval_months,
        ];
    }
}

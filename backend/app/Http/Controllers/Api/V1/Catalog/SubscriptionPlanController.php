<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\SubscriptionPlan;
use App\Http\Controllers\Controller;
use App\Http\Resources\Catalog\SubscriptionPlanResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SubscriptionPlanController extends Controller
{
    public function __invoke(): AnonymousResourceCollection
    {
        $plans = SubscriptionPlan::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return SubscriptionPlanResource::collection($plans);
    }
}

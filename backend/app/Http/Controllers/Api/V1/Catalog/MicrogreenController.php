<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\Microgreen;
use App\Http\Controllers\Controller;
use App\Http\Resources\Catalog\MicrogreenResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MicrogreenController extends Controller
{
    public function __invoke(): AnonymousResourceCollection
    {
        $microgreens = Microgreen::query()
            ->available()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return MicrogreenResource::collection($microgreens);
    }
}

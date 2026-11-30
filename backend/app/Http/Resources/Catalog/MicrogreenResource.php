<?php

namespace App\Http\Resources\Catalog;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\Microgreen;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MicrogreenResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Microgreen $microgreen */
        $microgreen = $this->resource;

        return [
            'id' => $microgreen->id,
            'name' => $microgreen->name,
            'slug' => $microgreen->slug,
            'description' => $microgreen->description,
        ];
    }
}

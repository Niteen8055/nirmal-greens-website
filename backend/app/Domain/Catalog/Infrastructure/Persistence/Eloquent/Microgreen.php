<?php

namespace App\Domain\Catalog\Infrastructure\Persistence\Eloquent;

use Database\Factories\MicrogreenFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[UseFactory(MicrogreenFactory::class)]
#[Fillable(['name', 'slug', 'description', 'is_available', 'sort_order'])]
class Microgreen extends Model
{
    protected $table = 'microgreens';

    /** @use HasFactory<MicrogreenFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_available' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    #[Scope]
    protected function available(Builder $query): void
    {
        $query->where('is_available', true);
    }
}

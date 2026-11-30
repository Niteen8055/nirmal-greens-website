<?php

namespace App\Domain\Identity\Infrastructure\Persistence\Eloquent;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'label',
    'contact_name',
    'contact_phone',
    'address_line_1',
    'address_line_2',
    'landmark',
    'area',
    'city',
    'state',
    'postal_code',
    'country_code',
    'latitude',
    'longitude',
    'is_default',
])]
class CustomerAddress extends Model
{
    protected $table = 'customer_addresses';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_default' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

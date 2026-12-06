<?php

namespace App\Domain\Fulfilment\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'delivery_id',
    'delivery_slot_reservation_id',
    'actor_type',
    'actor_user_id',
    'event_type',
    'old_values',
    'new_values',
    'reason',
])]
class DeliveryAudit extends Model
{
    protected $table = 'delivery_audits';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }
}

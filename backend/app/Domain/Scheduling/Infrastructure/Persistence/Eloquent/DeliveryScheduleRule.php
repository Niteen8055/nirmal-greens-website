<?php

namespace App\Domain\Scheduling\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'booking_weekday',
    'cutoff_time',
    'cutoff_condition',
    'target_week_offset',
    'target_weekday',
    'is_active',
])]
class DeliveryScheduleRule extends Model
{
    protected $table = 'delivery_schedule_rules';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'booking_weekday' => 'integer',
            'target_week_offset' => 'integer',
            'target_weekday' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }
}

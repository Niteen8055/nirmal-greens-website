<?php

namespace App\Domain\Scheduling\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

#[Fillable(['delivery_date', 'delivery_window_id', 'capacity', 'reserved_count'])]
class DeliverySlot extends Model
{
    protected $table = 'delivery_slots';

    protected static function booted(): void
    {
        static::saving(function (DeliverySlot $slot): void {
            $capacity = (int) $slot->capacity;
            $reserved = (int) ($slot->reserved_count ?? 0);

            if ($capacity <= 0) {
                throw new InvalidArgumentException('Delivery slot capacity must be greater than zero.');
            }

            if ($reserved < 0 || $reserved > $capacity) {
                throw new InvalidArgumentException('Reserved count must be between zero and capacity.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'delivery_date' => 'date',
            'capacity' => 'integer',
            'reserved_count' => 'integer',
        ];
    }

    public function window(): BelongsTo
    {
        return $this->belongsTo(DeliveryWindow::class, 'delivery_window_id');
    }

    public function availableCapacity(): int
    {
        return max(0, (int) $this->capacity - (int) $this->reserved_count);
    }

    #[Scope]
    protected function available(Builder $query): void
    {
        $query->whereColumn('reserved_count', '<', 'capacity');
    }
}

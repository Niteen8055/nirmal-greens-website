<?php

namespace App\Console\Commands;

use App\Domain\Fulfilment\Application\ExpireOverdueDeliverySlotReservations;
use Illuminate\Console\Command;

class ExpireOverdueSlotReservations extends Command
{
    protected $signature = 'reservations:expire-overdue';

    protected $description = 'Expire delivery slot reservation holds past their expiry time';

    public function handle(ExpireOverdueDeliverySlotReservations $expiry): int
    {
        $report = $expiry->handle();

        $this->info(sprintf(
            'Processed %d cycle(s); expired %d; failed %d.',
            $report['processed'],
            count($report['expired']),
            count($report['failed']),
        ));

        foreach ($report['failed'] as $failure) {
            $this->error("Cycle {$failure['cycle_id']} failed: {$failure['reason']}");
        }

        return $report['failed'] === [] ? self::SUCCESS : self::FAILURE;
    }
}

<?php

namespace App\Domain\Fulfilment\Application;

enum ReservationSetStatus: string
{
    case Held = 'held';
    case Confirmed = 'confirmed';
    case Expired = 'expired';
    case Released = 'released';
    case Incomplete = 'incomplete';
    case Inconsistent = 'inconsistent';
}

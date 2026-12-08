<?php

namespace App\Domain\Fulfilment\Application;

enum ReservationLifecycleOutcome: string
{
    case Confirmed = 'confirmed';
    case AlreadyConfirmed = 'already_confirmed';
    case Released = 'released';
    case AlreadyReleased = 'already_released';
    case Expired = 'expired';
    case AlreadyExpired = 'already_expired';
    case LatePaymentPendingScheduling = 'late_payment_pending_scheduling';
    case AlreadyPendingScheduling = 'already_pending_scheduling';
    case PaymentAfterHoldExpired = 'payment_after_hold_expired';
    case FailedPaymentTerminal = 'failed_payment_terminal';
    case IntegrityConflict = 'integrity_conflict';
}

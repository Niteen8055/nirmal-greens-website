<?php

namespace App\Domain\Fulfilment\Application;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * @internal Only verified payment callers may construct this value object.
 */
final readonly class PaymentCapture
{
    private function __construct(
        private string $paymentReference,
        private DateTimeImmutable $capturedAtUtc,
    ) {}

    public static function fromVerifiedCapture(
        string $paymentReference,
        DateTimeImmutable $capturedAtUtc,
    ): self {
        $paymentReference = trim($paymentReference);

        if ($paymentReference === '' || mb_strlen($paymentReference) > 255) {
            throw new InvalidArgumentException('Payment reference must be between 1 and 255 characters.');
        }

        return new self(
            $paymentReference,
            $capturedAtUtc->setTimezone(new DateTimeZone('UTC')),
        );
    }

    public function paymentReference(): string
    {
        return $this->paymentReference;
    }

    public function capturedAtUtc(): DateTimeImmutable
    {
        return $this->capturedAtUtc;
    }

    public function isBefore(DateTimeImmutable $instant): bool
    {
        return $this->capturedAtUtc < $instant->setTimezone(new DateTimeZone('UTC'));
    }
}

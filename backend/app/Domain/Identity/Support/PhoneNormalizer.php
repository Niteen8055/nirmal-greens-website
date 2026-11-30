<?php

namespace App\Domain\Identity\Support;

use Illuminate\Validation\ValidationException;

final class PhoneNormalizer
{
    public static function normalize(?string $phone, string $field = 'phone'): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone);

        if (strlen($digits) === 10) {
            $digits = '91'.$digits;
        }

        if (strlen($digits) < 10 || strlen($digits) > 15) {
            throw ValidationException::withMessages([
                $field => 'Enter a valid phone number.',
            ]);
        }

        return '+'.$digits;
    }
}

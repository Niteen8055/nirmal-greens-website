<?php

namespace App\Domain\Identity\Application;

use App\Domain\Identity\Infrastructure\Persistence\Eloquent\OtpChallenge;
use App\Domain\Identity\Support\PhoneNormalizer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

final class VerifyOtp
{
    public function handle(
        string $email,
        string $code,
        ?string $name,
        ?string $phone,
    ): User {
        $email = Str::lower(trim($email));
        $phone = PhoneNormalizer::normalize($phone);
        $failure = null;

        $user = DB::transaction(function () use ($email, $code, $name, $phone, &$failure): ?User {
            $challenge = OtpChallenge::query()
                ->where('identifier_type', 'email')
                ->where('identifier', $email)
                ->where('purpose', 'auth')
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $challenge || $challenge->attempts >= $challenge->max_attempts) {
                $failure = ValidationException::withMessages([
                    'code' => 'The code is invalid or has expired.',
                ]);

                return null;
            }

            if (! Hash::check($code, $challenge->code_hash)) {
                $challenge->increment('attempts');
                $failure = ValidationException::withMessages([
                    'code' => 'The code is invalid or has expired.',
                ]);

                return null;
            }

            $challenge->forceFill(['consumed_at' => now()])->save();

            $user = User::withTrashed()->where('email', $email)->first();

            if ($user?->trashed() || ($user && $user->status !== 'active')) {
                $failure = ValidationException::withMessages([
                    'email' => 'This account is unavailable.',
                ]);

                return null;
            }

            if (! $user) {
                $name = trim((string) $name);

                if ($name === '') {
                    $failure = ValidationException::withMessages([
                        'name' => 'The name field is required for new accounts.',
                    ]);

                    return null;
                }

                if ($phone && User::withTrashed()->where('phone', $phone)->exists()) {
                    $failure = ValidationException::withMessages([
                        'phone' => 'This phone number is already in use.',
                    ]);

                    return null;
                }

                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'phone' => $phone,
                    'password' => null,
                    'email_verified_at' => now(),
                    'status' => 'active',
                ]);
            } elseif ($phone && ! $user->phone) {
                if (User::withTrashed()->where('phone', $phone)->exists()) {
                    $failure = ValidationException::withMessages([
                        'phone' => 'This phone number is already in use.',
                    ]);

                    return null;
                }

                $user->forceFill(['phone' => $phone])->save();
            }

            if (! $user->email_verified_at) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            if (! $user->hasAnyRole(['super_admin', 'operations_admin', 'support_admin'])) {
                $user->assignRole(Role::findOrCreate('customer', 'web'));
            }

            return $user;
        });

        if ($failure) {
            throw $failure;
        }

        return $user;
    }
}

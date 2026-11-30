<?php

namespace App\Domain\Identity\Application;

use App\Domain\Identity\Infrastructure\Mail\OtpCodeMail;
use App\Domain\Identity\Infrastructure\Persistence\Eloquent\OtpChallenge;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

final class RequestOtp
{
    public function handle(string $email, ?string $requestIp): void
    {
        $email = Str::lower(trim($email));

        $latest = OtpChallenge::query()
            ->where('identifier_type', 'email')
            ->where('identifier', $email)
            ->where('purpose', 'auth')
            ->latest('id')
            ->first();

        if ($latest && $latest->last_sent_at->gt(now()->subSeconds(60))) {
            abort(429, 'Please wait before requesting another code.');
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = now()->addMinutes(10);

        DB::transaction(function () use ($email, $code, $expiresAt, $requestIp): void {
            OtpChallenge::query()
                ->where('identifier_type', 'email')
                ->where('identifier', $email)
                ->where('purpose', 'auth')
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            OtpChallenge::create([
                'identifier_type' => 'email',
                'identifier' => $email,
                'purpose' => 'auth',
                'code_hash' => Hash::make($code),
                'expires_at' => $expiresAt,
                'attempts' => 0,
                'max_attempts' => 5,
                'last_sent_at' => now(),
                'request_ip' => $requestIp,
            ]);
        });

        Mail::to($email)->send(new OtpCodeMail($code, $expiresAt));
    }
}

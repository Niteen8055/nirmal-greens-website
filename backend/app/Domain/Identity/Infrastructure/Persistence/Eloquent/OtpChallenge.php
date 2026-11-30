<?php

namespace App\Domain\Identity\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'identifier_type',
    'identifier',
    'purpose',
    'code_hash',
    'expires_at',
    'attempts',
    'max_attempts',
    'last_sent_at',
    'consumed_at',
    'request_ip',
])]
class OtpChallenge extends Model
{
    protected $table = 'otp_challenges';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'consumed_at' => 'datetime',
            'attempts' => 'integer',
            'max_attempts' => 'integer',
        ];
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('consumed_at')->where('expires_at', '>', now());
    }
}

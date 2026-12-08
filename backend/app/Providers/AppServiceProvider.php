<?php

namespace App\Providers;

use App\Domain\Fulfilment\Application\Contracts\DeliveryAuditWriter;
use App\Domain\Fulfilment\Application\Contracts\DeliverySlotReservationStore;
use App\Domain\Fulfilment\Infrastructure\Persistence\Eloquent\EloquentDeliveryAuditWriter;
use App\Domain\Fulfilment\Infrastructure\Persistence\Eloquent\EloquentDeliverySlotReservationStore;
use App\Domain\Identity\Infrastructure\Persistence\Eloquent\CustomerAddress;
use App\Policies\CustomerAddressPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DeliveryAuditWriter::class, EloquentDeliveryAuditWriter::class);
        $this->app->bind(DeliverySlotReservationStore::class, EloquentDeliverySlotReservationStore::class);
    }

    public function boot(): void
    {
        Gate::policy(CustomerAddress::class, CustomerAddressPolicy::class);

        RateLimiter::for('otp-request', function (Request $request) {
            $email = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(1)->by('otp-request-email:'.$email),
                Limit::perHour(5)->by('otp-request-email-hour:'.$email),
                Limit::perMinute(10)->by('otp-request-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('otp-verify', function (Request $request) {
            $email = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(5)->by('otp-verify-email:'.$email),
                Limit::perMinute(20)->by('otp-verify-ip:'.$request->ip()),
            ];
        });
    }
}

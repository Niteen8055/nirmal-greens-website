<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Catalog\MicrogreenController;
use App\Http\Controllers\Api\V1\Catalog\SubscriptionPlanController;
use App\Http\Controllers\Api\V1\CustomerAddressController;
use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('/v1/health', HealthController::class)
    ->name('api.v1.health');

Route::prefix('v1/catalog')->group(function (): void {
    Route::get('/microgreens', MicrogreenController::class)
        ->name('api.v1.catalog.microgreens.index');

    Route::get('/subscription-plans', SubscriptionPlanController::class)
        ->name('api.v1.catalog.subscription-plans.index');
});

Route::prefix('v1/auth')->group(function (): void {
    Route::post('/otp/request', [AuthController::class, 'requestOtp'])
        ->middleware('throttle:otp-request')
        ->name('api.v1.auth.otp.request');

    Route::post('/otp/verify', [AuthController::class, 'verifyOtp'])
        ->middleware('throttle:otp-verify')
        ->name('api.v1.auth.otp.verify');

    Route::post('/logout', [AuthController::class, 'logout'])
        ->middleware('auth:sanctum')
        ->name('api.v1.auth.logout');

    Route::get('/me', [AuthController::class, 'me'])
        ->middleware('auth:sanctum')
        ->name('api.v1.auth.me');
});

Route::prefix('v1/customer')
    ->middleware('auth:sanctum')
    ->group(function (): void {
        Route::get('/addresses', [CustomerAddressController::class, 'index'])
            ->name('api.v1.customer.addresses.index');

        Route::post('/addresses', [CustomerAddressController::class, 'store'])
            ->name('api.v1.customer.addresses.store');

        Route::patch('/addresses/{address}', [CustomerAddressController::class, 'update'])
            ->name('api.v1.customer.addresses.update');
    });

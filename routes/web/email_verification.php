<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Vendor\LaravelAuthentication\Support\RouteConfig;
use Vendor\LaravelAuthentication\Http\Controllers\EmailVerificationController;

/*
|--------------------------------------------------------------------------
| Email Verification
|--------------------------------------------------------------------------
| Signed verification links can be completed before login when
| require_email_verify blocks unverified sessions.
*/

Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name(RouteConfig::name('verification.verify'));

Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])
        ->name(RouteConfig::name('verification.notice'));

    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware(['throttle:6,1'])
        ->name(RouteConfig::name('verification.send'));
});

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Vendor\LaravelAuthentication\Support\RouteConfig;
use Vendor\LaravelAuthentication\Http\Controllers\SocialAuthController;

/*
|--------------------------------------------------------------------------
| Social / OAuth Login — Guest only, feature-gated
|--------------------------------------------------------------------------
*/

if (config('authentication.features.social.enabled', true)) {
    Route::get('/auth/social/link/confirm', [SocialAuthController::class, 'confirmLink'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name(RouteConfig::name('social.link.confirm'));

    Route::middleware('guest')->group(function () {
        Route::get('/auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])
            ->name(RouteConfig::name('social.redirect'));

        Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])
            ->name(RouteConfig::name('social.callback'));
    });
}

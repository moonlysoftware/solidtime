<?php

declare(strict_types=1);

use Extensions\SSO\App\Http\Controllers\SSOController;
use Illuminate\Support\Facades\Route;

// "moonly" is the provider key. It is part of the redirect URI that is registered at the identity provider.
Route::middleware(['web', 'guest', 'throttle:60,1'])
    ->prefix('sso/moonly')
    ->name('sso.')
    ->group(function (): void {
        Route::get('redirect', [SSOController::class, 'redirect'])->name('redirect');
        Route::get('callback', [SSOController::class, 'callback'])->name('callback');
    });

<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProviderController;
use Illuminate\Support\Facades\Route;

/*
| Versioned API surface. Authentication works in two modes from the same routes:
| a browser SPA gets a stateful session cookie, and a mobile client sends the
| bearer token returned by the same response.
*/

Route::prefix('v1')->group(function (): void {
    Route::middleware('throttle:auth')->group(function (): void {
        Route::post('auth/register', [AuthController::class, 'register'])->name('auth.register');
        Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
        Route::post('auth/token', [AuthController::class, 'token'])->name('auth.token');
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        Route::middleware('provider.access')->group(function (): void {
            Route::get('providers/{provider}', [ProviderController::class, 'show'])->name('providers.show');
        });
    });
});

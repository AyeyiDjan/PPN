<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CircleController;
use App\Http\Controllers\Api\V1\ContactController;
use App\Http\Controllers\Api\V1\InteractionController;
use App\Http\Controllers\Api\V1\TagController;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', function () {
        return ApiResponse::success([
            'app' => config('app.name', 'PPN'),
            'version' => 'v1',
            'timestamp' => now()->toIso8601String(),
        ], 'Service healthy.');
    });

    Route::prefix('auth')->group(function (): void {
        // Public Authentication Endpoints (NFR-01: no public registration routes)
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:auth-password-reset');
        Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:auth-password-reset');

        // Authenticated (Lock-Aware)
        Route::middleware('auth.api:allow-locked')->group(function (): void {
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/unlock', [AuthController::class, 'unlock']);
            Route::post('/logout', [AuthController::class, 'logout']);
        });

        // Authenticated & Unlocked
        Route::middleware('auth.api')->group(function (): void {
            Route::post('/lock', [AuthController::class, 'lock']);
            Route::post('/logout-all', [AuthController::class, 'logoutAll']);
            Route::put('/profile', [AuthController::class, 'updateProfile']);
            Route::put('/password', [AuthController::class, 'updatePassword']);
            Route::put('/session-timeout', [AuthController::class, 'updateSessionTimeout']);
            Route::get('/sessions', [AuthController::class, 'sessions']);
            Route::delete('/sessions/{id}', [AuthController::class, 'revokeSession'])->whereNumber('id');
        });
    });

    Route::middleware('auth.api')->group(function (): void {
        Route::prefix('circles')->group(function (): void {
            Route::get('/', [CircleController::class, 'index']);
            Route::post('/', [CircleController::class, 'store']);
            Route::get('/{circle}', [CircleController::class, 'show'])->whereNumber('circle');
            Route::match(['put', 'patch'], '/{circle}', [CircleController::class, 'update'])->whereNumber('circle');
            Route::delete('/{circle}', [CircleController::class, 'destroy'])->whereNumber('circle');
        });

        Route::prefix('tags')->group(function (): void {
            Route::get('/', [TagController::class, 'index']);
            Route::post('/', [TagController::class, 'store']);
            Route::get('/{tag}', [TagController::class, 'show'])->whereNumber('tag');
            Route::match(['put', 'patch'], '/{tag}', [TagController::class, 'update'])->whereNumber('tag');
            Route::delete('/{tag}', [TagController::class, 'destroy'])->whereNumber('tag');
        });

        Route::prefix('contacts')->group(function (): void {
            Route::get('/', [ContactController::class, 'index']);
            Route::get('/search', [ContactController::class, 'search']);
            Route::post('/', [ContactController::class, 'store']);
            Route::get('/{contact}', [ContactController::class, 'show'])->whereNumber('contact');
            Route::match(['put', 'patch'], '/{contact}', [ContactController::class, 'update'])->whereNumber('contact');
            Route::delete('/{contact}', [ContactController::class, 'destroy'])->whereNumber('contact');
            Route::post('/{contact}/photo', [ContactController::class, 'uploadPhoto'])->whereNumber('contact');
            Route::get('/{contact}/photo', [ContactController::class, 'showPhoto'])->whereNumber('contact');
            Route::delete('/{contact}/photo', [ContactController::class, 'deletePhoto'])->whereNumber('contact');
        });

        Route::prefix('interactions')->group(function (): void {
            Route::get('/', [InteractionController::class, 'index']);
            Route::post('/', [InteractionController::class, 'store']);
            Route::get('/{interaction}', [InteractionController::class, 'show'])->whereNumber('interaction');
            Route::match(['put', 'patch'], '/{interaction}', [InteractionController::class, 'update'])->whereNumber('interaction');
            Route::delete('/{interaction}', [InteractionController::class, 'destroy'])->whereNumber('interaction');
        });
    });
});

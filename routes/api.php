<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CircleController;
use App\Http\Controllers\Api\V1\ContactController;
use App\Http\Controllers\Api\V1\ContactImportController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\InteractionController;
use App\Http\Controllers\Api\V1\NetworkMapController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ReconnectController;
use App\Http\Controllers\Api\V1\RelationshipController;
use App\Http\Controllers\Api\V1\RelationshipTypeController;
use App\Http\Controllers\Api\V1\ReminderController;
use App\Http\Controllers\Api\V1\SearchController;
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
    })->middleware('throttle:api-health');

    Route::prefix('auth')->group(function (): void {
        // Public Authentication Endpoints (NFR-01: no public registration routes)
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:auth-password-reset');
        Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:auth-password-reset');

        // Authenticated (Lock-Aware)
        Route::middleware(['auth.api:allow-locked', 'throttle:api-authenticated'])->group(function (): void {
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/unlock', [AuthController::class, 'unlock'])->middleware('throttle:auth-unlock');
            Route::post('/logout', [AuthController::class, 'logout']);
        });

        // Authenticated & Unlocked
        Route::middleware(['auth.api', 'throttle:api-authenticated'])->group(function (): void {
            Route::post('/lock', [AuthController::class, 'lock']);
            Route::post('/logout-all', [AuthController::class, 'logoutAll']);
            Route::put('/profile', [AuthController::class, 'updateProfile'])->middleware('throttle:auth-unlock');
            Route::put('/password', [AuthController::class, 'updatePassword'])->middleware('throttle:auth-unlock');
            Route::put('/session-timeout', [AuthController::class, 'updateSessionTimeout']);
            Route::get('/sessions', [AuthController::class, 'sessions']);
            Route::delete('/sessions/{id}', [AuthController::class, 'revokeSession'])->whereNumber('id');
        });
    });

    Route::middleware(['auth.api', 'throttle:api-authenticated'])->group(function (): void {
        Route::prefix('dashboard')->group(function (): void {
            Route::get('/stats', [DashboardController::class, 'stats']);
            Route::get('/highlight', [DashboardController::class, 'highlight']);
            Route::get('/contacts-stat', [DashboardController::class, 'contactsStat']);
            Route::get('/reconnect-stat', [DashboardController::class, 'reconnectStat']);
            Route::get('/activity', [DashboardController::class, 'activity']);
            Route::get('/upcoming', [DashboardController::class, 'upcoming']);
            Route::get('/circles-overview', [DashboardController::class, 'circlesOverview']);
            Route::get('/network-breakdown', [DashboardController::class, 'networkBreakdown']);
        });

        Route::get('/search', [SearchController::class, 'index']);
        Route::get('/notifications', [NotificationController::class, 'index']);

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
            Route::get('/options', [ContactController::class, 'options']);
            Route::match(['get', 'post'], '/export', [ContactImportController::class, 'export']);
            Route::get('/import/template', [ContactImportController::class, 'downloadTemplate']);
            Route::post('/import/prepare', [ContactImportController::class, 'prepare']);
            Route::post('/import/batches/{batchId}/chunk', [ContactImportController::class, 'processChunk'])
                ->whereUuid('batchId')
                ->withoutMiddleware('throttle:api-authenticated')
                ->middleware('throttle:api-import-chunk');
            Route::delete('/import/batches/{batchId}', [ContactImportController::class, 'cancelBatch'])->whereUuid('batchId');
            Route::post('/import', [ContactImportController::class, 'import']);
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

        Route::prefix('reminders')->group(function (): void {
            Route::get('/', [ReminderController::class, 'index']);
            Route::get('/calendar.ics', [ReminderController::class, 'calendarIcs']);
            Route::post('/', [ReminderController::class, 'store']);
            Route::get('/{reminder}', [ReminderController::class, 'show'])->whereNumber('reminder');
            Route::get('/{reminder}/invite.ics', [ReminderController::class, 'inviteIcs'])->whereNumber('reminder');
            Route::match(['put', 'patch'], '/{reminder}', [ReminderController::class, 'update'])->whereNumber('reminder');
            Route::post('/{reminder}/send-email', [ReminderController::class, 'sendEmail'])->whereNumber('reminder');
            Route::post('/{reminder}/complete', [ReminderController::class, 'complete'])->whereNumber('reminder');
            Route::post('/{reminder}/reopen', [ReminderController::class, 'reopen'])->whereNumber('reminder');
            Route::post('/{reminder}/dismiss', [ReminderController::class, 'dismiss'])->whereNumber('reminder');
            Route::delete('/{reminder}', [ReminderController::class, 'destroy'])->whereNumber('reminder');
        });

        Route::prefix('reconnect')->group(function (): void {
            Route::get('/', [ReconnectController::class, 'index']);
            Route::post('/checkins', [ReconnectController::class, 'processCheckin']);
            Route::post('/send-weekly-digest', [ReconnectController::class, 'sendWeeklyDigest']);
            Route::post('/{contact}/send-email', [ReconnectController::class, 'sendContactEmail'])->whereNumber('contact');
            Route::patch('/{contact}/cadence', [ReconnectController::class, 'updateCadence'])->whereNumber('contact');
        });

        Route::prefix('relationships')->group(function (): void {
            Route::get('/', [RelationshipController::class, 'index']);
            Route::post('/', [RelationshipController::class, 'store']);
            Route::get('/{relationship}', [RelationshipController::class, 'show'])->whereNumber('relationship');
            Route::match(['put', 'patch'], '/{relationship}', [RelationshipController::class, 'update'])->whereNumber('relationship');
            Route::delete('/{relationship}', [RelationshipController::class, 'destroy'])->whereNumber('relationship');
        });

        Route::prefix('relationship-types')->group(function (): void {
            Route::get('/', [RelationshipTypeController::class, 'index']);
            Route::post('/', [RelationshipTypeController::class, 'store']);
            Route::get('/{relationshipType}', [RelationshipTypeController::class, 'show'])->whereNumber('relationshipType');
            Route::match(['put', 'patch'], '/{relationshipType}', [RelationshipTypeController::class, 'update'])->whereNumber('relationshipType');
            Route::delete('/{relationshipType}', [RelationshipTypeController::class, 'destroy'])->whereNumber('relationshipType');
        });

        Route::prefix('network')->group(function (): void {
            Route::get('/map', [NetworkMapController::class, 'map']);
            Route::get('/path', [NetworkMapController::class, 'path']);
        });
    });
});

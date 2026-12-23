<?php

use App\Http\Controllers\Api\CollectController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\SiteConfigController;
use App\Http\Controllers\Api\TrackEventController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // No rate limiter: it uses the cache, which this endpoint must be able to report as broken.
    Route::get('health', HealthController::class)->name('health');

    // Public: called by tracker.js. Identified by public ID, authorised by domain.
    Route::post('collect', CollectController::class)
        ->middleware(['payload.limit', 'throttle:tracking'])->name('tracking.collect');
    Route::get('sites/{publicId}/config', SiteConfigController::class)
        ->middleware('throttle:tracking-config')->name('tracking.config');

    // Private: called by your servers with a secret key.
    Route::middleware('throttle:tracking-api')->group(function () {
        Route::post('events', [TrackEventController::class, 'store'])
            ->middleware(['payload.limit', 'tracking.auth:events:write'])->name('tracking.events.store');
        Route::get('events/{eventId}', [TrackEventController::class, 'show'])
            ->middleware('tracking.auth:events:read')->name('tracking.events.show');
        Route::get('stats', [TrackEventController::class, 'stats'])
            ->middleware('tracking.auth:stats:read')->name('tracking.stats');
        Route::post('track/{publicId}', [TrackEventController::class, 'legacy'])
            ->middleware(['payload.limit', 'tracking.auth:events:write'])->name('tracking.ingest');
    });
});

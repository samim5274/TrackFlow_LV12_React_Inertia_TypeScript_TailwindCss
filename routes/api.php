<?php

use App\Http\Controllers\Api\TrackEventController;
use Illuminate\Support\Facades\Route;

Route::post('/v1/track/{website:public_id}', TrackEventController::class)
    ->middleware(['throttle:tracking'])
    ->name('tracking.ingest');

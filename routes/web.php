<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\Dashboard\AccountController;
use App\Http\Controllers\Dashboard\AdSpendController;
use App\Http\Controllers\Dashboard\AnalyticsController;
use App\Http\Controllers\Dashboard\ApiKeyController;
use App\Http\Controllers\Dashboard\DocsController;
use App\Http\Controllers\Dashboard\DomainController;
use App\Http\Controllers\Dashboard\EventController;
use App\Http\Controllers\Dashboard\FailedEventController;
use App\Http\Controllers\Dashboard\IntegrationController;
use App\Http\Controllers\Dashboard\MappingController;
use App\Http\Controllers\Dashboard\PixelController;
use App\Http\Controllers\Dashboard\PrivacyController;
use App\Http\Controllers\Dashboard\QualityController;
use App\Http\Controllers\Dashboard\QueueController;
use App\Http\Controllers\Dashboard\RuleController;
use App\Http\Controllers\Dashboard\SettingsController;
use App\Http\Controllers\Dashboard\TestEventController;
use App\Http\Controllers\Dashboard\UserController;
use App\Http\Controllers\Dashboard\WebsiteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\LoginController;
use Illuminate\Support\Facades\Route;

Route::get('access', [AccessController::class, 'show'])->name('access.show');
Route::post('language', LanguageController::class)->middleware('throttle:60,1,locale')->name('locale');
Route::post('access', [AccessController::class, 'store'])->middleware('throttle:access-key')->name('access.store');

// The network and access key are checked first, then the login once an account exists.
Route::middleware('dashboard:network')->controller(LoginController::class)->group(function () {
    Route::get('login', 'show')->name('login');
    Route::post('login', 'store')->middleware('throttle:login')->name('login.store');
    Route::get('login/code', 'code')->name('login.code');
    Route::post('login/code', 'verify')->middleware('throttle:login')->name('login.verify');
    Route::post('logout', 'destroy')->name('logout');
});

// Viewers may only read; EnsureDashboardAccess refuses every other method for them.
Route::middleware('dashboard')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::post('access/leave', [AccessController::class, 'destroy'])->name('access.destroy');

    Route::resource('websites', WebsiteController::class)->except(['create', 'edit']);
    Route::controller(WebsiteController::class)->prefix('websites/{website}')->name('websites.')->group(function () {
        Route::post('toggle', 'toggle')->name('toggle');
        Route::post('public-id', 'regeneratePublicId')->name('public-id');
        Route::post('secret', 'regenerateSecret')->name('secret');
        Route::post('events/toggle', 'toggleEvent')->name('events.toggle');
    });
    Route::scopeBindings()->prefix('websites/{website}')->name('websites.')->group(function () {
        Route::post('domains', [DomainController::class, 'store'])->name('domains.store');
        Route::post('domains/{domain}/verify', [DomainController::class, 'verify'])->name('domains.verify');
        Route::delete('domains/{domain}', [DomainController::class, 'destroy'])->name('domains.destroy');
        Route::post('api-keys', [ApiKeyController::class, 'store'])->name('api-keys.store');
        Route::delete('api-keys/{apiKey}', [ApiKeyController::class, 'destroy'])->name('api-keys.destroy');
    });

    Route::resource('integrations', IntegrationController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::post('integrations/{integration}/toggle', [IntegrationController::class, 'toggle'])->name('integrations.toggle');
    Route::post('integrations/{integration}/test', [IntegrationController::class, 'test'])->middleware('throttle:20,1,integrations.test')->name('integrations.test');

    Route::resource('pixels', PixelController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::post('pixels/{pixel}/toggle', [PixelController::class, 'toggle'])->name('pixels.toggle');
    Route::post('pixels/{pixel}/test', [PixelController::class, 'test'])->middleware('throttle:20,1,pixels.test')->name('pixels.test');

    Route::controller(EventController::class)->group(function () {
        Route::get('events', 'manager')->name('events.manager');
        Route::get('logs', 'index')->name('events.index');
        Route::get('logs/export', 'export')->name('events.export');
        Route::post('logs/prune', 'prune')->name('events.prune');
        Route::get('logs/{event}', 'show')->name('events.show');
        Route::post('logs/{event}/retry', 'retry')->name('events.retry');
        Route::post('logs/{event}/replay', 'replay')->name('events.replay');
        Route::delete('logs/{event}', 'destroy')->name('events.destroy');
    });

    Route::get('test-events', [TestEventController::class, 'index'])->name('test-events.index');
    Route::post('test-events/preview', [TestEventController::class, 'preview'])->name('test-events.preview');
    Route::post('test-events', [TestEventController::class, 'store'])->middleware('throttle:20,1,test-events.store')->name('test-events.store');

    Route::post('mappings/preview', [MappingController::class, 'preview'])->name('mappings.preview');
    Route::resource('mappings', MappingController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::get('rules/{rule}/preview', [RuleController::class, 'preview'])->name('rules.preview');
    Route::resource('rules', RuleController::class)->only(['index', 'store', 'update', 'destroy']);

    Route::get('analytics', AnalyticsController::class)->name('analytics');

    Route::controller(AdSpendController::class)->prefix('ad-spend')->name('ad-spend.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('import', 'import')->middleware('throttle:30,1,import')->name('import');
        Route::delete('{spend}', 'destroy')->whereNumber('spend')->name('destroy');
        Route::post('rates', 'storeRate')->name('rates.store');
        Route::delete('rates/{rate}', 'destroyRate')->name('rates.destroy');
    });
    Route::get('quality', QualityController::class)->name('quality');

    Route::middleware('can:manage')->controller(PrivacyController::class)->prefix('privacy')->name('privacy.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('search', 'search')->middleware('throttle:30,1,search')->name('search');
        Route::delete('/', 'destroy')->name('destroy');
    });

    Route::get('failed', [FailedEventController::class, 'index'])->name('failed.index');
    Route::post('failed/retry', [FailedEventController::class, 'retry'])->name('failed.retry');
    Route::post('failed/dismiss', [FailedEventController::class, 'dismiss'])->name('failed.dismiss');

    Route::get('queue', [QueueController::class, 'index'])->name('queue.index');
    Route::post('queue/failed/{uuid}/retry', [QueueController::class, 'retry'])->whereUuid('uuid')->name('queue.retry');
    Route::delete('queue/failed/{uuid}', [QueueController::class, 'forget'])->whereUuid('uuid')->name('queue.forget');

    Route::get('docs', DocsController::class)->name('docs');

    Route::get('settings', [SettingsController::class, 'index'])->middleware('can:manage')->name('settings.index');

    Route::controller(AccountController::class)->prefix('account')->name('account.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::middleware('throttle:account')->group(function () {
            Route::put('password', 'password')->name('password');
            Route::post('two-factor', 'startTwoFactor')->name('two-factor.start');
            Route::put('two-factor', 'confirmTwoFactor')->name('two-factor.confirm');
            Route::post('two-factor/recovery-codes', 'recoveryCodes')->name('two-factor.codes');
            Route::delete('two-factor', 'stopTwoFactor')->name('two-factor.stop');
        });
    });

    Route::middleware('can:own')->group(function () {
        Route::put('settings/access', [SettingsController::class, 'updateAccess'])->name('settings.access');
        Route::post('settings/access-key', [SettingsController::class, 'regenerateKey'])->name('settings.access-key');
        Route::put('settings/alerts', [SettingsController::class, 'updateAlerts'])->name('settings.alerts');
        Route::post('settings/alerts/test', [SettingsController::class, 'testAlerts'])->middleware('throttle:5,1,settings.alerts.test')->name('settings.alerts.test');
        Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('users/{user}/reset', [UserController::class, 'reset'])->name('users.reset');
    });
});

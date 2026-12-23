<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Operations\Alerts;
use App\Services\Operations\HealthChecks;
use App\Services\QueueMonitor;
use App\Services\Security\WebhookUrlGuard;
use App\Services\Websites\DomainVerifier;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(WebhookUrlGuard::class, fn () => new WebhookUrlGuard);
        $this->app->bind(DomainVerifier::class, fn ($app) => new DomainVerifier($app->make(WebhookUrlGuard::class)));
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        if ($proxies = config('tracking.dashboard.trusted_proxies')) {
            TrustProxies::at(array_map(trim(...), explode(',', $proxies)));
        }

        RateLimiter::for('tracking', fn (Request $request) => [
            Limit::perMinute(config('tracking.rate_limits.browser_per_ip'))->by('ip:'.$request->ip()),
            Limit::perMinute(config('tracking.rate_limits.browser_per_site'))->by('site:'.mb_substr((string) $this->siteId($request), 0, 64)),
        ]);
        RateLimiter::for('tracking-config', fn (Request $request) => Limit::perMinute(config('tracking.rate_limits.browser_per_ip'))->by('config:'.$request->ip()));
        RateLimiter::for('tracking-api', fn (Request $request) => Limit::perMinute(config('tracking.rate_limits.server_per_key'))
            ->by('key:'.hash('sha256', (string) ($request->bearerToken() ?: $request->header('X-Tracking-Key') ?: $request->ip()))));
        RateLimiter::for('access-key', fn (Request $request) => Limit::perMinute(5)->by('access:'.$request->ip()));

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('login:'.hash('sha256', mb_strtolower((string) $request->input('email', $request->session()->get('login.id', ''))).'|'.$request->ip())),
            Limit::perMinute(20)->by('login-ip:'.$request->ip()),
            // Slows a guess spread over many addresses without letting a stranger lock the account for long.
            Limit::perMinute(30)->by('login-account:'.hash('sha256', mb_strtolower((string) $request->input('email', $request->session()->get('login.id', ''))))),
        ]);
        RateLimiter::for('account', fn (Request $request) => Limit::perMinute(10)->by('account:'.($request->user()?->id ?? $request->ip())));

        // Before the first account exists, the network and access key are the only gate.
        Gate::define('manage', fn (?User $user) => $user?->role ? $user->canManage() : ! User::loginRequired());
        Gate::define('own', fn (?User $user) => $user?->role ? $user->isOwner() : ! User::loginRequired());

        // Lets the queue page show whether a worker is running.
        Queue::looping(function () {
            static $last = 0;
            if (time() - $last >= 15) {
                $last = time();
                Cache::put(QueueMonitor::WORKER_KEY, $last, 86400);
                // The scheduler sends alerts, so the worker watches the scheduler.
                if (! app(HealthChecks::class)->schedulerRunning() && Cache::add('trackflow:worker-alerts', 1, 300)) {
                    rescue(fn () => app(Alerts::class)->run());
                }
            }
        });
    }

    private function siteId(Request $request): ?string
    {
        // The SDK posts text/plain to avoid a CORS preflight.
        $body = json_decode($request->getContent(), true);

        return is_array($body) && is_string($body['site_id'] ?? null) ? $body['site_id'] : null;
    }
}

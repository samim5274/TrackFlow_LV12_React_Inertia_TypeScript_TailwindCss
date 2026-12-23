<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Models\DashboardAccessSetting;
use App\Models\Website;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/** Resolves the website from a private key. The key alone decides the website. */
class AuthenticateTrackingApi
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $token = (string) ($request->bearerToken() ?: $request->header('X-Tracking-Key'));
        if ($token === '') {
            return $this->deny('Provide a key in the Authorization header.');
        }

        $settings = DashboardAccessSetting::current();
        $hash = hash('sha256', $token);

        if (str_starts_with($token, 'tfak_')) {
            $key = $settings->accept_api_keys ? ApiKey::with('website')->where('key_hash', $hash)->first() : null;
            if (! $key?->isUsable()) {
                return $this->deny('Invalid key.');
            }
            if (! in_array($ability, $key->abilities, true)) {
                return response()->json(['message' => "This key does not have the {$ability} permission."], 403);
            }
            if (Cache::add("api-key-used:{$key->id}", 1, 60)) {
                $key->newQuery()->whereKey($key->id)->update(['last_used_at' => now()]);
            }
            $website = $key->website;
        } else {
            $website = $settings->accept_website_secret ? Website::query()->where('ingest_key_hash', $hash)->first() : null;
        }

        if (! $website) {
            return $this->deny('Invalid key.');
        }
        if (! $website->is_active) {
            return response()->json(['message' => 'This website is inactive.'], 403);
        }

        $request->attributes->set('website', $website);

        return $next($request);
    }

    private function deny(string $message): Response
    {
        return response()->json(['message' => $message], 401);
    }
}

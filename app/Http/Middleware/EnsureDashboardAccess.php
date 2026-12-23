<?php

namespace App\Http\Middleware;

use App\Models\DashboardAccessSetting;
use App\Services\Security\DashboardAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDashboardAccess
{
    public function __construct(private readonly DashboardAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $settings = DashboardAccessSetting::current();

        if (! $this->access->networkAllows($request, $settings)) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Access from this network is not allowed.'], 403)
                : response()->view('access-denied', status: 403);
        }
        if (! $this->access->keySatisfied($request, $settings)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'The dashboard access key is required.'], 401);
            }
            if ($request->header('X-Inertia')) {
                return response('', 409, ['X-Inertia-Location' => route('access.show')]);
            }

            return redirect()->guest(route('access.show'));
        }

        return $next($request);
    }
}

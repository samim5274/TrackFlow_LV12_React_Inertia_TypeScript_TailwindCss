<?php

namespace App\Http\Middleware;

use App\Models\DashboardAccessSetting;
use App\Models\User;
use App\Services\Security\DashboardAccess;
use App\Services\Security\Login;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDashboardAccess
{
    public function __construct(private readonly DashboardAccess $access, private readonly Login $login) {}

    /** @param string $layer "network" checks only the network and access key, for the login pages. */
    public function handle(Request $request, Closure $next, string $layer = 'account'): Response
    {
        $settings = DashboardAccessSetting::current();

        if (! $this->access->networkAllows($request, $settings)) {
            return $request->expectsJson()
                ? response()->json(['message' => __('Access from this network is not allowed.')], 403)
                : response()->view('access-denied', status: 403);
        }
        if (! $this->access->keySatisfied($request, $settings)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => __('The dashboard access key is required.')], 401);
            }
            if ($request->header('X-Inertia')) {
                return response('', 409, ['X-Inertia-Location' => route('access.show')]);
            }

            return redirect()->guest(route('access.show'));
        }

        return $layer === 'account' && User::loginRequired() ? $this->account($request, $next) : $next($request);
    }

    private function account(Request $request, Closure $next): Response
    {
        $user = $this->login->user($request);
        if (! $user) {
            if ($request->user()) {
                $this->login->end($request);
            }
            if ($request->expectsJson()) {
                return response()->json(['message' => __('Sign in to continue.')], 401);
            }
            if ($request->header('X-Inertia')) {
                return response('', 409, ['X-Inertia-Location' => route('login')]);
            }

            return redirect()->guest(route('login'));
        }

        $own = $request->routeIs('account.*', 'logout', 'locale', 'access.destroy');
        if ($user->must_change_password && ! $own) {
            return $request->expectsJson()
                ? response()->json(['message' => __('Choose a new password first.')], 403)
                : redirect()->route('account.show');
        }

        // Refused by default, so a new route is never open to viewers by accident.
        $reads = $request->isMethodSafe() || $request->routeIs('mappings.preview', 'test-events.preview');
        if (! $user->canManage() && ! $reads && ! $own) {
            abort(403, __('Your role can look but not change anything.'));
        }

        return $next($request);
    }
}

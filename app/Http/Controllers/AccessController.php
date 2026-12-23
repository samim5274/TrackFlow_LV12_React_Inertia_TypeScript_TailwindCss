<?php

namespace App\Http\Controllers;

use App\Models\DashboardAccessSetting;
use App\Services\AuditLogger;
use App\Services\Security\DashboardAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AccessController extends Controller
{
    public function __construct(private readonly DashboardAccess $access) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $settings = DashboardAccessSetting::current();
        if (! $this->access->networkAllows($request, $settings)) {
            return response()->view('access-denied', status: 403);
        }

        return $this->access->keySatisfied($request, $settings) ? redirect()->route('dashboard') : response()->view('access');
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $settings = DashboardAccessSetting::current();
        abort_unless($this->access->networkAllows($request, $settings), 403);
        $data = $request->validate(['access_key' => ['required', 'string', 'max:200']]);

        if (! $settings->access_key_hash || ! Hash::check($data['access_key'], $settings->access_key_hash)) {
            $audit->log('access.key_rejected');
            throw ValidationException::withMessages(['access_key' => __('That key is not correct.')]);
        }

        $request->session()->regenerate();
        $request->session()->put(DashboardAccess::SESSION_KEY, $this->access->fingerprint($settings));

        // Only ever returns to a path on this site.
        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('access.show');
    }
}

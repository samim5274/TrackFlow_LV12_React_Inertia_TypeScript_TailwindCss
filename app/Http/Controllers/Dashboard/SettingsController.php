<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DashboardAccessSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Security\DashboardAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function __construct(private readonly DashboardAccess $access, private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $settings = DashboardAccessSetting::current();

        return Inertia::render('Settings', [
            'access' => [
                'mode' => $settings->mode,
                'forced_mode' => $settings->effectiveMode() !== $settings->mode ? $settings->effectiveMode() : null,
                'ip_allowlist' => $settings->ip_allowlist ?? [],
                'access_key_enabled' => $settings->access_key_enabled,
                'access_key_last_four' => $settings->access_key_last_four,
                'accept_website_secret' => $settings->accept_website_secret,
                'accept_api_keys' => $settings->accept_api_keys,
                'your_ip' => $request->ip(),
            ],
            'loginRequired' => User::loginRequired(),
            'system' => [
                'Environment' => app()->environment().(config('app.debug') ? ' (debug on)' : ''),
                'PHP' => PHP_VERSION,
                'Laravel' => app()->version(),
                'Database' => config('database.default'),
                'Queue' => config('queue.default'),
                'Cache' => config('cache.default'),
                'Reporting timezone' => config('tracking.reporting_timezone'),
                'Delivery attempts' => (string) config('tracking.delivery.max_attempts'),
                'Default retention' => config('tracking.retention_days').' days events, '.config('tracking.pii_retention_days').' days identities, '.config('tracking.log_retention_days').' days logs',
            ],
            'debugWarning' => config('app.debug') && app()->isProduction(),
            'audit' => AuditLog::with('website:id,name')->latest('id')->paginate(20, pageName: 'audit_page')->withQueryString()->through(fn (AuditLog $a) => [
                'id' => $a->id, 'action' => $a->action, 'subject' => trim("{$a->subject_type} {$a->subject_label}"), 'website' => $a->website?->name,
                'ip' => $a->ip_address, 'user' => $a->user_name, 'changes' => $a->changes, 'at' => $a->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function updateAccess(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(DashboardAccessSetting::MODES)],
            'ip_allowlist' => ['array', 'max:200', 'required_if:mode,allowlist'],
            'ip_allowlist.*' => ['string', function ($attribute, $value, $fail) {
                [$ip, $bits] = array_pad(explode('/', $value, 2), 2, null);
                $max = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? 128 : 32;
                if (! filter_var($ip, FILTER_VALIDATE_IP) || ($bits !== null && (! ctype_digit($bits) || (int) $bits > $max))) {
                    $fail("{$value} is not a valid IP address or CIDR range.");
                }
            }],
            'access_key_enabled' => ['required', 'boolean'],
            'accept_website_secret' => ['required', 'boolean'],
            'accept_api_keys' => ['required', 'boolean'],
        ]);

        $settings = DashboardAccessSetting::current()->fill($data);
        if ($settings->access_key_enabled && ! $settings->access_key_hash) {
            throw ValidationException::withMessages(['access_key_enabled' => 'Create an access key first.']);
        }
        if (! $this->access->networkAllows($request, $settings)) {
            throw ValidationException::withMessages(['mode' => "This would lock you out: your address {$request->ip()} would not be allowed."]);
        }

        $changed = array_keys($settings->getDirty());
        $settings->save();
        if ($settings->access_key_enabled) {
            $request->session()->put(DashboardAccess::SESSION_KEY, $this->access->fingerprint($settings));
        }
        $this->audit->log('access.updated', $settings, ['fields' => $changed, 'mode' => $settings->mode]);
        $this->toast('Access settings saved.');

        return back();
    }

    public function regenerateKey(Request $request): RedirectResponse
    {
        $key = 'tfdk_'.Str::random(40);
        $settings = DashboardAccessSetting::current();
        $settings->fill(['access_key_hash' => Hash::make($key), 'access_key_last_four' => substr($key, -4)])->save();
        // Keep the person who created it signed in.
        $request->session()->put(DashboardAccess::SESSION_KEY, $this->access->fingerprint($settings));
        $this->audit->log('access.key_regenerated', $settings);
        $this->reveal('Dashboard access key', $key);
        $this->toast('Access key created. Everyone else is signed out.');

        return back();
    }
}

<?php

namespace App\Services\Security;

use App\Models\DashboardAccessSetting;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

class DashboardAccess
{
    public const SESSION_KEY = 'trackflow.access_key';

    private const LAN = [
        '127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '169.254.0.0/16', '::1/128', 'fc00::/7', 'fe80::/10',
    ];

    private const PROXY_HEADERS = ['X-Forwarded-For', 'Forwarded', 'X-Forwarded-Host', 'X-Forwarded-Proto', 'X-Real-IP', 'CF-Connecting-IP', 'True-Client-IP', 'Via'];

    public function networkAllows(Request $request, DashboardAccessSetting $settings): bool
    {
        $mode = $settings->effectiveMode();
        if ($mode === 'public') {
            return true;
        }

        // Behind a proxy we were not told to trust, the peer address is the proxy's, so
        // every visitor would look local. Refuse instead of guessing.
        $forwarded = collect(self::PROXY_HEADERS)->contains(fn (string $h) => filled($request->headers->get($h)));
        if ($forwarded && ! $request->isFromTrustedProxy()) {
            return false;
        }

        $ip = (string) $request->ip();

        return $mode === 'lan'
            ? IpUtils::checkIp($ip, self::LAN)
            : IpUtils::checkIp($ip, $settings->ip_allowlist ?? []);
    }

    public function keySatisfied(Request $request, DashboardAccessSetting $settings): bool
    {
        if (! $settings->access_key_enabled || ! $settings->access_key_hash) {
            return true;
        }

        // Bound to the current hash, so rotating the key signs every session out.
        return hash_equals($this->fingerprint($settings), (string) $request->session()->get(self::SESSION_KEY));
    }

    public function fingerprint(DashboardAccessSetting $settings): string
    {
        return hash_hmac('sha256', (string) $settings->access_key_hash, (string) config('app.key'));
    }
}

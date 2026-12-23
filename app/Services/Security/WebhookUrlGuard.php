<?php

namespace App\Services\Security;

use Closure;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * SSRF protection for user-supplied URLs. Resolves the host once, rejects any
 * non-public address, and returns curl options that pin the connection to the
 * checked address so a second DNS answer cannot redirect it.
 */
class WebhookUrlGuard
{
    private const BLOCKED = [
        '0.0.0.0/8', '100.64.0.0/10', '192.0.0.0/24', '192.88.99.0/24', '198.18.0.0/15', '224.0.0.0/4', '240.0.0.0/4',
        '::/127', '::ffff:0:0/96', '64:ff9b::/96', '64:ff9b:1::/48', '100::/64', '2001::/23', '2002::/16', 'fc00::/7', 'fe80::/10', 'ff00::/8',
    ];

    /** @param (Closure(string): list<string>)|null $resolver */
    public function __construct(private readonly ?Closure $resolver = null) {}

    /** @return array{url:string, options:array<string, mixed>} */
    public function inspect(string $url): array
    {
        $parts = parse_url(trim($url));
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower(trim($parts['host'] ?? '', '[]'));

        if (! $parts || $host === '' || ! in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('The endpoint must be a valid http(s) URL.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('The endpoint must not contain a username or password.');
        }

        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        $trusted = in_array($host, config('tracking.webhook.unsafe_allowed_hosts'), true);

        if (! $trusted) {
            if ($scheme !== 'https' && ! config('tracking.webhook.allow_http')) {
                throw new InvalidArgumentException('The endpoint must use https.');
            }
            if (! in_array($port, config('tracking.webhook.allowed_ports'), true)) {
                throw new InvalidArgumentException("Port {$port} is not allowed.");
            }
        }

        $ips = $this->resolve($host);
        if ($ips === []) {
            throw new InvalidArgumentException("The host {$host} could not be resolved.");
        }
        foreach ($ips as $ip) {
            if (! $trusted && ! self::isPublic($ip)) {
                throw new InvalidArgumentException('The endpoint resolves to a private or reserved address.');
            }
        }

        $pin = str_contains($ips[0], ':') ? "[{$ips[0]}]" : $ips[0];

        return ['url' => trim($url), 'options' => [
            'allow_redirects' => false,
            'curl' => [
                CURLOPT_RESOLVE => ["{$host}:{$port}:{$pin}"],
                CURLOPT_PROXY => '',
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            ],
        ]];
    }

    public static function isPublic(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && ! IpUtils::checkIp($ip, self::BLOCKED);
    }

    /** @return list<string> */
    private function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }
        if (! preg_match('/^(?=.{1,253}$)([a-z0-9_]([a-z0-9\-_]{0,61}[a-z0-9])?\.)*[a-z]([a-z0-9\-]{0,61}[a-z0-9])?$/', $host)) {
            throw new InvalidArgumentException('The endpoint host name is not valid.');
        }
        if ($this->resolver) {
            return ($this->resolver)($host);
        }
        if ($host === 'localhost') {
            return ['127.0.0.1'];
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $v4 = array_column($records, 'ip');

        return array_values([...$v4, ...array_column($records, 'ipv6')]);
    }
}

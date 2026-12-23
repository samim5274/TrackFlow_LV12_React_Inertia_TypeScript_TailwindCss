<?php

namespace App\Services\Websites;

use App\Models\WebsiteDomain;
use App\Services\Security\WebhookUrlGuard;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/** Proves control of a domain through DNS, a file, or a meta tag. */
class DomainVerifier
{
    public const FILE = '/.well-known/trackflow-verification.txt';

    /** @param (Closure(string): list<string>)|null $txtLookup */
    public function __construct(private readonly WebhookUrlGuard $guard, private readonly ?Closure $txtLookup = null) {}

    public function verify(WebsiteDomain $domain): bool
    {
        $token = $domain->verification_token;
        $method = null;
        $error = null;

        if (in_array("trackflow-verification={$token}", $this->txt($domain->host), true)) {
            $method = 'dns';
        } else {
            try {
                if (trim((string) $this->fetch("https://{$domain->host}".self::FILE)) === $token) {
                    $method = 'file';
                } elseif ($this->hasMeta((string) $this->fetch("https://{$domain->host}/"), $token)) {
                    $method = 'meta';
                }
            } catch (InvalidArgumentException|ConnectionException $e) {
                $error = $e instanceof ConnectionException ? 'The website could not be reached over https.' : $e->getMessage();
            }
        }

        $domain->update([
            'last_checked_at' => now(),
            'verified_at' => $method ? ($domain->verified_at ?? now()) : null,
            'verification_method' => $method,
            'last_error' => $method ? null : ($error ?? 'The verification token was not found in DNS, the file, or the home page.'),
        ]);

        return $method !== null;
    }

    private function fetch(string $url): ?string
    {
        $target = $this->guard->inspect($url);
        $response = Http::connectTimeout(5)->timeout(10)->withOptions([...$target['options'], 'stream' => false])
            ->withHeaders(['Range' => 'bytes=0-262143'])->get($target['url']);

        return $response->successful() ? substr($response->body(), 0, 262144) : null;
    }

    private function hasMeta(string $html, string $token): bool
    {
        preg_match_all('/<meta\s[^>]*>/i', $html, $tags);
        foreach ($tags[0] as $tag) {
            if (stripos($tag, 'trackflow-verification') !== false && str_contains($tag, $token)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function txt(string $host): array
    {
        if ($this->txtLookup) {
            return ($this->txtLookup)($host);
        }
        $bare = preg_replace('/^www\./', '', $host);
        $records = [];
        foreach (array_unique([$host, $bare]) as $name) {
            $records = [...$records, ...array_column(@dns_get_record($name, DNS_TXT) ?: [], 'txt')];
        }

        return $records;
    }
}

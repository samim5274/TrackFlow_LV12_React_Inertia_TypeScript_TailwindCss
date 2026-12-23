<?php

namespace App\Services\Websites;

use App\Models\Website;

/** Signed, one-hour access to a website's rules, including those still switched off. */
class RulePreview
{
    private const MINUTES = 60;

    public function url(Website $website): string
    {
        $expires = now()->addMinutes(self::MINUTES)->getTimestamp();

        // In the fragment, so the token is not sent to the website or its logs.
        return rtrim($website->url, '/').'/#tf-preview='.$expires.'.'.$this->sign($website, $expires);
    }

    public function accepts(Website $website, string $token): bool
    {
        [$expires, $signature] = array_pad(explode('.', $token, 2), 2, '');

        return ctype_digit($expires) && (int) $expires >= now()->getTimestamp()
            && hash_equals($this->sign($website, (int) $expires), $signature);
    }

    private function sign(Website $website, int $expires): string
    {
        return hash_hmac('sha256', "rule-preview|{$website->public_id}|{$expires}", (string) config('app.key'));
    }
}

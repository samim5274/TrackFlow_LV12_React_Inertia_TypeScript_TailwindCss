<?php

namespace App\Services\Tracking;

use App\Models\TrackingEvent;
use App\Models\Website;
use App\Support\SensitiveData;

/**
 * What one website may collect and send. The same rules run when an event arrives, when
 * it is delivered, retried or replayed, and (as far as it needs them) in tracker.js.
 */
final class PrivacyPolicy
{
    public const URL_TYPES = ['exact', 'prefix', 'contains', 'wildcard'];

    private const HEALTHCARE_OVERRIDES = [
        'consent_mode' => 'opt_in', 'auto_forms' => false, 'auto_clicks' => false, 'auto_product_view' => false,
        'meta_pixel_bridge' => false, 'cookies' => false,
    ];

    private const CLICK_IDS = ['fbp', 'fbc', 'ttclid', 'ttp', 'gclid', 'gbraid', 'wbraid', 'sc_click_id', 'sc_cookie1'];

    /** @var array<string, mixed> Tracking settings after the healthcare overrides. */
    public readonly array $config;

    public readonly bool $healthcare;

    public function __construct(private readonly Website $website)
    {
        $config = $website->trackingConfig();
        $this->healthcare = (bool) $config['healthcare_mode'];
        $this->config = $this->healthcare ? array_replace($config, self::HEALTHCARE_OVERRIDES) : $config;
    }

    /** A reason code when the event must not be collected or sent. @param array<string, mixed>|null $consent */
    public function blocks(string $name, ?string $url, ?array $consent): ?string
    {
        $marketing = $consent['marketing'] ?? null;

        return match (true) {
            $marketing === false => 'marketing_consent_denied',
            $this->config['consent_mode'] === 'opt_in' && $marketing !== true => 'consent_required',
            in_array($name, $this->config['disabled_events'], true) => 'event_disabled',
            $this->healthcare && ! in_array($name, $this->config['allowed_events'], true) => 'event_not_allowed',
            $this->excluded($url) => 'url_excluded',
            default => null,
        };
    }

    public static function explain(string $reason): string
    {
        return match ($reason) {
            'marketing_consent_denied' => 'The visitor declined marketing.',
            'consent_required' => 'The website requires consent, and this event has none.',
            'event_disabled' => 'Collection of this event is turned off.',
            'event_not_allowed' => 'Healthcare privacy mode does not allow this event.',
            'url_excluded' => 'The page is on the website\'s exclusion list.',
            default => $reason,
        };
    }

    public function excluded(?string $url): bool
    {
        if (! $url) {
            return false;
        }
        foreach ($this->config['excluded_urls'] as $rule) {
            if (self::urlMatches($url, $rule['type'], $rule['value'])) {
                return true;
            }
        }

        return false;
    }

    /** Kept identical to excluded() in tracker.js. */
    public static function urlMatches(string $url, string $type, string $pattern): bool
    {
        $url = mb_strtolower(rawurldecode(explode('#', $url)[0]));
        $pattern = mb_strtolower(rawurldecode(trim($pattern)));
        if ($pattern === '') {
            return false;
        }
        $full = (string) preg_replace('#^(https?://[^/?]+)(?=\?|$)#', '$1/', $url);
        $withQuery = (string) preg_replace('#^https?://[^/]+#', '', $full);
        $path = explode('?', $withQuery)[0];
        $slash = fn (string $v) => strlen($v) > 1 ? rtrim($v, '/') : $v;

        return match ($type) {
            'exact' => in_array($slash($pattern), array_map($slash, [$full, $withQuery, $path]), true),
            'prefix' => str_starts_with($withQuery, $pattern) || str_starts_with($full, $pattern),
            'contains' => str_contains($full, $pattern),
            'wildcard' => (bool) array_filter([$full, $withQuery, $path], fn ($v) => preg_match('#^'.str_replace('\*', '.*', preg_quote($pattern, '#')).'$#us', $v)),
            default => false,
        };
    }

    public function url(?string $url): ?string
    {
        $clean = SensitiveData::cleanUrl($url, $this->config['blocked_keys']);
        if (! $clean || ! $this->healthcare) {
            return $clean;
        }

        preg_match('#^(https?://[^/?]+)([^?]*)#', $clean, $m);
        $path = $m[2] ?: '/';
        foreach ($this->config['allowed_paths'] as $allowed) {
            if (self::urlMatches($clean, str_contains($allowed, '*') ? 'wildcard' : 'exact', $allowed)) {
                return $m[1].$path;
            }
        }

        return $m[1].'/';
    }

    /** @param array<string, string> $user @return array<string, string> */
    public function user(array $user): array
    {
        if (! $this->healthcare) {
            return $user;
        }
        $allowed = ['client_ip_address', 'client_user_agent', ...($this->config['healthcare_click_ids'] ? self::CLICK_IDS : [])];

        return array_intersect_key($user, array_flip($allowed));
    }

    /** @param array<string, mixed> $custom @return array<string, mixed> */
    public function custom(array $custom): array
    {
        $custom = SensitiveData::sanitize($custom, $this->config['blocked_keys']);

        return $this->healthcare ? array_intersect_key($custom, array_flip($this->config['allowed_custom_keys'])) : $custom;
    }

    /** @param array<string, mixed> $context @return array<string, mixed> */
    public function context(array $context): array
    {
        $allowed = $this->healthcare
            ? ['rule_id', 'sdk_version', 'test_pixel_id']
            : ['utm', 'referrer', 'title', 'language', 'screen', 'client_id', 'session_id', 'rule_id', 'attribution', 'sdk_version', 'test_pixel_id'];
        $clean = SensitiveData::sanitize(array_intersect_key($context, array_flip($allowed)), $this->config['blocked_keys']);
        if (isset($clean['referrer'])) {
            $referrer = is_string($clean['referrer']) ? $clean['referrer'] : null;
            $clean['referrer'] = $this->excluded($referrer) ? null : $this->url($referrer);
        }

        return array_filter($clean, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /** An ID that is itself an email address or phone number is replaced by a stable code. */
    public function eventId(string $id): string
    {
        return $this->healthcare && SensitiveData::looksPersonal($id)
            ? 'h-'.substr(hash_hmac('sha256', $id, 'event-id|'.config('app.key')), 0, 40)
            : $id;
    }

    /** Applies today's rules to an event that was stored under earlier ones. Nothing is saved. */
    public function restrict(TrackingEvent $event): TrackingEvent
    {
        if (! $this->healthcare) {
            return $event;
        }
        $copy = clone $event;
        $copy->user_data = $this->user($event->user_data ?? []);
        $copy->custom_data = $this->custom($event->custom_data ?? []);
        $copy->context = $this->context($event->context ?? []);
        $copy->event_source_url = $this->url($event->event_source_url);
        $copy->event_id = $this->eventId($event->event_id);

        return $copy;
    }

    /** Public. Only what tracker.js needs to avoid sending; never why a page is excluded. @return array<string, mixed>|null */
    public function forSdk(): ?array
    {
        $rules = array_map(fn ($r) => [$r['type'], $r['value']], $this->config['excluded_urls']);
        if (! $rules && ! $this->healthcare) {
            return null;
        }

        return array_filter([
            'exclude' => $rules,
            'strict' => $this->healthcare ? [
                'events' => $this->config['allowed_events'],
                'paths' => $this->config['allowed_paths'],
                'keys' => $this->config['allowed_custom_keys'],
                'click_ids' => (bool) $this->config['healthcare_click_ids'],
            ] : null,
        ]);
    }
}

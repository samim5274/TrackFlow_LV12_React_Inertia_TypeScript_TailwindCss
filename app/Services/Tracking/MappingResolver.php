<?php

namespace App\Services\Tracking;

use App\DTO\MappedEvent;
use App\Models\EventMapping;
use App\Models\TrackingEvent;
use App\Models\TrackingPixel;
use App\Models\Website;
use Illuminate\Support\Collection;

/** Decides what, if anything, a pixel receives for an event. */
class MappingResolver
{
    public const OPERATORS = ['equals', 'not_equals', 'contains', 'not_contains', 'starts_with', 'greater_than', 'less_than', 'exists'];

    /** Roots a condition or parameter may read. User data is deliberately excluded. */
    public const FIELD_PATTERN = '/^(custom_data\.[A-Za-z0-9_.\-]+|context\.[A-Za-z0-9_.\-]+|event_source_url|event_name|event_id|source|action_source)$/';

    public function __construct(private readonly ProviderRegistry $registry) {}

    /** Returns the mapped event, or a sentence explaining why the pixel does not receive it. */
    public function resolve(TrackingEvent $event, TrackingPixel $pixel, Website $website): MappedEvent|string
    {
        // Checked on every delivery, retry and replay, because the rules may have changed since the event arrived.
        $policy = $website->privacy();
        if ($reason = $policy->blocks($event->event_name, $event->event_source_url, $event->consent)) {
            return PrivacyPolicy::explain($reason);
        }
        $event = $policy->restrict($event);
        $adapter = $this->registry->for($pixel->integration->platform);
        $mappings = $this->mappingsFor($website, $pixel, $event->event_name);
        $view = $this->view($event);

        if ($mappings->isNotEmpty()) {
            $mapping = $mappings->first(fn (EventMapping $m) => $this->matches($m->conditions ?? [], $view));
            if (! $mapping) {
                return 'Mapping conditions were not met.';
            }
            if (! $mapping->is_enabled) {
                return "{$event->event_name} is disabled for this platform.";
            }

            return $this->build($event, $website, $pixel, $mapping->target_event, $this->parameters($mapping, $view));
        }

        $target = $adapter->defaultEventName($event->event_name);

        return $target === null
            ? "No mapping for {$event->event_name} on {$adapter->label()}."
            : $this->build($event, $website, $pixel, $target, []);
    }

    /**
     * @param  list<array{field:string, operator:string, value?:mixed}>  $conditions
     * @param  array<string, mixed>  $view
     */
    public function matches(array $conditions, array $view): bool
    {
        foreach ($conditions as $condition) {
            $actual = data_get($view, $condition['field']);
            $expected = (string) ($condition['value'] ?? '');
            $text = is_scalar($actual) ? (string) $actual : (string) json_encode($actual);

            $ok = match ($condition['operator']) {
                'equals' => $actual !== null && strcasecmp($text, $expected) === 0,
                'not_equals' => $actual === null || strcasecmp($text, $expected) !== 0,
                'contains' => $actual !== null && $expected !== '' && mb_stripos($text, $expected) !== false,
                'not_contains' => $actual === null || $expected === '' || mb_stripos($text, $expected) === false,
                'starts_with' => $actual !== null && $expected !== '' && mb_stripos($text, $expected) === 0,
                'greater_than' => is_numeric($actual) && is_numeric($expected) && (float) $actual > (float) $expected,
                'less_than' => is_numeric($actual) && is_numeric($expected) && (float) $actual < (float) $expected,
                'exists' => $actual !== null && $actual !== '' && $actual !== [],
                default => false,
            };
            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, mixed> */
    public function view(TrackingEvent $event): array
    {
        return [
            'event_name' => $event->event_name,
            'event_id' => $event->event_id,
            'event_source_url' => $event->event_source_url,
            'source' => $event->source,
            'action_source' => $event->action_source,
            'custom_data' => $event->custom_data ?? [],
            'context' => $event->context ?? [],
        ];
    }

    /** Pixel-specific mappings replace platform-wide ones. @return Collection<int, EventMapping> */
    private function mappingsFor(Website $website, TrackingPixel $pixel, string $name): Collection
    {
        $all = $website->mappings
            ->where('platform', $pixel->integration->platform)
            ->where('source_event', $name)
            ->sortBy([['priority', 'asc'], ['id', 'asc']]);
        $specific = $all->where('tracking_pixel_id', $pixel->id);

        return ($specific->isNotEmpty() ? $specific : $all->whereNull('tracking_pixel_id'))->values();
    }

    /**
     * @param  array<string, mixed>  $view
     * @return array<string, mixed>
     */
    private function parameters(EventMapping $mapping, array $view): array
    {
        $out = [];
        foreach ($mapping->parameters as $parameter) {
            $value = $parameter->source_type === 'field' ? data_get($view, $parameter->source_value) : $parameter->source_value;
            if ($value !== null) {
                $out[$parameter->target_key] = $value;
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $parameters */
    private function build(TrackingEvent $event, Website $website, TrackingPixel $pixel, string $target, array $parameters): MappedEvent
    {
        $custom = array_replace($event->custom_data ?? [], $parameters);
        if (isset($custom['value']) && is_numeric($custom['value'])) {
            $custom['value'] = (float) $custom['value'];
            $custom['currency'] = strtoupper((string) ($custom['currency'] ?? $website->currency));
        }

        $user = $event->user_data ?? [];
        if (! $pixel->setting('send_ip', true)) {
            unset($user['client_ip_address']);
        }
        if (! $pixel->setting('send_user_agent', true)) {
            unset($user['client_user_agent']);
        }

        return new MappedEvent($event, $target, $user, $custom, $website->trackingConfig()['default_phone_country_code']);
    }
}

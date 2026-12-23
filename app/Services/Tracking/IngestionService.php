<?php

namespace App\Services\Tracking;

use App\DTO\IngestResult;
use App\Jobs\ProcessTrackingEvent;
use App\Models\TrackingEvent;
use App\Models\Website;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

/** Turns one raw payload into a stored, queued event. */
class IngestionService
{
    public const ACTION_SOURCES = [
        'website', 'app', 'phone_call', 'physical_store', 'email', 'chat', 'system_generated', 'business_messaging', 'other',
    ];

    public const NAME_PATTERN = '/^[\pL\pN][\pL\pN _.:\-]{0,49}$/u';

    public function __construct(
        private readonly UserDataNormalizer $normalizer,
        private readonly TrackingLogger $logger,
        private readonly IdentityIndex $identities,
    ) {}

    /**
     * @param  array<string, mixed>  $raw
     * @param  'browser'|'server'  $source
     */
    public function ingest(Website $website, array $raw, string $source, Request $request): IngestResult
    {
        $receivedAt = now();
        $policy = $website->privacy();
        $config = $policy->config;
        $eventId = is_scalar($raw['event_id'] ?? null) ? mb_substr((string) $raw['event_id'], 0, 128) : null;

        $validator = Validator::make($raw, $this->rules($source));
        if ($validator->fails()) {
            // Field names only: rejected values may be personal data.
            $this->logger->website($website->id, 'validation', 'Event rejected: invalid payload.', [
                'fields' => array_keys($validator->errors()->toArray()),
                'source' => $source,
            ]);

            return new IngestResult('invalid', $eventId, 'validation_failed', $validator->errors()->toArray());
        }

        if ($source === 'browser' && $config['bot_filter']
            && ($request->userAgent() === null || preg_match(config('tracking.bot_pattern'), $request->userAgent()))) {
            return new IngestResult('ignored', $eventId, 'bot_filtered');
        }

        $name = trim($raw['event_name']);
        if ($reason = $policy->blocks($name, $raw['event_source_url'] ?? null, $raw['consent'] ?? null)) {
            return new IngestResult('ignored', $eventId, $reason);
        }

        $eventTime = isset($raw['event_time']) ? Carbon::createFromTimestamp((int) $raw['event_time'], config('app.timezone')) : $receivedAt;

        $user = $this->normalizer->canonicalize($raw['user_data'] ?? []);
        if ($source === 'browser') {
            // Never trust the page for these.
            $user['client_ip_address'] = (string) $request->ip();
            $user['client_user_agent'] = mb_substr((string) $request->userAgent(), 0, 1000);
        }

        $user = $policy->user($user);

        $custom = $policy->custom($raw['custom_data'] ?? []);
        if (isset($custom['value'])) {
            $custom['value'] = (float) $custom['value'];
            $custom['currency'] = strtoupper($custom['currency'] ?? $website->currency);
        }

        $payload = [
            'event_name' => $name,
            'event_id' => $storedId = $policy->eventId($eventId),
            'event_source_url' => $policy->url($raw['event_source_url'] ?? null),
            'action_source' => $raw['action_source'] ?? 'website',
            'custom_data' => $custom,
        ];

        try {
            $event = TrackingEvent::create([
                ...$payload,
                'website_id' => $website->id,
                'source' => $source,
                'event_time' => $eventTime,
                'user_data' => $user,
                ...$this->identities->columns($user, $config['default_phone_country_code']),
                'context' => $policy->context($raw['context'] ?? []),
                'consent' => $raw['consent'] ?? null,
                'payload_hash' => hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)),
                'processing_status' => 'stored',
                'is_conversion' => in_array($name, config('tracking.conversion_events'), true),
                'received_at' => $receivedAt,
                'validated_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            $existing = TrackingEvent::query()
                ->where(['website_id' => $website->id, 'event_name' => $name, 'event_id' => $storedId])
                ->first();
            $existing?->increment('duplicate_count');
            if ($existing && $this->complete($existing, $user, $source, $config['default_phone_country_code'])) {
                $this->logger->event($existing, 'merged', 'A second copy filled in missing identifiers.', ['source' => $source]);
            }

            return new IngestResult('duplicate', $eventId, event: $existing);
        }

        // At most one write per minute, so busy sites do not contend on this row.
        if (Cache::add("site-seen:{$website->id}", 1, 60)) {
            $website->newQuery()->whereKey($website->id)->update(['last_event_at' => $receivedAt]);
        }

        $this->logger->event($event, 'stored', 'Event received, validated and stored.', ['source' => $source]);
        $this->queue($event);

        return new IngestResult('accepted', $eventId, event: $event);
    }

    /** The event is already stored, so a queue outage only delays it: the sweeper retries. */
    public function queue(TrackingEvent $event): bool
    {
        $event->update(['processing_status' => 'queued', 'queued_at' => now()]);

        try {
            ProcessTrackingEvent::dispatch($event->id)->onQueue(config('tracking.queues.process'));

            return true;
        } catch (Throwable $e) {
            report($e);
            $event->update(['processing_status' => 'stored', 'queued_at' => null]);

            return false;
        }
    }

    /** @return array<string, mixed> */
    private function rules(string $source): array
    {
        return [
            'event_name' => ['required', 'string', 'regex:'.self::NAME_PATTERN],
            'event_id' => ['required', 'string', 'max:128', 'regex:/^[\x21-\x7E]+$/'],
            'event_time' => ['nullable', 'integer', function ($attribute, $value, $fail) {
                $days = config('tracking.max_event_age_days');
                if ((int) $value > 100_000_000_000) {
                    $fail('The event time must be in seconds, not milliseconds.');

                    return;
                }
                if ((int) $value < now()->subDays($days)->timestamp || (int) $value > now()->addMinutes(5)->timestamp) {
                    $fail("The event time must be within the last {$days} days and not in the future.");
                }
            }],
            'event_source_url' => [$source === 'browser' ? 'required' : 'nullable', 'string', 'url:http,https', 'max:4096'],
            'action_source' => ['nullable', Rule::in($source === 'browser' ? ['website'] : self::ACTION_SOURCES)],
            'user_data' => ['nullable', 'array', 'max:40'],
            'custom_data' => ['nullable', 'array', 'max:100'],
            'custom_data.value' => ['nullable', 'required_if:event_name,Purchase', 'numeric', 'min:0', 'max:999999999999'],
            'custom_data.currency' => ['nullable', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'custom_data.contents' => ['nullable', 'array', 'max:200'],
            'custom_data.contents.*' => ['array'],
            'custom_data.content_ids' => ['nullable', 'array', 'max:200'],
            'custom_data.content_ids.*' => ['max:200'],
            'context' => ['nullable', 'array', 'max:40'],
            'consent' => ['nullable', 'array:marketing,analytics'],
            'consent.marketing' => ['nullable', 'boolean:strict'],
            'consent.analytics' => ['nullable', 'boolean:strict'],
        ];
    }

    /**
     * The first copy of an event wins, but the second often knows more about the person.
     * Until a worker takes the event, blank identifiers are filled in; nothing is overwritten.
     *
     * @param  array<string, string>  $user
     */
    private function complete(TrackingEvent $event, array $user, string $source, ?string $countryCode): bool
    {
        if ($source === 'browser') {
            // The public endpoint may add browser identifiers, never someone's identity.
            $user = array_intersect_key($user, array_flip(['fbp', 'fbc', 'ttclid', 'ttp', 'gclid', 'gbraid', 'wbraid', 'sc_click_id', 'sc_cookie1', 'client_ip_address', 'client_user_agent']));
        }

        return DB::transaction(function () use ($event, $user, $countryCode) {
            // Claiming an event updates the same row, so the lock decides who is first.
            $row = TrackingEvent::query()->lockForUpdate()->find($event->id);
            $known = $row?->user_data ?? [];
            if (! $row || ! in_array($row->processing_status, ['stored', 'queued'], true) || ! array_diff_key($user, $known)) {
                return false;
            }
            $merged = $known + $user;

            return $row->update(['user_data' => $merged, ...$this->identities->columns($merged, $countryCode)]);
        });
    }
}

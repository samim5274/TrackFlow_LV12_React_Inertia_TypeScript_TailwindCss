<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\DeliverTrackingEvent;
use App\Models\TrackingEvent;
use App\Models\Website;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TrackEventController extends Controller
{
    public function __invoke(Request $request, Website $website): JsonResponse
    {
        abort_unless($website->is_active, 404);
        $providedKey = (string) $request->header('X-Tracking-Key');
        abort_unless($providedKey !== '' && hash_equals(
            $website->ingest_key_hash,
            hash('sha256', $providedKey)
        ), 401, 'Invalid tracking key.');

        $origin = parse_url((string) $request->headers->get('origin'), PHP_URL_HOST);
        $domain = strtolower(preg_replace('/^www\./', '', $website->domain));
        if ($origin && $website->allowed_origins) {
            $allowed = collect($website->allowed_origins)
                ->map(fn ($host) => strtolower(preg_replace('/^www\./', '', $host)));
            abort_unless($allowed->contains(strtolower(preg_replace('/^www\./', '', $origin))), 403);
        } elseif ($origin && strtolower(preg_replace('/^www\./', '', $origin)) !== $domain) {
            abort(403, 'Origin not allowed.');
        }

        $data = $request->validate([
            'event_name' => ['required', 'string', 'max:100'],
            'event_id' => ['required', 'string', 'max:128'],
            'event_time' => ['nullable', 'integer', 'min:1'],
            'event_source_url' => ['nullable', 'url', 'max:2048'],
            'action_source' => ['nullable', Rule::in(['website', 'app', 'phone_call', 'physical_store'])],
            'user_data' => ['nullable', 'array'],
            'custom_data' => ['nullable', 'array'],
            'context' => ['nullable', 'array'],
            'consent' => ['nullable', 'array'],
        ]);

        // Avoid storing or forwarding customer identifiers when consent is explicitly false.
        if (($data['consent']['marketing'] ?? null) === false) {
            return response()->json(['accepted' => false, 'reason' => 'marketing_consent_denied'], 202);
        }

        $eventTime = isset($data['event_time'])
            ? now()->setTimestamp($data['event_time'])
            : now();

        abort_if($eventTime->lt(now()->subDays(7)) || $eventTime->gt(now()->addMinutes(5)), 422, 'Invalid event_time.');

        $payload = [
            'event_name' => $data['event_name'],
            'event_id' => $data['event_id'],
            'event_time' => $eventTime->timestamp,
            'event_source_url' => $data['event_source_url'] ?? null,
            'action_source' => $data['action_source'] ?? 'website',
            'user_data' => $data['user_data'] ?? [],
            'custom_data' => $data['custom_data'] ?? [],
            'context' => $data['context'] ?? [],
        ];
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        try {
            $event = DB::transaction(function () use ($website, $payload, $hash) {
                return TrackingEvent::create([
                    'website_id' => $website->id,
                    'event_id' => $payload['event_id'],
                    'event_name' => $payload['event_name'],
                    'event_time' => now()->setTimestamp($payload['event_time']),
                    'event_source_url' => $payload['event_source_url'],
                    'action_source' => $payload['action_source'],
                    'user_data' => $payload['user_data'],
                    'custom_data' => $payload['custom_data'],
                    'context' => $payload['context'],
                    'payload_hash' => $hash,
                    'status' => 'queued',
                ]);
            });
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_contains(strtolower($e->getMessage()), 'unique')) {
                return response()->json(['accepted' => true, 'duplicate' => true], 202);
            }
            throw $e;
        }

        DeliverTrackingEvent::dispatch($event->id)->afterCommit();

        return response()->json(['accepted' => true, 'event_id' => $event->event_id], 202);
    }
}

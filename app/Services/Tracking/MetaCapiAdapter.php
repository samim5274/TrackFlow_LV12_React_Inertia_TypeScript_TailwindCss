<?php

namespace App\Services\Tracking;

use App\Models\TrackingDestination;
use App\Models\TrackingEvent;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MetaCapiAdapter implements ProviderAdapter
{
    public function send(TrackingEvent $event, TrackingDestination $destination): array
    {
        $token = $destination->access_token;
        if (!$token || !$destination->external_id) throw new RuntimeException('Meta Pixel ID/token missing.');

        $user = $event->user_data ?? [];
        $userData = [];
        foreach (['em', 'ph', 'fn', 'ln', 'external_id', 'ct', 'st', 'zp', 'country'] as $key) {
            if (!empty($user[$key])) {
                $values = is_array($user[$key]) ? $user[$key] : [$user[$key]];
                $userData[$key] = array_map(fn ($v) => hash('sha256', strtolower(trim((string) $v))), $values);
            }
        }
        foreach (['client_ip_address', 'client_user_agent', 'fbp', 'fbc'] as $key) {
            if (!empty($user[$key])) $userData[$key] = $user[$key];
        }

        $payload = [
            'data' => [[
                'event_name' => $event->event_name,
                'event_time' => $event->event_time->timestamp,
                'event_id' => $event->event_id,
                'action_source' => $event->action_source,
                'event_source_url' => $event->event_source_url,
                'user_data' => $userData,
                'custom_data' => $event->custom_data ?? [],
            ]],
        ];
        if ($destination->test_code) $payload['test_event_code'] = $destination->test_code;

        $response = Http::timeout(15)->retry(2, 300)
            ->post("https://graph.facebook.com/v22.0/{$destination->external_id}/events?access_token=".urlencode($token), $payload);

        if (!$response->successful()) throw new RuntimeException('Meta CAPI error: '.$response->status().' '.$response->body());
        return ['status' => $response->status(), 'body' => $response->json() ?? []];
    }
}

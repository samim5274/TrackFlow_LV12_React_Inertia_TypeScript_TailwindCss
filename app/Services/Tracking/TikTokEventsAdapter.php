<?php

namespace App\Services\Tracking;

use App\Models\TrackingDestination;
use App\Models\TrackingEvent;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TikTokEventsAdapter implements ProviderAdapter
{
    public function send(TrackingEvent $event, TrackingDestination $destination): array
    {
        if (!$destination->access_token || !$destination->external_id) {
            throw new RuntimeException('TikTok Pixel Code/access token missing.');
        }

        $user = $event->user_data ?? [];
        $identify = [];
        foreach (['email' => 'em', 'phone_number' => 'ph', 'external_id' => 'external_id'] as $target => $source) {
            if (!empty($user[$source])) {
                $identify[$target] = hash('sha256', strtolower(trim((string) $user[$source])));
            }
        }

        $properties = $event->custom_data ?? [];
        $body = [
            'event_source' => 'web',
            'event_source_id' => $destination->external_id,
            'data' => [[
                'event' => $event->event_name,
                'event_time' => $event->event_time->timestamp,
                'event_id' => $event->event_id,
                'user' => array_filter([
                    'email' => $identify['email'] ?? null,
                    'phone' => $identify['phone_number'] ?? null,
                    'external_id' => $identify['external_id'] ?? null,
                    'ip' => $user['client_ip_address'] ?? null,
                    'user_agent' => $user['client_user_agent'] ?? null,
                    'ttp' => $event->context['ttp'] ?? null,
                    'ttclid' => $event->context['ttclid'] ?? null,
                ]),
                'page' => ['url' => $event->event_source_url],
                'properties' => $properties,
            ]],
        ];

        $response = Http::withHeaders(['Access-Token' => $destination->access_token])
            ->timeout(15)->retry(2, 300)
            ->post('https://business-api.tiktok.com/open_api/v1.3/event/track/', $body);

        if (!$response->successful() || (($response->json('code') ?? 0) !== 0)) {
            throw new RuntimeException('TikTok Events API error: '.$response->status().' '.$response->body());
        }
        return ['status' => $response->status(), 'body' => $response->json() ?? []];
    }
}

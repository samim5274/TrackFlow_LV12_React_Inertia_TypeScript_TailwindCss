<?php

namespace App\Http\Resources;

use App\Models\EventDelivery;
use App\Models\TrackingEvent;
use App\Support\SensitiveData;

/** Dashboard shapes for events. Personal data is masked before it leaves the server. */
final class EventRow
{
    /** @return array<string, mixed> */
    public static function make(TrackingEvent $event): array
    {
        return [
            'id' => $event->public_id,
            'event_id' => $event->event_id,
            'event_name' => $event->event_name,
            'website' => $event->website?->name,
            'source' => $event->source,
            'status' => $event->processing_status,
            'is_test' => $event->is_test,
            'event_time' => $event->event_time?->toIso8601String(),
            'received_at' => $event->received_at?->toIso8601String(),
            'duration_ms' => $event->durationMs(),
            'deliveries' => $event->deliveries->map(fn (EventDelivery $d) => [
                'platform' => $d->provider,
                'status' => $d->status,
                'http_status' => $d->http_status,
                'error' => $d->last_error,
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(TrackingEvent $event): array
    {
        $event->loadMissing(['website:id,name', 'deliveries.pixel:id,name,external_id', 'logs']);

        return [
            ...self::make($event),
            'event_source_url' => $event->event_source_url,
            'action_source' => $event->action_source,
            'user_data' => (object) SensitiveData::maskUser($event->user_data ?? []),
            'custom_data' => (object) ($event->custom_data ?? []),
            'context' => (object) ($event->context ?? []),
            'consent' => $event->consent,
            'duplicate_count' => $event->duplicate_count,
            'timeline' => array_map(fn ($t) => $t?->format('Y-m-d\TH:i:s.vP'), [
                'received' => $event->received_at,
                'validated' => $event->validated_at,
                'queued' => $event->queued_at,
                'processed' => $event->processed_at,
                'completed' => $event->completed_at,
            ]),
            'deliveries' => $event->deliveries->map(fn (EventDelivery $d) => [
                'id' => $d->id,
                'platform' => $d->provider,
                'pixel' => $d->pixel ? "{$d->pixel->name} ({$d->pixel->external_id})" : 'Deleted pixel',
                'mapped_event_name' => $d->mapped_event_name,
                'status' => $d->status,
                'is_test' => $d->is_test,
                'http_status' => $d->http_status,
                'attempts' => $d->attempts,
                'duration_ms' => $d->duration_ms,
                'error_code' => $d->error_code,
                'error' => $d->last_error,
                'confirmation' => $d->confirmation_status,
                'request_id' => $d->platform_request_id,
                'next_retry_at' => $d->next_retry_at?->toIso8601String(),
                'request' => $d->request_payload,
                'response' => $d->response_body,
            ])->all(),
            'logs' => $event->logs->sortBy('id')->values()->map(fn ($log) => [
                'id' => $log->id, 'level' => $log->level, 'stage' => $log->stage, 'message' => $log->message,
                'context' => $log->context, 'at' => $log->created_at?->format('Y-m-d\TH:i:s.vP'),
            ])->all(),
        ];
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\DTO\IngestResult;
use App\Http\Controllers\Controller;
use App\Models\TrackingEvent;
use App\Models\Website;
use App\Services\Analytics\AnalyticsService;
use App\Services\Tracking\IngestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Private server-to-server API. The website always comes from the key. */
class TrackEventController extends Controller
{
    public function store(Request $request, IngestionService $ingestion): JsonResponse
    {
        $events = $request->input('events');
        if ($events === null) {
            return $this->single($ingestion->ingest($this->website($request), $request->json()->all(), 'server', $request));
        }

        if (! is_array($events) || ! array_is_list($events) || $events === [] || count($events) > config('tracking.max_batch')) {
            return response()->json(['message' => 'Send between 1 and '.config('tracking.max_batch').' events.'], 422);
        }

        $results = array_map(fn ($event) => is_array($event)
            ? $ingestion->ingest($this->website($request), $event, 'server', $request)->toArray()
            : ['status' => 'invalid', 'reason' => 'validation_failed'], $events);
        $statuses = array_column($results, 'status');

        return response()->json([
            'accepted' => count(array_keys($statuses, 'accepted', true)),
            'results' => $results,
        ], array_diff($statuses, ['invalid']) === [] ? 422 : 202);
    }

    /** Original single-event endpoint. The ID in the path must match the key. */
    public function legacy(Request $request, string $publicId, IngestionService $ingestion): JsonResponse
    {
        abort_unless(hash_equals($this->website($request)->public_id, $publicId), 401, 'Invalid key.');

        return $this->single($ingestion->ingest($this->website($request), $request->json()->all(), 'server', $request));
    }

    public function show(Request $request, string $eventId): JsonResponse
    {
        $events = TrackingEvent::with('deliveries')
            ->where('website_id', $this->website($request)->id)->where('event_id', $this->website($request)->privacy()->eventId($eventId))
            ->limit(20)->get();
        abort_if($events->isEmpty(), 404, 'Event not found.');

        return response()->json(['data' => $events->map(fn (TrackingEvent $event) => [
            'event_id' => $event->event_id,
            'event_name' => $event->event_name,
            'status' => $event->processing_status,
            'source' => $event->source,
            'received_at' => $event->received_at?->toIso8601String(),
            'completed_at' => $event->completed_at?->toIso8601String(),
            'deliveries' => $event->deliveries->map(fn ($d) => [
                'platform' => $d->provider,
                'status' => $d->status,
                'attempts' => $d->attempts,
                'delivered_at' => $d->delivered_at?->toIso8601String(),
                'error' => $d->last_error,
            ]),
        ])]);
    }

    public function stats(Request $request, AnalyticsService $analytics): JsonResponse
    {
        $input = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $filters = $analytics->filters([...array_filter($input), 'website_id' => $this->website($request)->id]);
        abort_if(strtotime($filters['to']) - strtotime($filters['from']) > 366 * 86400, 422, 'The range may cover at most 366 days.');
        abort_if($filters['from'] > $filters['to'], 422, 'The start date must not be after the end date.');
        $report = $analytics->report($filters);

        return response()->json(['data' => [
            'from' => $filters['from'], 'to' => $filters['to'], 'timezone' => $report['timezone'],
            'totals' => $report['kpis'], 'by_day' => $report['over_time'], 'by_platform' => $report['by_platform'],
            'by_event' => $report['by_event'],
        ]]);
    }

    private function website(Request $request): Website
    {
        return $request->attributes->get('website');
    }

    private function single(IngestResult $result): JsonResponse
    {
        return response()->json([
            'accepted' => $result->status === 'accepted' || $result->status === 'duplicate',
            'duplicate' => $result->status === 'duplicate',
            ...$result->toArray(),
        ], $result->status === 'invalid' ? 422 : 202);
    }
}

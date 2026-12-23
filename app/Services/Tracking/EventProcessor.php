<?php

namespace App\Services\Tracking;

use App\Jobs\DeliverTrackingEvent;
use App\Models\EventDelivery;
use App\Models\TrackingEvent;
use App\Services\Analytics\AnalyticsAggregator;
use Illuminate\Support\Facades\DB;

/** Routes a stored event to the pixels assigned to its website. */
class EventProcessor
{
    public function __construct(
        private readonly MappingResolver $mapping,
        private readonly TrackingLogger $logger,
        private readonly AnalyticsAggregator $analytics,
    ) {}

    public function process(int $eventId): void
    {
        // Atomic claim: only one worker proceeds.
        $claimed = TrackingEvent::query()->whereKey($eventId)
            ->whereIn('processing_status', ['stored', 'queued'])
            ->update(['processing_status' => 'processing', 'processed_at' => null]);
        if (! $claimed) {
            return;
        }

        $event = TrackingEvent::with(['website.mappings.parameters', 'website.pixels.integration'])->findOrFail($eventId);
        $website = $event->website;
        $only = $event->is_test ? ($event->context['test_pixel_id'] ?? null) : null;
        $rule = isset($event->context['rule_id']) ? $website->rules()->find((int) $event->context['rule_id']) : null;
        $destinations = $rule?->destinations ?: null;
        $dispatch = [];
        $ignored = [];

        foreach ($website->pixels as $pixel) {
            if ($only !== null && $pixel->id !== $only) {
                continue;
            }
            if ($destinations !== null && ! in_array($pixel->id, $destinations, true)) {
                $ignored[$pixel->name] = 'Not a destination of the tracking rule.';

                continue;
            }
            if (! $pixel->is_active || ! $pixel->integration->is_active) {
                $ignored[$pixel->name] = 'Disabled.';

                continue;
            }

            $mapped = $this->mapping->resolve($event, $pixel, $website);
            if (is_string($mapped)) {
                $ignored[$pixel->name] = $mapped;

                continue;
            }

            $delivery = EventDelivery::firstOrCreate(
                ['tracking_event_id' => $event->id, 'tracking_pixel_id' => $pixel->id],
                [
                    'integration_id' => $pixel->integration_id,
                    'website_id' => $website->id,
                    'provider' => $pixel->integration->platform,
                    'mapped_event_name' => $mapped->name,
                    'status' => 'pending',
                    'is_test' => $event->is_test || $pixel->isTest(),
                ],
            );
            if (in_array($delivery->status, ['pending', 'retrying'], true)) {
                $dispatch[] = $delivery->id;
            }
        }

        $event->update(['processed_at' => now()]);
        $this->logger->event($event, 'processed', $dispatch
            ? 'Routed to '.count($dispatch).' destination(s).'
            : 'No destination needed this event.', array_filter(['ignored' => $ignored]));

        foreach ($dispatch as $id) {
            DeliverTrackingEvent::dispatch($id)->onQueue(config('tracking.queues.deliver'));
        }

        $this->rollUp($event->id);
    }

    /** Derives the event status once every delivery has finished. */
    public function rollUp(int $eventId): void
    {
        DB::transaction(function () use ($eventId) {
            $event = TrackingEvent::query()->lockForUpdate()->find($eventId);
            if (! $event || $event->processed_at === null) {
                return;
            }

            $counts = EventDelivery::query()->where('tracking_event_id', $eventId)
                ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
            if ($counts->only(EventDelivery::OPEN)->sum() > 0) {
                return;
            }

            $delivered = $counts['delivered'] ?? 0;
            $failed = $counts['failed'] ?? 0;
            $status = match (true) {
                $failed && $delivered => 'partial',
                $failed > 0 => 'failed',
                $delivered > 0 => 'delivered',
                default => 'processed',
            };
            $event->update(['processing_status' => $status, 'completed_at' => now()]);
            $this->analytics->touch($event);
        });
    }
}

<?php

namespace App\Services\Tracking;

use App\Jobs\DeliverTrackingEvent;
use App\Models\EventDelivery;
use App\Models\FailedEventRecord;
use App\Models\TrackingEvent;
use App\Models\TrackingPixel;
use App\Models\Website;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Operator actions on stored events. */
class EventActions
{
    public function __construct(
        private readonly IngestionService $ingestion,
        private readonly EventProcessor $processor,
        private readonly TrackingLogger $logger,
    ) {}

    /** Re-sends failed deliveries only. Returns how many were queued. */
    public function retry(TrackingEvent $event): int
    {
        return $this->retryDeliveries(EventDelivery::query()->where(['tracking_event_id' => $event->id, 'status' => 'failed'])->pluck('id')->all());
    }

    /** @param list<int> $ids */
    public function retryDeliveries(array $ids): int
    {
        $count = 0;
        foreach (EventDelivery::with('event')->whereIn('id', $ids)->where('status', 'failed')->get() as $delivery) {
            DB::transaction(function () use ($delivery) {
                $delivery->update(['status' => 'pending', 'attempts' => 0, 'error_code' => null, 'last_error' => null, 'confirmation_status' => null]);
                $delivery->event->update(['processing_status' => 'processing', 'completed_at' => null]);
            });
            $this->logger->delivery($delivery, 'Manual retry requested.');
            DeliverTrackingEvent::dispatch($delivery->id)->onQueue(config('tracking.queues.deliver'));
            $count++;
        }

        return $count;
    }

    /**
     * Routes the event again to every current destination, including ones that already
     * accepted it. The event ID is unchanged, so platforms can deduplicate.
     */
    public function replay(TrackingEvent $event): bool
    {
        if (in_array($event->processing_status, TrackingEvent::PENDING, true)) {
            return false;
        }

        DB::transaction(function () use ($event) {
            EventDelivery::query()->where('tracking_event_id', $event->id)
                ->update(['status' => 'pending', 'attempts' => 0, 'error_code' => null, 'last_error' => null, 'delivered_at' => null, 'confirmation_status' => null]);
            // Deliveries to pixels that are no longer assigned cannot be sent again.
            EventDelivery::query()->where('tracking_event_id', $event->id)
                ->where(fn ($q) => $q->whereNull('tracking_pixel_id')->orWhereNotIn('tracking_pixel_id', $event->website->pixels()->select('tracking_pixels.id')))
                ->update(['status' => 'skipped', 'error_code' => 'skipped', 'last_error' => 'The pixel is no longer assigned to this website.']);
            FailedEventRecord::query()->where('tracking_event_id', $event->id)->whereNull('resolved_at')
                ->update(['resolved_at' => now(), 'resolution' => 'replayed']);
            $event->update(['processed_at' => null, 'completed_at' => null]);
        });
        $this->logger->event($event, 'replay', 'Replay requested.');
        $this->ingestion->queue($event);

        return true;
    }

    /** Sends a labelled test event to one pixel. It is excluded from analytics. @param array<string, mixed> $data */
    public function sendTest(Website $website, TrackingPixel $pixel, array $data): TrackingEvent
    {
        $now = now();
        $event = TrackingEvent::create([
            'website_id' => $website->id,
            'event_id' => 'test-'.Str::lower((string) Str::ulid()),
            'event_name' => $data['event_name'],
            'event_time' => $now,
            'event_source_url' => $data['event_source_url'] ?? $website->url,
            'action_source' => 'website',
            'source' => 'server',
            'user_data' => array_filter([
                'em' => $data['email'] ?? null,
                'gclid' => $data['gclid'] ?? null,
                'client_ip_address' => $data['ip'] ?? '203.0.113.10',
                'client_user_agent' => $data['user_agent'] ?? 'TrackFlow test event',
            ]),
            'custom_data' => array_filter(['value' => isset($data['value']) ? (float) $data['value'] : null, 'currency' => $data['currency'] ?? $website->currency], fn ($v) => $v !== null),
            'context' => ['test_pixel_id' => $pixel->id],
            'consent' => ['marketing' => true],
            'payload_hash' => hash('sha256', (string) json_encode($data)),
            'processing_status' => 'queued',
            'is_test' => true,
            'received_at' => $now,
            'validated_at' => $now,
            'queued_at' => $now,
        ]);

        // Runs inline so the page can show the platform's answer.
        $this->processorInline($event);

        return $event->refresh();
    }

    private function processorInline(TrackingEvent $event): void
    {
        $default = config('queue.default');
        config(['queue.default' => 'sync']);

        try {
            $this->processor->process($event->id);
        } finally {
            config(['queue.default' => $default]);
        }
    }
}

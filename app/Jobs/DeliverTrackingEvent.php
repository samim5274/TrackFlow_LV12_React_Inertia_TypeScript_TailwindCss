<?php

namespace App\Jobs;

use App\Models\EventDelivery;
use App\Models\TrackingDestination;
use App\Models\TrackingEvent;
use App\Services\Tracking\ProviderRegistry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class DeliverTrackingEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;
    public array $backoff = [10, 30, 120, 300];

    public function __construct(public int $eventId) {}

    public function handle(ProviderRegistry $registry): void
    {
        $event = TrackingEvent::with('website.destinations')->findOrFail($this->eventId);

        foreach ($event->website->destinations->where('is_active', true) as $destination) {
            $delivery = EventDelivery::firstOrCreate(
                ['tracking_event_id' => $event->id, 'tracking_destination_id' => $destination->id],
                ['provider' => $destination->provider, 'status' => 'pending']
            );

            if ($delivery->status === 'delivered') continue;

            try {
                $result = $registry->for($destination->provider)->send($event, $destination);
                $delivery->update([
                    'status' => 'delivered',
                    'http_status' => $result['status'] ?? 200,
                    'response_body' => $result['body'] ?? [],
                    'attempts' => $delivery->attempts + 1,
                    'delivered_at' => now(),
                    'last_error' => null,
                ]);
            } catch (Throwable $e) {
                $delivery->update([
                    'status' => 'failed',
                    'attempts' => $delivery->attempts + 1,
                    'last_error' => mb_substr($e->getMessage(), 0, 4000),
                ]);
                report($e);
            }
        }

        $event->update(['status' => $event->deliveries()->where('status', 'failed')->exists() ? 'partial' : 'processed']);
    }
}

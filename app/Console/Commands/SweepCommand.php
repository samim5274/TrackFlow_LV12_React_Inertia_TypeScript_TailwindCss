<?php

namespace App\Console\Commands;

use App\Jobs\DeliverTrackingEvent;
use App\Models\EventDelivery;
use App\Models\TrackingEvent;
use App\Services\QueueMonitor;
use App\Services\Tracking\IngestionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SweepCommand extends Command
{
    protected $signature = 'trackflow:sweep';

    protected $description = 'Re-queue events and deliveries whose job was lost';

    public function handle(IngestionService $ingestion): int
    {
        Cache::put(QueueMonitor::SCHEDULER_KEY, now()->timestamp, 86400);

        // Workers that died mid-way.
        TrackingEvent::query()->where('processing_status', 'processing')->whereNull('processed_at')
            ->where('updated_at', '<', now()->subMinutes(10))->update(['processing_status' => 'stored']);
        EventDelivery::query()->where('status', 'processing')
            ->where('last_attempt_at', '<', now()->subMinutes(10))->update(['status' => 'retrying', 'next_retry_at' => now()]);

        $events = TrackingEvent::query()
            ->where(fn ($q) => $q->where('processing_status', 'stored')->where('received_at', '<', now()->subMinute()))
            ->orWhere(fn ($q) => $q->where('processing_status', 'queued')->where('queued_at', '<', now()->subHour()))
            ->orderBy('id')->limit(1000)->get();
        $queued = 0;
        foreach ($events as $event) {
            if (! $ingestion->queue($event)) {
                break; // The queue is still down.
            }
            $queued++;
        }

        // Retries normally run from their delayed job; allow it some slack first.
        $sync = config('queue.default') === 'sync';
        $deliveries = EventDelivery::query()
            ->where(fn ($q) => $q->where('status', 'retrying')->where('next_retry_at', '<', $sync ? now() : now()->subMinutes(5))
                // "updated_at" moves when a job is re-queued here, so a stopped worker gets one job per hour, not per minute.
                ->where(fn ($w) => $w->whereColumn('updated_at', '<=', 'next_retry_at')->orWhere('updated_at', '<', now()->subHour())))
            ->orWhere(fn ($q) => $q->where('status', 'pending')->where('updated_at', '<', now()->subHour()))
            ->orderBy('id')->limit(1000)->pluck('id');
        foreach ($deliveries as $id) {
            EventDelivery::query()->whereKey($id)->update(['updated_at' => now()]);
            DeliverTrackingEvent::dispatch($id)->onQueue(config('tracking.queues.deliver'));
        }

        $this->info("Re-queued {$queued} event(s) and {$deliveries->count()} delivery(ies).");

        return self::SUCCESS;
    }
}

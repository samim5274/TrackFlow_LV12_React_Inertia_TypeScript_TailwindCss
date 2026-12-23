<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

class QueueMonitor
{
    public const WORKER_KEY = 'trackflow:worker-heartbeat';

    public const SCHEDULER_KEY = 'trackflow:scheduler-heartbeat';

    /** @return array<string, mixed> */
    public function status(): array
    {
        $default = config('queue.default');
        $connections = $default === 'failover' ? config('queue.connections.failover.connections') : [$default];
        $queues = array_values(array_unique([config('tracking.queues.process'), config('tracking.queues.deliver')]));

        return [
            'driver' => $default,
            'worker_seen_at' => $this->iso(Cache::get(self::WORKER_KEY)),
            'scheduler_seen_at' => $this->iso(Cache::get(self::SCHEDULER_KEY)),
            'queues' => array_merge(...array_map(fn ($c) => array_map(fn ($q) => $this->queue($c, $q), $queues), $connections)),
            'failed_jobs' => $this->failedJobs(),
            'backlog' => DB::table('tracking_events')->whereIn('processing_status', ['stored', 'queued', 'processing'])->count(),
            'retrying' => DB::table('event_deliveries')->where('status', 'retrying')->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function queue(string $connection, string $queue): array
    {
        try {
            $q = Queue::connection($connection);
            $oldest = $connection === 'sync' ? null : $q->creationTimeOfOldestPendingJob($queue);

            return [
                'connection' => $connection, 'queue' => $queue, 'reachable' => true,
                'pending' => $connection === 'sync' ? 0 : $q->pendingSize($queue),
                'delayed' => $connection === 'sync' ? 0 : $q->delayedSize($queue),
                'reserved' => $connection === 'sync' ? 0 : $q->reservedSize($queue),
                'oldest_at' => $oldest ? Carbon::createFromTimestamp($oldest)->toIso8601String() : null,
            ];
        } catch (Throwable $e) {
            report($e);

            return ['connection' => $connection, 'queue' => $queue, 'reachable' => false, 'pending' => 0, 'delayed' => 0, 'reserved' => 0, 'oldest_at' => null];
        }
    }

    /** @return list<array<string, mixed>> */
    private function failedJobs(): array
    {
        return DB::table('failed_jobs')->orderByDesc('id')->limit(50)->get()->map(fn ($job) => [
            'uuid' => $job->uuid,
            'name' => class_basename(json_decode($job->payload, true)['displayName'] ?? 'Unknown'),
            'connection' => $job->connection,
            'queue' => $job->queue,
            'error' => mb_substr(strtok($job->exception, "\n") ?: '', 0, 300),
            'failed_at' => Carbon::parse($job->failed_at)->toIso8601String(),
        ])->all();
    }

    private function iso(?int $timestamp): ?string
    {
        return $timestamp ? Carbon::createFromTimestamp($timestamp)->toIso8601String() : null;
    }
}

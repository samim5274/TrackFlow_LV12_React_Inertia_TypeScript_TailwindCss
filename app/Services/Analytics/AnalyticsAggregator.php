<?php

namespace App\Services\Analytics;

use App\Models\TrackingEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Maintains analytics_daily. A day is always recomputed from raw rows, so running it
 * twice gives the same result. Rows with platform "" count events; the others count
 * deliveries on that platform.
 */
class AnalyticsAggregator
{
    private const LIVE_SECONDS = 15;

    /** Marks an older day for recomputation after a late delivery or replay. */
    public function touch(TrackingEvent $event): void
    {
        $day = $event->received_at?->copy()->setTimezone($this->timezone())->toDateString();
        if ($day && $day < $this->today()->subDay()->toDateString()) {
            DB::table('analytics_days')->where(['date' => $day, 'is_frozen' => false])->update(['is_dirty' => true]);
        }
    }

    /** Brings every day in the range up to date. Dates are in the reporting timezone. */
    public function refresh(string $from, string $to): void
    {
        $first = DB::table('tracking_events')->min('received_at');
        if ($first === null) {
            return;
        }

        $start = max($from, Carbon::parse($first, 'UTC')->setTimezone($this->timezone())->toDateString());
        $end = min($to, $this->today()->toDateString());
        $live = $this->today()->subDay()->toDateString();
        $known = DB::table('analytics_days')->whereBetween('date', [$start, $end])->get()->keyBy(fn ($r) => substr($r->date, 0, 10));

        for ($day = Carbon::parse($start); $day->toDateString() <= $end; $day->addDay()) {
            $date = $day->toDateString();
            $state = $known[$date] ?? null;
            $stale = ! $state || $state->is_dirty
                || ($date >= $live && Carbon::parse($state->aggregated_at, 'UTC')->lt(now()->subSeconds(self::LIVE_SECONDS)))
                // Aggregated before the day ended, and not refreshed since.
                || ($date < $live && $state->aggregated_at < $this->bounds($date)[1]->format('Y-m-d H:i:s'));

            if ($stale && ! $state?->is_frozen) {
                $this->aggregate($date);
            }
        }
    }

    public function aggregate(string $date): void
    {
        Cache::lock("analytics:{$date}", 120)->block(10, function () use ($date) {
            if (DB::table('analytics_days')->where(['date' => $date, 'is_frozen' => true])->exists()) {
                return;
            }

            $startedAt = now();
            [$from, $to] = $this->bounds($date);
            $pending = "'".implode("','", TrackingEvent::PENDING)."'";

            $events = DB::table('tracking_events')
                ->where('is_test', false)->where('received_at', '>=', $from)->where('received_at', '<', $to)
                ->groupBy('website_id', 'event_name', 'source')
                ->selectRaw("website_id, event_name, source, '' as platform, count(*) as total,
                    sum(case when processing_status = 'delivered' then 1 else 0 end) as delivered,
                    sum(case when processing_status in ('failed', 'partial') then 1 else 0 end) as failed,
                    sum(case when processing_status in ({$pending}) then 1 else 0 end) as pending,
                    sum(case when processing_status = 'processed' then 1 else 0 end) as skipped,
                    sum(case when is_conversion = 1 then 1 else 0 end) as conversions")
                ->get();

            $deliveries = DB::table('event_deliveries as d')->join('tracking_events as e', 'e.id', '=', 'd.tracking_event_id')
                ->where('e.is_test', false)->where('e.received_at', '>=', $from)->where('e.received_at', '<', $to)
                ->groupBy('e.website_id', 'e.event_name', 'e.source', 'd.provider')
                ->selectRaw("e.website_id, e.event_name, e.source, d.provider as platform, count(*) as total,
                    sum(case when d.status = 'delivered' then 1 else 0 end) as delivered,
                    sum(case when d.status = 'failed' then 1 else 0 end) as failed,
                    sum(case when d.status in ('pending', 'processing', 'retrying') then 1 else 0 end) as pending,
                    sum(case when d.status = 'skipped' then 1 else 0 end) as skipped,
                    sum(case when e.is_conversion = 1 and d.status = 'delivered' then 1 else 0 end) as conversions")
                ->get();

            DB::transaction(function () use ($date, $events, $deliveries, $startedAt) {
                DB::table('analytics_daily')->where('date', $date)->delete();
                foreach ($events->concat($deliveries)->chunk(500) as $chunk) {
                    DB::table('analytics_daily')->insert($chunk->map(fn ($row) => ['date' => $date, ...(array) $row])->values()->all());
                }
                DB::table('analytics_days')->upsert(
                    [['date' => $date, 'aggregated_at' => $startedAt, 'is_dirty' => false, 'is_frozen' => false]],
                    ['date'], ['aggregated_at', 'is_dirty'],
                );
            });
        });
    }

    /** Keeps a day's totals when its raw events are about to be deleted. */
    public function freezeBefore(Carbon $cutoff): void
    {
        $first = DB::table('tracking_events')->where('received_at', '<', $cutoff)->min('received_at');
        if ($first === null) {
            return;
        }
        $from = Carbon::parse($first, 'UTC')->setTimezone($this->timezone())->toDateString();
        $to = $cutoff->copy()->subSecond()->setTimezone($this->timezone())->toDateString();
        $this->refresh($from, $to);
        DB::table('analytics_days')->whereBetween('date', [$from, $to])->update(['is_frozen' => true]);
    }

    public function today(): Carbon
    {
        return now()->setTimezone($this->timezone())->startOfDay();
    }

    /** @return array{0:Carbon, 1:Carbon} UTC start (inclusive) and end (exclusive). */
    public function bounds(string $date): array
    {
        $start = Carbon::parse($date, $this->timezone())->startOfDay();

        return [$start->copy()->utc(), $start->copy()->addDay()->utc()];
    }

    public function timezone(): string
    {
        return config('tracking.reporting_timezone');
    }
}

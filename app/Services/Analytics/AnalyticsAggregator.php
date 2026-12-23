<?php

namespace App\Services\Analytics;

use App\Models\TrackingEvent;
use App\Models\Website;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Maintains analytics_daily. A day is always recomputed from raw rows, so running it
 * twice gives the same result. Rows with platform "" count events; the others count
 * deliveries on that platform. analytics_revenue holds the day's purchase value.
 */
class AnalyticsAggregator
{
    private const LIVE_SECONDS = 15;

    /** Marks an older day for recomputation after a late delivery or replay. */
    public function touch(TrackingEvent $event): void
    {
        $timezone = $this->timezone($event->website);
        $day = $event->received_at?->copy()->setTimezone($timezone)->toDateString();
        if ($day && $day < $this->today($event->website)->subDay()->toDateString()) {
            DB::table('analytics_site_days')->where(['website_id' => $event->website_id, 'date' => $day, 'is_frozen' => false])->update(['is_dirty' => true]);
        }
    }

    /** Brings every day in the range up to date. Dates are in each website's reporting timezone. */
    public function refresh(string $from, string $to, ?int $websiteId = null): void
    {
        foreach (Website::query()->when($websiteId, fn ($q, $id) => $q->whereKey($id))->get(['id', 'timezone', 'tracking_config']) as $website) {
            $this->refreshWebsite($website, $from, $to);
        }
    }

    private function refreshWebsite(Website $website, string $from, string $to): void
    {
        $first = DB::table('tracking_events')->where('website_id', $website->id)->min('received_at');
        if ($first === null) {
            return;
        }

        $timezone = $this->timezone($website);
        $start = max($from, Carbon::parse($first, 'UTC')->setTimezone($timezone)->toDateString());
        $end = min($to, $this->today($website)->toDateString());
        $live = $this->today($website)->subDay()->toDateString();
        $known = DB::table('analytics_site_days')->where('website_id', $website->id)->whereBetween('date', [$from, $end])->get()->keyBy(fn ($r) => substr($r->date, 0, 10));
        // After a timezone change, an old day may now lie before the first event.
        $start = min($start, $known->where('is_dirty', true)->keys()->min() ?? $start);

        for ($day = Carbon::parse($start); $day->toDateString() <= $end; $day->addDay()) {
            $date = $day->toDateString();
            $state = $known[$date] ?? null;
            $stale = ! $state || $state->is_dirty
                || ($date >= $live && Carbon::parse($state->aggregated_at, 'UTC')->lt(now()->subSeconds(self::LIVE_SECONDS)))
                // Aggregated before the day ended, and not refreshed since.
                || ($date < $live && $state->aggregated_at < $this->bounds($date, $timezone)[1]->format('Y-m-d H:i:s'));

            if ($stale && ! $state?->is_frozen) {
                $this->aggregate($website, $date);
            }
        }
    }

    public function aggregate(Website $website, string $date): void
    {
        Cache::lock("analytics:{$website->id}:{$date}", 120)->block(10, function () use ($website, $date) {
            if (DB::table('analytics_site_days')->where(['website_id' => $website->id, 'date' => $date, 'is_frozen' => true])->exists()) {
                return;
            }

            $startedAt = now();
            [$from, $to] = $this->bounds($date, $this->timezone($website));
            $pending = "'".implode("','", TrackingEvent::PENDING)."'";

            $events = DB::table('tracking_events')
                ->where('website_id', $website->id)->where('is_test', false)->where('received_at', '>=', $from)->where('received_at', '<', $to)
                ->groupBy('website_id', 'event_name', 'source')
                ->selectRaw("website_id, event_name, source, '' as platform, count(*) as total,
                    sum(case when processing_status = 'delivered' then 1 else 0 end) as delivered,
                    sum(case when processing_status in ('failed', 'partial') then 1 else 0 end) as failed,
                    sum(case when processing_status in ({$pending}) then 1 else 0 end) as pending,
                    sum(case when processing_status = 'processed' then 1 else 0 end) as skipped,
                    sum(case when is_conversion = 1 then 1 else 0 end) as conversions")
                ->get();

            $deliveries = DB::table('event_deliveries as d')->join('tracking_events as e', 'e.id', '=', 'd.tracking_event_id')
                ->where('e.website_id', $website->id)->where('e.is_test', false)->where('e.received_at', '>=', $from)->where('e.received_at', '<', $to)
                ->groupBy('e.website_id', 'e.event_name', 'e.source', 'd.provider')
                ->selectRaw("e.website_id, e.event_name, e.source, d.provider as platform, count(*) as total,
                    sum(case when d.status = 'delivered' then 1 else 0 end) as delivered,
                    sum(case when d.status = 'failed' then 1 else 0 end) as failed,
                    sum(case when d.status in ('pending', 'processing', 'retrying') then 1 else 0 end) as pending,
                    sum(case when d.status = 'skipped' then 1 else 0 end) as skipped,
                    sum(case when e.is_conversion = 1 and d.status = 'delivered' then 1 else 0 end) as conversions")
                ->get();

            $revenue = DB::table('tracking_events')->where('website_id', $website->id)->where('is_test', false)->where('event_name', 'Purchase')
                ->where('received_at', '>=', $from)->where('received_at', '<', $to)->whereNotNull('custom_data->value')->whereNotNull('custom_data->currency')
                ->groupBy('custom_data->currency')->select('custom_data->currency as currency')->selectRaw("count(*) as orders, sum(json_extract(custom_data, '$.value')) as amount")->get();

            DB::transaction(function () use ($website, $date, $events, $deliveries, $revenue, $startedAt) {
                DB::table('analytics_revenue')->where(['website_id' => $website->id, 'date' => $date])->delete();
                DB::table('analytics_revenue')->insert($revenue->map(fn ($row) => ['website_id' => $website->id, 'date' => $date, 'currency' => $row->currency, 'orders' => $row->orders, 'amount' => round((float) $row->amount, 2)])->all());
                DB::table('analytics_daily')->where(['website_id' => $website->id, 'date' => $date])->delete();
                foreach ($events->concat($deliveries)->chunk(500) as $chunk) {
                    DB::table('analytics_daily')->insert($chunk->map(fn ($row) => ['date' => $date, ...(array) $row])->values()->all());
                }
                DB::table('analytics_site_days')->upsert(
                    [['website_id' => $website->id, 'date' => $date, 'aggregated_at' => $startedAt, 'is_dirty' => false, 'is_frozen' => false]],
                    ['website_id', 'date'], ['aggregated_at', 'is_dirty'],
                );
            });
        });
    }

    /** Keeps a website's totals for days whose raw events are about to be deleted. */
    public function freezeBefore(Website $website, Carbon $cutoff): void
    {
        $first = DB::table('tracking_events')->where('website_id', $website->id)->where('received_at', '<', $cutoff)->min('received_at');
        if ($first === null) {
            return;
        }
        $from = Carbon::parse($first, 'UTC')->setTimezone($this->timezone($website))->toDateString();
        $to = $cutoff->copy()->subSecond()->setTimezone($this->timezone($website))->toDateString();
        $this->refreshWebsite($website, $from, $to);
        DB::table('analytics_site_days')->where('website_id', $website->id)->whereBetween('date', [$from, $to])->update(['is_frozen' => true]);
    }

    /**
     * After a website's day boundaries moved: recompute days that still have all their raw
     * events, and keep the old total of any day that overlaps deleted ones.
     *
     * @return int Days that will be recomputed.
     */
    public function rebuild(Website $website, string $previousTimezone): int
    {
        $days = fn () => DB::table('analytics_site_days')->where('website_id', $website->id)->where('is_frozen', false);
        if ($frozen = DB::table('analytics_site_days')->where(['website_id' => $website->id, 'is_frozen' => true])->max('date')) {
            $deletedUntil = $this->bounds(substr($frozen, 0, 10), $previousTimezone)[1];
            foreach ($days()->orderBy('date')->limit(2)->pluck('date') as $date) {
                if ($this->bounds(substr($date, 0, 10), $this->timezone($website))[0]->lt($deletedUntil)) {
                    DB::table('analytics_site_days')->where(['website_id' => $website->id, 'date' => $date])->update(['is_frozen' => true]);
                }
            }
        }

        return $days()->update(['is_dirty' => true]);
    }

    public function today(?Website $website = null): Carbon
    {
        return now()->setTimezone($this->timezone($website))->startOfDay();
    }

    /** @return array{0:Carbon, 1:Carbon} UTC start (inclusive) and end (exclusive). */
    public function bounds(string $date, ?string $timezone = null): array
    {
        $start = Carbon::parse($date, $timezone ?? $this->timezone())->startOfDay();

        return [$start->copy()->utc(), $start->copy()->addDay()->utc()];
    }

    /** The website's own timezone when it opted in, otherwise the installation's. */
    public function timezone(?Website $website = null): string
    {
        return ($website?->trackingConfig()['report_in_own_timezone'] ?? false) ? $website->timezone : config('tracking.reporting_timezone');
    }
}

<?php

namespace App\Services\Analytics;

use App\Models\TrackingEvent;
use App\Models\Website;
use Illuminate\Support\Facades\DB;

/** How complete recent events are. Counts only: no identifier is read or shown. */
class QualityService
{
    public const DAYS = 7;

    /** Keys platforms use to match an event to a person. */
    private const MATCH_KEYS = ['em', 'ph', 'external_id', 'fbp', 'fbc', 'gclid', 'ttclid', 'sc_click_id', 'client_ip_address', 'client_user_agent'];

    /** @return list<array<string, mixed>> */
    public function report(?int $websiteId): array
    {
        $since = now()->subDays(self::DAYS);
        $query = fn () => DB::table('tracking_events')->where('is_test', false)->where('received_at', '>', $since)->when($websiteId, fn ($q) => $q->where('website_id', $websiteId));
        $names = Website::query()->get(['id', 'name', 'tracking_config'])->keyBy('id');

        $rows = $query()->groupBy('website_id', 'event_name')->selectRaw("website_id, event_name, count(*) as total, sum(duplicate_count) as duplicates,
            sum(case when source = 'server' then 1 else 0 end) as server,
            sum(case when event_source_url is null then 1 else 0 end) as no_url,
            sum(case when json_extract(custom_data, '$.value') is null then 1 else 0 end) as no_value,
            sum(case when json_extract(custom_data, '$.currency') is null then 1 else 0 end) as no_currency")
            ->orderBy('website_id')->orderByDesc('total')->limit(200)->get();

        $coverage = [];
        // Few distinct combinations exist, so this stays small on large tables.
        foreach ($query()->whereNotNull('user_keys')->groupBy('website_id', 'event_name', 'user_keys')->selectRaw('website_id, event_name, user_keys, count(*) as n')->get() as $row) {
            foreach (explode(',', $row->user_keys) as $key) {
                $coverage["{$row->website_id}|{$row->event_name}"][$key] = ($coverage["{$row->website_id}|{$row->event_name}"][$key] ?? 0) + $row->n;
            }
        }

        return $rows->map(function ($row) use ($coverage, $names) {
            $total = (int) $row->total;
            $keys = $coverage["{$row->website_id}|{$row->event_name}"] ?? [];
            $rate = fn (int|string|null $n) => (int) round((int) $n * 100 / $total);
            $healthcare = $names[$row->website_id]->privacy()->healthcare;
            $match = collect(self::MATCH_KEYS)->mapWithKeys(fn ($key) => [$key => $rate($keys[$key] ?? 0)])->all();
            $sale = in_array($row->event_name, TrackingEvent::VALUE_EVENTS, true);

            return [
                'website' => $names[$row->website_id]->name, 'website_id' => $row->website_id, 'event' => $row->event_name, 'total' => $total,
                // Copies of an event that was already stored, usually browser plus server.
                'duplicates' => (int) $row->duplicates, 'duplicate_rate' => (int) round($row->duplicates * 100 / ($total + $row->duplicates)),
                'server_rate' => $rate($row->server), 'match' => $match, 'healthcare' => $healthcare,
                'issues' => array_values(array_filter([
                    $row->no_url ? ['missing_url', $rate($row->no_url)] : null,
                    $sale && $row->no_value ? ['missing_value', $rate($row->no_value)] : null,
                    $sale && $row->no_currency ? ['missing_currency', $rate($row->no_currency)] : null,
                    ! $healthcare && $match['client_user_agent'] < 90 ? ['missing_user_agent', 100 - $match['client_user_agent']] : null,
                    ! $healthcare && in_array($row->event_name, config('tracking.conversion_events'), true) && max($match['em'], $match['ph']) < 50 ? ['few_contacts', max($match['em'], $match['ph'])] : null,
                    $sale && ! (int) $row->server ? ['browser_only', 100] : null,
                ])),
            ];
        })->all();
    }
}

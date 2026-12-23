<?php

namespace App\Services\Analytics;

use App\Models\Website;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Purchase value against ad spend. Blended: nobody can tell from here which ad caused which sale. */
class RoasService
{
    public function __construct(private readonly AnalyticsAggregator $aggregator) {}

    /** @param array{from:string, to:string, website_id:?int} $filters @return array<string, mixed> */
    public function report(array $filters, string $currency): array
    {
        $this->aggregator->refresh($filters['from'], $filters['to'], $filters['website_id']);
        $converter = new CurrencyConverter($currency);
        $rows = fn (string $table) => DB::table($table)->whereBetween('date', [$filters['from'], $filters['to']])
            ->when($filters['website_id'], fn ($q, $id) => $q->where('website_id', $id))->get();

        $days = [];
        for ($day = Carbon::parse($filters['from']); $day->toDateString() <= $filters['to']; $day->addDay()) {
            $days[$day->toDateString()] = ['date' => $day->toDateString(), 'revenue' => 0.0, 'spend' => 0.0, 'orders' => 0];
        }
        $platforms = [];
        foreach ($rows('analytics_revenue') as $row) {
            $date = substr($row->date, 0, 10);
            $days[$date]['orders'] += (int) $row->orders;
            $days[$date]['revenue'] += $converter->convert((float) $row->amount, $row->currency, $date) ?? 0;
        }
        foreach ($rows('ad_spend') as $row) {
            $date = substr($row->date, 0, 10);
            $amount = $converter->convert((float) $row->amount, $row->currency, $date) ?? 0;
            $days[$date]['spend'] += $amount;
            $platforms[$row->platform] = ($platforms[$row->platform] ?? 0) + $amount;
        }
        arsort($platforms);
        $revenue = array_sum(array_column($days, 'revenue'));
        $spend = array_sum(array_column($days, 'spend'));
        $orders = array_sum(array_column($days, 'orders'));
        $missing = $converter->missing();

        return [
            'currency' => $currency,
            'revenue' => round($revenue, 2), 'spend' => round($spend, 2), 'orders' => $orders,
            // A ratio of incomplete totals would mislead, so there is none until every rate is known.
            'roas' => $spend > 0 && ! $missing ? round($revenue / $spend, 2) : null,
            'cost_per_order' => $orders && $spend > 0 && ! $missing ? round($spend / $orders, 2) : null,
            'days' => array_values(array_map(fn ($d) => [...$d, 'revenue' => round($d['revenue'], 2), 'spend' => round($d['spend'], 2)], $days)),
            'by_platform' => array_map(fn ($platform, $amount) => ['platform' => $platform, 'spend' => round($amount, 2)], array_keys($platforms), $platforms),
            'missing_rates' => $missing,
        ];
    }

    /** The currency to report in when none was chosen. */
    public function defaultCurrency(?int $websiteId): string
    {
        return Website::query()->when($websiteId, fn ($q) => $q->whereKey($websiteId))->groupBy('currency')->orderByRaw('count(*) desc')->value('currency') ?? 'USD';
    }
}

<?php

namespace App\Services\Analytics;

use App\Models\Website;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Read side of the dashboard. Every number comes from analytics_daily. */
class AnalyticsService
{
    private const SUMS = 'coalesce(sum(total),0) as total, coalesce(sum(delivered),0) as delivered, coalesce(sum(failed),0) as failed, coalesce(sum(pending),0) as pending, coalesce(sum(skipped),0) as skipped, coalesce(sum(conversions),0) as conversions';

    public function __construct(private readonly AnalyticsAggregator $aggregator) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{from:string, to:string, website_id:?int, platform:?string, event_name:?string}
     */
    public function filters(array $input): array
    {
        $website = isset($input['website_id']) ? Website::query()->find((int) $input['website_id']) : null;
        $today = $this->aggregator->today($website);

        return [
            'from' => $input['from'] ?? $today->copy()->subDays(6)->toDateString(),
            'to' => $input['to'] ?? $today->toDateString(),
            'website_id' => isset($input['website_id']) ? (int) $input['website_id'] : null,
            'platform' => $input['platform'] ?? null,
            'event_name' => $input['event_name'] ?? null,
        ];
    }

    /** @param array{from:string, to:string, website_id:?int, platform:?string, event_name:?string} $filters @return array<string, mixed> */
    public function report(array $filters): array
    {
        $days = (int) Carbon::parse($filters['from'])->diffInDays(Carbon::parse($filters['to'])) + 1;
        $previous = [
            ...$filters,
            'from' => Carbon::parse($filters['from'])->subDays($days)->toDateString(),
            'to' => Carbon::parse($filters['from'])->subDay()->toDateString(),
        ];
        $website = $filters['website_id'] ? Website::query()->find($filters['website_id']) : null;
        $this->aggregator->refresh($previous['from'], $filters['to'], $filters['website_id']);

        $totals = $this->row($this->query($filters)->selectRaw(self::SUMS)->first());
        $before = $this->row($this->query($previous)->selectRaw(self::SUMS)->first());
        $sources = $this->query($filters)->groupBy('source')->selectRaw('source, sum(total) as n')->pluck('n', 'source');
        $platforms = $this->query($filters, deliveries: true)->groupBy('platform')->selectRaw('platform, '.self::SUMS)->orderBy('platform')->get()
            ->map(fn ($r) => ['platform' => $r->platform, ...$this->row($r), 'rate' => $this->rate($r->delivered, $r->failed)])->all();
        $sent = array_sum(array_column($platforms, 'delivered'));
        $lost = array_sum(array_column($platforms, 'failed'));

        return [
            'kpis' => [
                ...$totals,
                'browser' => (int) ($sources['browser'] ?? 0),
                'server' => (int) ($sources['server'] ?? 0),
                'delivery_rate' => $this->rate($sent, $lost),
            ],
            'previous' => $before,
            'over_time' => $this->series($filters),
            'by_platform' => $platforms,
            'by_website' => $this->byWebsite($filters),
            'by_event' => $this->query($filters)->groupBy('event_name')->selectRaw('event_name as label, '.self::SUMS)
                ->orderByDesc('total')->orderBy('event_name')->limit(10)->get()->map(fn ($r) => ['label' => $r->label, ...$this->row($r)])->all(),
            'timezone' => $this->aggregator->timezone($website),
        ];
    }

    /** @param array{from:string, to:string, website_id:?int, platform:?string, event_name:?string} $filters */
    private function query(array $filters, bool $deliveries = false): Builder
    {
        return DB::table('analytics_daily')
            ->whereBetween('date', [$filters['from'], $filters['to']])
            ->when($filters['website_id'], fn ($q, $id) => $q->where('website_id', $id))
            ->when($filters['event_name'], fn ($q, $name) => $q->where('event_name', $name))
            // "" rows count events, the rest count deliveries. Never mix them.
            ->when($filters['platform'], fn ($q, $p) => $q->where('platform', $p), fn ($q) => $q->where('platform', $deliveries ? '!=' : '=', ''));
    }

    /** One point per day, including days without events. @param array<string, mixed> $filters @return list<array<string, mixed>> */
    private function series(array $filters): array
    {
        $rows = $this->query($filters)->groupBy('date')->selectRaw('date, '.self::SUMS)->get()->keyBy(fn ($r) => substr($r->date, 0, 10));
        $out = [];
        for ($day = Carbon::parse($filters['from']); $day->toDateString() <= $filters['to']; $day->addDay()) {
            $out[] = ['date' => $day->toDateString(), ...$this->row($rows[$day->toDateString()] ?? null)];
        }

        return $out;
    }

    /** @param array<string, mixed> $filters @return list<array<string, mixed>> */
    private function byWebsite(array $filters): array
    {
        $rows = $this->query($filters)->groupBy('website_id')->selectRaw('website_id, '.self::SUMS)->orderByDesc('total')->limit(10)->get();
        $names = Website::query()->whereIn('id', $rows->pluck('website_id'))->pluck('name', 'id');

        return $rows->map(fn ($r) => ['label' => $names[$r->website_id] ?? '—', 'website_id' => $r->website_id, ...$this->row($r)])->all();
    }

    /** @return array<string, int> */
    private function row(?object $row): array
    {
        $out = [];
        foreach (['total', 'delivered', 'failed', 'pending', 'skipped', 'conversions'] as $key) {
            $out[$key] = (int) ($row->{$key} ?? 0);
        }

        return $out;
    }

    private function rate(int|string $delivered, int|string $failed): ?float
    {
        $sum = (int) $delivered + (int) $failed;

        return $sum ? round((int) $delivered / $sum * 100, 1) : null;
    }
}

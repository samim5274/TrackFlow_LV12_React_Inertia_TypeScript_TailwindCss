<?php

namespace App\Http\Requests;

use App\Models\TrackingEvent;
use App\Models\Website;
use App\Services\Analytics\AnalyticsAggregator;
use App\Services\Tracking\ProviderRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EventFilterRequest extends FormRequest
{
    public const KEYS = ['search', 'website_id', 'platform', 'event_name', 'status', 'source', 'test', 'from', 'to', 'sort'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:128'],
            'website_id' => ['nullable', 'integer'],
            'platform' => ['nullable', Rule::in(ProviderRegistry::keys())],
            'event_name' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(TrackingEvent::STATUSES)],
            'source' => ['nullable', Rule::in(['browser', 'server'])],
            'test' => ['nullable', Rule::in(['only', 'hide'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'sort' => ['nullable', Rule::in(['received_at', '-received_at', 'event_name', '-event_name'])],
        ];
    }

    /** @return array<string, string> */
    public function filters(): array
    {
        return array_map(strval(...), [...array_fill_keys(self::KEYS, ''), ...array_filter($this->validated(), fn ($v) => $v !== null)]);
    }

    /** @return Builder<TrackingEvent> */
    public function events(): Builder
    {
        $f = $this->filters();
        $days = app(AnalyticsAggregator::class);
        $timezone = $days->timezone($f['website_id'] ? Website::query()->find($f['website_id']) : null);
        $sort = $f['sort'] ?: '-received_at';

        return TrackingEvent::query()
            ->when($f['website_id'], fn ($q, $v) => $q->where('website_id', $v))
            ->when($f['event_name'], fn ($q, $v) => $q->where('event_name', $v))
            ->when($f['status'], fn ($q, $v) => $q->where('processing_status', $v))
            ->when($f['source'], fn ($q, $v) => $q->where('source', $v))
            ->when($f['test'], fn ($q, $v) => $q->where('is_test', $v === 'only'))
            ->when($f['platform'], fn ($q, $v) => $q->whereHas('deliveries', fn ($d) => $d->where('provider', $v)))
            ->when($f['from'], fn ($q, $v) => $q->where('received_at', '>=', $days->bounds($v, $timezone)[0]))
            ->when($f['to'], fn ($q, $v) => $q->where('received_at', '<', $days->bounds($v, $timezone)[1]))
            // Prefix match, so the index on event names and IDs stays usable.
            ->when($f['search'], function ($q, $v) {
                $like = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $v).'%';
                $q->where(fn ($w) => $w->where('event_id', 'like', $like)->orWhere('event_name', 'like', $like)->orWhere('public_id', $v));
            })
            ->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc')->orderByDesc('id');
    }
}

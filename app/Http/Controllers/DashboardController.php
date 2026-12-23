<?php

namespace App\Http\Controllers;

use App\Http\Requests\AnalyticsFilterRequest;
use App\Http\Resources\EventRow;
use App\Models\Integration;
use App\Models\TrackingEvent;
use App\Models\Website;
use App\Services\Analytics\AnalyticsService;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(AnalyticsFilterRequest $request, AnalyticsService $analytics): Response
    {
        $filters = $analytics->filters(array_filter($request->validated()));

        return Inertia::render('Dashboard', [
            'filters' => $filters,
            'report' => $analytics->report($filters),
            'recentEvents' => TrackingEvent::with(['website:id,name', 'deliveries'])
                ->when($filters['website_id'], fn ($q, $id) => $q->where('website_id', $id))
                ->when($filters['event_name'], fn ($q, $name) => $q->where('event_name', $name))
                ->when($filters['platform'], fn ($q, $p) => $q->whereHas('deliveries', fn ($d) => $d->where('provider', $p)))
                ->latest('received_at')->limit(8)->get()->map(EventRow::make(...)),
            'setup' => [
                'websites' => Website::query()->count(),
                'integrations' => Integration::query()->count(),
                'events' => TrackingEvent::query()->exists(),
            ],
            'eventNames' => config('tracking.allowed_event_names'),
        ]);
    }
}

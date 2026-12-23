<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsFilterRequest;
use App\Services\Analytics\AnalyticsService;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    public function __invoke(AnalyticsFilterRequest $request, AnalyticsService $analytics): Response
    {
        $filters = $analytics->filters(array_filter($request->validated()));

        return Inertia::render('Analytics', [
            'filters' => $filters,
            'report' => $analytics->report($filters),
            'eventNames' => config('tracking.allowed_event_names'),
        ]);
    }
}

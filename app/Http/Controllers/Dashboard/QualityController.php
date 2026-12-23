<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Analytics\QualityService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class QualityController extends Controller
{
    public function __invoke(Request $request, QualityService $quality): Response
    {
        $websiteId = $request->validate(['website_id' => ['nullable', 'integer']])['website_id'] ?? null;

        return Inertia::render('Quality', ['filters' => ['website_id' => $websiteId], 'days' => QualityService::DAYS, 'rows' => $quality->report($websiteId ? (int) $websiteId : null)]);
    }
}

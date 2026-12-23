<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Website;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DocsController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('Docs', [
            'baseUrl' => rtrim((string) (config('tracking.public_url') ?: $request->getSchemeAndHttpHost().$request->getBaseUrl()), '/'),
            'sites' => Website::query()->orderBy('name')->get(['id', 'name', 'public_id', 'url']),
            'limits' => [
                'payload_kb' => config('tracking.max_payload_kb'), 'batch' => config('tracking.max_batch'),
                'browser_per_ip' => config('tracking.rate_limits.browser_per_ip'), 'server_per_key' => config('tracking.rate_limits.server_per_key'),
            ],
            'eventNames' => config('tracking.allowed_event_names'),
        ]);
    }
}

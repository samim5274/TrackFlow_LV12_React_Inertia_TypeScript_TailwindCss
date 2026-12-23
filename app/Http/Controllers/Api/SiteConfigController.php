<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Website;
use Illuminate\Http\JsonResponse;

/** Public settings for tracker.js. Contains nothing about integrations or credentials. */
class SiteConfigController extends Controller
{
    public function __invoke(string $publicId): JsonResponse
    {
        $website = Website::query()->where('public_id', $publicId)->where('is_active', true)->first();
        if (! $website) {
            return response()->json(['message' => 'Unknown website.'], 404);
        }

        $config = $website->trackingConfig();

        return response()->json([
            'auto' => [
                'page_view' => $config['auto_page_view'],
                'spa' => $config['spa_tracking'],
                'forms' => $config['auto_forms'],
                'clicks' => $config['auto_clicks'],
                'product_view' => $config['auto_product_view'],
            ],
            'cookies' => $config['cookies'],
            'consent_mode' => $config['consent_mode'],
            'meta_pixel_bridge' => $config['meta_pixel_bridge'],
            'disabled_events' => $config['disabled_events'],
            'attribution' => $website->attribution(),
            'currency' => $website->currency,
            'rules' => $website->rules()->where('is_enabled', true)->orderBy('priority')->orderBy('id')->limit(100)
                ->get(['id', 'trigger_type', 'selector', 'url_operator', 'url_value', 'event_name', 'parameters', 'value', 'currency', 'once_per_page']),
        ])->header('Cache-Control', 'public, max-age=60');
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Website;
use App\Services\Websites\RulePreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public settings for tracker.js. Contains nothing about integrations or credentials. */
class SiteConfigController extends Controller
{
    public function __invoke(Request $request, string $publicId): JsonResponse
    {
        $website = Website::query()->where('public_id', $publicId)->where('is_active', true)->first();
        if (! $website) {
            return response()->json(['message' => 'Unknown website.'], 404);
        }

        // Previews include rules that are still switched off. The SDK sends nothing while one is open.
        $preview = app(RulePreview::class)->accepts($website, (string) $request->query('preview'));
        $policy = $website->privacy();
        $config = $policy->config;
        $attribution = $website->attribution();
        if ($policy->healthcare) {
            $attribution = [...$attribution, 'capture_utm' => false, 'capture_click_ids' => (bool) $config['healthcare_click_ids']];
        }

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
            'attribution' => $attribution,
            ...array_filter(['privacy' => $policy->forSdk(), 'banner' => $this->banner($config['consent_banner'])]),
            'currency' => $website->currency,
            ...($preview ? ['preview' => true] : []),
            'rules' => $website->rules()->when(! $preview, fn ($q) => $q->where('is_enabled', true))->orderBy('priority')->orderBy('id')->limit(100)
                ->get(['id', ...($preview ? ['name'] : []), 'trigger_type', 'selector', 'url_operator', 'url_value', 'url_conditions', 'event_name', 'parameters', 'value', 'currency', 'once_per_page', 'stop_others']),
        ])->header('Cache-Control', $preview ? 'no-store' : 'public, max-age=60');
    }

    /** @param array<string, mixed> $banner @return array<string, mixed>|null */
    private function banner(array $banner): ?array
    {
        return ($banner['enabled'] ?? false)
            ? array_filter(['language' => $banner['language'] ?? 'auto', 'privacy_url' => $banner['privacy_url'] ?? null])
            : null;
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Website;
use App\Services\Tracking\IngestionService;
use App\Services\Websites\WebsiteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public browser endpoint. */
class CollectController extends Controller
{
    public function __invoke(Request $request, IngestionService $ingestion): JsonResponse
    {
        $body = json_decode($request->getContent(), true, 32);
        if (! is_array($body) || ! is_string($body['site_id'] ?? null)) {
            return response()->json(['message' => 'The request body is not valid.'], 400);
        }

        $website = Website::with('domains')->where('public_id', $body['site_id'])->where('is_active', true)->first();
        if (! $website) {
            return response()->json(['message' => 'Unknown website.'], 404);
        }

        $origin = $request->headers->get('Origin') ?: $request->headers->get('Referer');
        if (! $this->allowed($website, $origin)) {
            return response()->json(['message' => 'This domain is not allowed for the website.'], 403);
        }

        $events = $body['events'] ?? null;
        if (! is_array($events) || ! array_is_list($events) || $events === [] || count($events) > config('tracking.max_batch')) {
            return response()->json(['message' => 'Send between 1 and '.config('tracking.max_batch').' events.'], 422);
        }

        $results = [];
        foreach ($events as $event) {
            if (! is_array($event)) {
                $results[] = ['status' => 'invalid', 'reason' => 'validation_failed'];

                continue;
            }
            // The page being reported must belong to the website too.
            $url = $event['event_source_url'] ?? null;
            if (is_string($url) && ! $this->allowed($website, $url)) {
                $results[] = ['status' => 'invalid', 'reason' => 'url_not_allowed'];

                continue;
            }
            $results[] = $ingestion->ingest($website, $event, 'browser', $request)->toArray();
        }

        $statuses = array_column($results, 'status');

        return response()->json([
            'accepted' => count(array_keys($statuses, 'accepted', true)),
            'results' => $results,
        ], array_diff($statuses, ['invalid']) === [] ? 422 : 202);
    }

    private function allowed(Website $website, ?string $url): bool
    {
        $host = $url ? WebsiteService::host($url) : null;
        if (! $host) {
            return false;
        }
        $verifiedOnly = $website->trackingConfig()['require_verified_domain'];

        return $website->domains->contains(fn ($d) => (! $verifiedOnly || $d->verified_at) && $d->matches($host));
    }
}

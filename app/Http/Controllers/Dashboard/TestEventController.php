<?php

namespace App\Http\Controllers\Dashboard;

use App\DTO\MappedEvent;
use App\Http\Controllers\Controller;
use App\Http\Resources\EventRow;
use App\Models\TrackingEvent;
use App\Models\TrackingPixel;
use App\Models\Website;
use App\Services\AuditLogger;
use App\Services\Tracking\EventActions;
use App\Services\Tracking\IngestionService;
use App\Services\Tracking\MappingResolver;
use App\Services\Tracking\ProviderRegistry;
use App\Support\SensitiveData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TestEventController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('TestEvents', [
            'eventNames' => config('tracking.allowed_event_names'),
            'websites' => Website::with(['pixels.integration:id,platform,name'])->orderBy('name')->get()->map(fn (Website $w) => [
                'id' => $w->id, 'name' => $w->name, 'url' => $w->url, 'currency' => $w->currency,
                'pixels' => $w->pixels->map(fn (TrackingPixel $p) => [
                    'id' => $p->id, 'name' => $p->name, 'external_id' => $p->external_id, 'platform' => $p->integration->platform,
                    'ready' => $p->test_event_code !== null || in_array($p->integration->platform, ['google_ads', 'webhook'], true),
                ]),
            ]),
            'recent' => TrackingEvent::with(['website:id,name', 'deliveries'])->where('is_test', true)->latest('id')->limit(15)->get()->map(EventRow::make(...)),
        ]);
    }

    /** Builds the payload without sending or storing anything. */
    public function preview(Request $request, MappingResolver $mapping, ProviderRegistry $registry): JsonResponse
    {
        [$website, $pixel, $data] = $this->input($request);
        $event = new TrackingEvent([
            'event_id' => 'preview', 'event_name' => $data['event_name'], 'event_time' => now(), 'action_source' => 'website', 'source' => 'server',
            'event_source_url' => $data['event_source_url'] ?? $website->url, 'is_test' => true, 'consent' => ['marketing' => true],
            'user_data' => array_filter(['em' => $data['email'] ?? null, 'gclid' => $data['gclid'] ?? null, 'client_ip_address' => '203.0.113.10', 'client_user_agent' => 'TrackFlow test event']),
            'custom_data' => array_filter(['value' => isset($data['value']) ? (float) $data['value'] : null, 'currency' => $data['currency'] ?? $website->currency], fn ($v) => $v !== null),
        ]);
        $mapped = $mapping->resolve($event, $pixel, $website->load('mappings.parameters'));
        if (! $mapped instanceof MappedEvent) {
            return response()->json(['ready' => false, 'reason' => $mapped, 'payload' => null]);
        }
        $adapter = $registry->for($pixel->integration->platform);
        $reason = $adapter->skipReason($mapped, $pixel);

        return response()->json([
            'ready' => $reason === null,
            'reason' => $reason,
            'payload' => SensitiveData::maskPayload(json_decode((string) json_encode($adapter->payload($mapped, $pixel)), true)),
        ]);
    }

    public function store(Request $request, EventActions $actions, AuditLogger $audit): JsonResponse
    {
        [$website, $pixel, $data] = $this->input($request);
        $event = $actions->sendTest($website, $pixel, $data);
        $audit->log('test_event.sent', $pixel, ['event' => $event->event_name], $website->id);

        return response()->json(EventRow::detail($event));
    }

    /** @return array{0:Website, 1:TrackingPixel, 2:array<string, mixed>} */
    private function input(Request $request): array
    {
        $data = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'pixel_id' => ['required', 'integer'],
            'event_name' => ['required', 'string', 'regex:'.IngestionService::NAME_PATTERN],
            'event_source_url' => ['nullable', 'url:http,https', 'max:2048'],
            'email' => ['nullable', 'email', 'max:255'],
            'gclid' => ['nullable', 'string', 'max:500'],
            'value' => ['nullable', 'required_if:event_name,Purchase', 'numeric', 'min:0'],
            'currency' => ['nullable', 'regex:/^[A-Z]{3}$/'],
        ]);
        $website = Website::findOrFail($data['website_id']);
        // A test can only reach a pixel assigned to the chosen website.
        $pixel = $website->pixels()->with('integration.credentials')->find($data['pixel_id'])
            ?? throw ValidationException::withMessages(['pixel_id' => __('Choose a pixel assigned to this website.')]);

        return [$website, $pixel, $data];
    }
}

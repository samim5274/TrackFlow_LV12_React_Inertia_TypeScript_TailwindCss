<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\PixelRequest;
use App\Models\Integration;
use App\Models\TrackingPixel;
use App\Services\AuditLogger;
use App\Services\Tracking\IntegrationService;
use App\Services\Tracking\ProviderRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PixelController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(ProviderRegistry $registry): Response
    {
        return Inertia::render('Pixels/Index', [
            'platforms' => $registry->catalog(),
            'integrations' => Integration::query()->orderBy('name')->get(['id', 'name', 'platform']),
            'pixels' => TrackingPixel::with(['integration.credentials', 'websites:id,name'])->orderBy('name')->get()->map(fn (TrackingPixel $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'external_id' => $p->external_id,
                'platform' => $p->integration->platform,
                'integration' => $p->integration->name,
                'integration_id' => $p->integration_id,
                'integration_active' => $p->integration->is_active,
                'credentials' => $p->integration->credentials->map(fn ($c) => ['key' => $c->key, 'masked' => '••••'.$c->last_four])->values(),
                'mode' => $p->mode,
                'has_test_code' => (bool) $p->test_event_code,
                'is_active' => $p->is_active,
                'settings' => $p->settings ?? [],
                'last_event_at' => $p->last_event_at?->toIso8601String(),
                'websites' => $p->websites->map(fn ($w) => ['id' => $w->id, 'name' => $w->name]),
            ]),
        ]);
    }

    public function store(PixelRequest $request): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($data) {
            $pixel = TrackingPixel::create([...collect($data)->except(['website_ids', 'clear_test_event_code'])->all(), 'is_active' => $data['is_active'] ?? true]);
            $pixel->websites()->sync($data['website_ids'] ?? []);
            $this->audit->log('pixel.created', $pixel, ['websites' => $data['website_ids'] ?? []]);
        });
        $this->toast('Pixel added.');

        return back();
    }

    public function update(PixelRequest $request, TrackingPixel $pixel): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($data, $pixel) {
            $fields = collect($data)->except(['website_ids', 'clear_test_event_code', 'test_event_code'])->all();
            if (! empty($data['clear_test_event_code'])) {
                $fields['test_event_code'] = null;
            } elseif (! empty($data['test_event_code'])) {
                $fields['test_event_code'] = $data['test_event_code'];
            }
            $pixel->fill($fields);
            $changed = array_keys($pixel->getDirty());
            $pixel->save();
            $pixel->websites()->sync($data['website_ids'] ?? []);
            $this->audit->log('pixel.updated', $pixel, ['fields' => $changed, 'websites' => $data['website_ids'] ?? []]);
        });
        $this->toast('Pixel saved.');

        return back();
    }

    public function destroy(TrackingPixel $pixel): RedirectResponse
    {
        $this->audit->log('pixel.deleted', $pixel);
        $pixel->delete();
        $this->toast('Pixel deleted. Its delivery history is kept.');

        return back();
    }

    public function toggle(TrackingPixel $pixel): RedirectResponse
    {
        $pixel->update(['is_active' => ! $pixel->is_active]);
        $this->audit->log($pixel->is_active ? 'pixel.enabled' : 'pixel.disabled', $pixel);
        $this->toast($pixel->is_active ? 'Pixel enabled.' : 'Pixel disabled.');

        return back();
    }

    public function test(TrackingPixel $pixel, IntegrationService $integrations): RedirectResponse
    {
        $result = $integrations->test($pixel->integration, $pixel);
        $this->toast($result->message, ['ok' => 'success', 'warning' => 'warning', 'failed' => 'error'][$result->status]);

        return back();
    }
}

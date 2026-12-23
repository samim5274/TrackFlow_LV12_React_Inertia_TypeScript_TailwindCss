<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\IntegrationRequest;
use App\Models\EventDelivery;
use App\Models\Integration;
use App\Services\AuditLogger;
use App\Services\Tracking\IntegrationService;
use App\Services\Tracking\ProviderRegistry;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class IntegrationController extends Controller
{
    public function __construct(private readonly IntegrationService $integrations, private readonly AuditLogger $audit) {}

    public function index(ProviderRegistry $registry): Response
    {
        $list = Integration::with(['credentials', 'pixels.websites:id,name'])->orderBy('platform')->orderBy('name')->get();
        $errors = EventDelivery::query()->whereNotNull('integration_id')->whereIn('status', ['failed', 'retrying'])
            ->latest('last_attempt_at')->limit(200)->get(['id', 'integration_id', 'error_code', 'last_error', 'http_status', 'last_attempt_at'])
            ->groupBy('integration_id');

        return Inertia::render('Integrations/Index', [
            'platforms' => $registry->catalog(),
            'integrations' => $list->map(fn (Integration $i) => [
                'id' => $i->id,
                'name' => $i->name,
                'platform' => $i->platform,
                'api_version' => $i->api_version,
                'settings' => (object) ($i->settings ?? []),
                'is_active' => $i->is_active,
                // Only the last four characters ever leave the server.
                'credentials' => $i->credentials->mapWithKeys(fn ($c) => [$c->key => [
                    'masked' => '••••••••'.$c->last_four,
                    'rotated_at' => ($c->rotated_at ?? $c->created_at)?->toIso8601String(),
                ]]),
                'pixels_count' => $i->pixels->count(),
                'websites' => $i->pixels->flatMap->websites->unique('id')->pluck('name')->values(),
                'last_connection_status' => $i->last_connection_status,
                'last_connection_message' => $i->last_connection_message,
                'last_connection_at' => $i->last_connection_at?->toIso8601String(),
                'last_success_at' => $i->last_success_at?->toIso8601String(),
                'last_error_at' => $i->last_error_at?->toIso8601String(),
                'errors' => ($errors[$i->id] ?? collect())->take(10)->map(fn ($d) => [
                    'id' => $d->id, 'code' => $d->error_code, 'message' => $d->last_error, 'http_status' => $d->http_status,
                    'at' => $d->last_attempt_at?->toIso8601String(),
                ])->values(),
            ]),
        ]);
    }

    public function store(IntegrationRequest $request): RedirectResponse
    {
        $this->integrations->create($request->validated());
        $this->toast('Integration added. Next, add a pixel to it.');

        return back();
    }

    public function update(IntegrationRequest $request, Integration $integration): RedirectResponse
    {
        $this->integrations->update($integration, $request->validated());
        $this->toast('Integration saved.');

        return back();
    }

    public function destroy(Integration $integration): RedirectResponse
    {
        $this->audit->log('integration.deleted', $integration, ['platform' => $integration->platform]);
        $integration->delete();
        $this->toast('Integration, its credentials and its pixels deleted.');

        return back();
    }

    public function toggle(Integration $integration): RedirectResponse
    {
        $integration->update(['is_active' => ! $integration->is_active]);
        $this->audit->log($integration->is_active ? 'integration.enabled' : 'integration.disabled', $integration);
        $this->toast($integration->is_active ? 'Integration enabled.' : 'Integration disabled.');

        return back();
    }

    public function test(Integration $integration): RedirectResponse
    {
        $result = $this->integrations->test($integration);
        $this->toast($result->message, ['ok' => 'success', 'warning' => 'warning', 'failed' => 'error'][$result->status]);

        return back();
    }
}

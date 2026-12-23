<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\WebsiteRequest;
use App\Http\Resources\EventRow;
use App\Models\TrackingPixel;
use App\Models\Website;
use App\Services\Analytics\AnalyticsService;
use App\Services\AuditLogger;
use App\Services\Tracking\IngestionService;
use App\Services\Websites\DomainVerifier;
use App\Services\Websites\WebsiteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WebsiteController extends Controller
{
    public function __construct(private readonly WebsiteService $websites, private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $input = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
            'sort' => ['nullable', 'in:name,-name,-last_event_at,-created_at'],
        ]);
        $sort = $input['sort'] ?? 'name';

        return Inertia::render('Websites/Index', [
            'filters' => ['search' => $input['search'] ?? '', 'status' => $input['status'] ?? '', 'sort' => $sort],
            'websites' => Website::query()
                ->withCount(['pixels', 'domains', 'events as events_today' => fn ($q) => $q->where('received_at', '>=', now()->subDay())])
                ->when($input['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->whereLike('name', "%{$s}%")->orWhereLike('domain', "%{$s}%")))
                ->when($input['status'] ?? null, fn ($q, $s) => $q->where('is_active', $s === 'active'))
                ->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc')
                ->paginate(12)->withQueryString()
                ->through(fn (Website $w) => [
                    'id' => $w->id, 'name' => $w->name, 'domain' => $w->domain, 'is_active' => $w->is_active,
                    'pixels_count' => $w->pixels_count, 'events_today' => $w->events_today,
                    'last_event_at' => $w->last_event_at?->toIso8601String(),
                ]),
            'defaults' => $this->defaults(),
        ]);
    }

    public function store(WebsiteRequest $request): RedirectResponse
    {
        [$website, $secret] = $this->websites->create($request->validated());
        $this->toast('Website created.');
        $this->reveal('Website secret key', $secret);

        return redirect()->route('websites.show', $website);
    }

    public function show(Request $request, Website $website, AnalyticsService $analytics): Response
    {
        $website->load(['domains', 'apiKeys' => fn ($q) => $q->latest(), 'pixels.integration:id,name,platform']);
        $base = rtrim((string) (config('tracking.public_url') ?: $request->getSchemeAndHttpHost().$request->getBaseUrl()), '/');

        return Inertia::render('Websites/Show', [
            'website' => [
                'id' => $website->id,
                'public_id' => $website->public_id,
                'secret_last_four' => $website->secret_last_four,
                'secret_rotated_at' => $website->secret_rotated_at?->toIso8601String(),
                'name' => $website->name,
                'url' => $website->url,
                'domain' => $website->domain,
                'description' => $website->description,
                'timezone' => $website->timezone,
                'currency' => $website->currency,
                'is_active' => $website->is_active,
                'last_event_at' => $website->last_event_at?->toIso8601String(),
                'attribution_settings' => $website->attribution(),
                'retention_settings' => $website->retention(),
                'tracking_config' => $website->trackingConfig(),
                'domains' => $website->domains->map(fn ($d) => [
                    'id' => $d->id, 'host' => $d->host, 'include_subdomains' => $d->include_subdomains, 'is_primary' => $d->is_primary,
                    'verification_token' => $d->verification_token, 'verified_at' => $d->verified_at?->toIso8601String(),
                    'verification_method' => $d->verification_method, 'last_error' => $d->last_error,
                ]),
                'api_keys' => $website->apiKeys->map(fn ($k) => [
                    'id' => $k->id, 'name' => $k->name, 'last_four' => $k->last_four, 'abilities' => $k->abilities,
                    'last_used_at' => $k->last_used_at?->toIso8601String(), 'expires_at' => $k->expires_at?->toIso8601String(),
                    'usable' => $k->isUsable(),
                ]),
                'pixels' => $website->pixels->map(fn (TrackingPixel $p) => [
                    'id' => $p->id, 'name' => $p->name, 'external_id' => $p->external_id, 'mode' => $p->mode, 'is_active' => $p->is_active,
                    'platform' => $p->integration->platform, 'integration' => $p->integration->name,
                ]),
            ],
            'snippet' => '<script src="'.e($base).'/tracker.js" data-site-id="'.e($website->public_id).'" async></script>',
            'verificationFile' => DomainVerifier::FILE,
            'report' => $analytics->report($analytics->filters(['website_id' => $website->id])),
            'recentEvents' => $website->events()->with(['website:id,name', 'deliveries'])->latest('received_at')->limit(10)->get()->map(EventRow::make(...)),
        ]);
    }

    public function update(WebsiteRequest $request, Website $website): RedirectResponse
    {
        $this->websites->update($website, $request->validated());
        $this->toast('Website saved.');

        return back();
    }

    public function destroy(Request $request, Website $website): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'in:'.str_replace(',', '\,', $website->domain)]], ['confirm.in' => __('The domain does not match.')]);
        $this->audit->log('website.deleted', $website);
        $website->delete();
        $this->toast('Website and all of its data deleted.');

        return redirect()->route('websites.index');
    }

    public function toggle(Website $website): RedirectResponse
    {
        $website->update(['is_active' => ! $website->is_active]);
        $this->audit->log($website->is_active ? 'website.activated' : 'website.deactivated', $website, websiteId: $website->id);
        $this->toast($website->is_active ? 'Website activated.' : 'Website deactivated. New events are refused.');

        return back();
    }

    public function regeneratePublicId(Website $website): RedirectResponse
    {
        $this->websites->regeneratePublicId($website);
        $this->toast('New public ID created. Update the snippet on your website.');

        return back();
    }

    public function regenerateSecret(Website $website): RedirectResponse
    {
        $this->reveal('New website secret key', $this->websites->regenerateSecret($website));
        $this->toast('Secret key replaced. The old key no longer works.');

        return back();
    }

    public function toggleEvent(Request $request, Website $website): RedirectResponse
    {
        $name = $request->validate(['event_name' => ['required', 'string', 'regex:'.IngestionService::NAME_PATTERN]])['event_name'];
        $config = $website->trackingConfig();
        $disabled = in_array($name, $config['disabled_events'], true);
        $config['disabled_events'] = $disabled
            ? array_values(array_diff($config['disabled_events'], [$name]))
            : [...$config['disabled_events'], $name];
        $website->update(['tracking_config' => $config]);
        $this->audit->log($disabled ? 'event.enabled' : 'event.disabled', $website, ['event' => $name], $website->id);
        $this->toast($disabled ? __(':event is collected again.', ['event' => $name]) : __(':event is no longer collected.', ['event' => $name]));

        return back();
    }

    /** @return array<string, mixed> */
    private function defaults(): array
    {
        return [
            'timezone' => Website::query()->latest('id')->value('timezone') ?? 'UTC',
            'currency' => Website::query()->latest('id')->value('currency') ?? 'USD',
        ];
    }
}

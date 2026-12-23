<?php

namespace App\Http\Controllers\Dashboard;

use App\DTO\MappedEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\MappingRequest;
use App\Models\EventMapping;
use App\Models\EventParameter;
use App\Models\Integration;
use App\Models\TrackingEvent;
use App\Models\TrackingPixel;
use App\Models\Website;
use App\Services\AuditLogger;
use App\Services\Tracking\MappingResolver;
use App\Services\Tracking\ProviderRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class MappingController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request, ProviderRegistry $registry): Response
    {
        $filters = $request->validate(['website_id' => ['nullable', 'integer'], 'platform' => ['nullable', 'string', 'max:32']]);

        return Inertia::render('Mappings', [
            'filters' => ['website_id' => $filters['website_id'] ?? null, 'platform' => $filters['platform'] ?? null],
            'platforms' => $registry->catalog(),
            'eventNames' => config('tracking.allowed_event_names'),
            // What each platform receives when no mapping exists.
            'defaults' => collect(ProviderRegistry::keys())->mapWithKeys(fn ($key) => [$key => collect(config('tracking.allowed_event_names'))
                ->mapWithKeys(fn ($name) => [$name => $registry->for($key)->defaultEventName($name)])]),
            'pixels' => TrackingPixel::with(['integration:id,platform', 'websites:id'])->get()->map(fn (TrackingPixel $p) => [
                'id' => $p->id, 'name' => $p->name, 'platform' => $p->integration->platform, 'website_ids' => $p->websites->pluck('id'),
            ]),
            'mappings' => EventMapping::with(['website:id,name', 'pixel:id,name', 'parameters'])
                ->when($filters['website_id'] ?? null, fn ($q, $id) => $q->where('website_id', $id))
                ->when($filters['platform'] ?? null, fn ($q, $p) => $q->where('platform', $p))
                ->orderBy('website_id')->orderBy('platform')->orderBy('source_event')->orderBy('priority')
                ->paginate(30)->withQueryString()->through(fn (EventMapping $m) => [
                    'id' => $m->id, 'website_id' => $m->website_id, 'website' => $m->website->name, 'platform' => $m->platform,
                    'tracking_pixel_id' => $m->tracking_pixel_id, 'pixel' => $m->pixel?->name,
                    'source_event' => $m->source_event, 'target_event' => $m->target_event,
                    'conditions' => $m->conditions ?? [], 'is_enabled' => $m->is_enabled, 'priority' => $m->priority,
                    'parameters' => $m->parameters->map->only(['target_key', 'source_type', 'source_value']),
                ]),
        ]);
    }

    public function store(MappingRequest $request): RedirectResponse
    {
        $this->save(new EventMapping, $request->validated(), 'mapping.created');
        $this->toast('Mapping added.');

        return back();
    }

    public function update(MappingRequest $request, EventMapping $mapping): RedirectResponse
    {
        $this->save($mapping, $request->validated(), 'mapping.updated');
        $this->toast('Mapping saved.');

        return back();
    }

    public function destroy(EventMapping $mapping): RedirectResponse
    {
        $this->audit->log('mapping.deleted', $mapping, ['event' => $mapping->source_event, 'platform' => $mapping->platform], $mapping->website_id);
        $mapping->delete();
        $this->toast('Mapping deleted.');

        return back();
    }

    /** Runs an unsaved mapping against a sample event. */
    public function preview(MappingRequest $request, MappingResolver $resolver): JsonResponse
    {
        $data = $request->validated();
        $sample = $request->validate(['sample' => ['nullable', 'array'], 'sample.custom_data' => ['nullable', 'array', 'max:50'], 'sample.event_source_url' => ['nullable', 'string', 'max:2048']])['sample'] ?? [];
        $website = Website::findOrFail($data['website_id']);

        $mapping = new EventMapping(['is_enabled' => true, 'priority' => 1, ...$data, 'tracking_pixel_id' => null]);
        $mapping->id = 0;
        $mapping->setRelation('parameters', collect($data['parameters'] ?? [])->map(fn ($p) => new EventParameter($p)));
        $website->setRelation('mappings', collect([$mapping]));
        $pixel = new TrackingPixel;
        $pixel->id = 0;
        $pixel->setRelation('integration', new Integration(['platform' => $data['platform']]));

        $event = new TrackingEvent([
            'event_id' => 'preview', 'event_name' => $data['source_event'], 'event_time' => now(), 'source' => 'browser', 'action_source' => 'website',
            'event_source_url' => $sample['event_source_url'] ?? $website->url, 'custom_data' => $sample['custom_data'] ?? [], 'user_data' => [],
        ]);
        $result = $resolver->resolve($event, $pixel, $website);

        return response()->json($result instanceof MappedEvent
            ? ['sent' => true, 'event_name' => $result->name, 'custom_data' => (object) $result->customData]
            : ['sent' => false, 'reason' => $result]);
    }

    /** @param array<string, mixed> $data */
    private function save(EventMapping $mapping, array $data, string $action): void
    {
        DB::transaction(function () use ($mapping, $data, $action) {
            $mapping->fill(collect($data)->except('parameters')->all())->save();
            $mapping->parameters()->delete();
            foreach (array_values($data['parameters'] ?? []) as $i => $parameter) {
                $mapping->parameters()->create([...$parameter, 'position' => $i]);
            }
            $this->audit->log($action, $mapping, ['event' => $mapping->source_event, 'platform' => $mapping->platform], $mapping->website_id);
        });
    }
}

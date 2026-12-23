<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\RuleRequest;
use App\Models\TrackingRule;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RuleController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $websiteId = $request->validate(['website_id' => ['nullable', 'integer']])['website_id'] ?? null;

        return Inertia::render('Rules', [
            'filters' => ['website_id' => $websiteId],
            'eventNames' => config('tracking.allowed_event_names'),
            'rules' => TrackingRule::with('website:id,name')
                ->when($websiteId, fn ($q, $id) => $q->where('website_id', $id))
                ->orderBy('website_id')->orderBy('priority')->orderBy('id')->paginate(30)->withQueryString()
                ->through(fn (TrackingRule $r) => [
                    ...$r->only(['id', 'website_id', 'name', 'trigger_type', 'selector', 'url_operator', 'url_value', 'event_name', 'value', 'currency', 'once_per_page', 'is_enabled', 'priority']),
                    'parameters' => $r->parameters ?? [],
                    'website' => $r->website->name,
                ]),
        ]);
    }

    public function store(RuleRequest $request): RedirectResponse
    {
        $rule = TrackingRule::create($request->validated());
        $this->audit->log('rule.created', $rule, ['event' => $rule->event_name], $rule->website_id);
        $this->toast('Rule added. It goes live within a minute.');

        return back();
    }

    public function update(RuleRequest $request, TrackingRule $rule): RedirectResponse
    {
        $rule->update($request->validated());
        $this->audit->log('rule.updated', $rule, ['event' => $rule->event_name], $rule->website_id);
        $this->toast('Rule saved. It goes live within a minute.');

        return back();
    }

    public function destroy(TrackingRule $rule): RedirectResponse
    {
        $this->audit->log('rule.deleted', $rule, ['event' => $rule->event_name], $rule->website_id);
        $rule->delete();
        $this->toast('Rule deleted.');

        return back();
    }
}

<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\EventFilterRequest;
use App\Http\Resources\EventRow;
use App\Models\TrackingEvent;
use App\Models\Website;
use App\Services\Analytics\AnalyticsAggregator;
use App\Services\AuditLogger;
use App\Services\RetentionService;
use App\Services\Tracking\EventActions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EventController extends Controller
{
    /** Which events each website sends, and whether they are collected. */
    public function manager(Request $request, AnalyticsAggregator $aggregator): Response
    {
        $websiteId = $request->validate(['website_id' => ['nullable', 'integer']])['website_id'] ?? null;
        $to = $aggregator->today()->toDateString();
        $from = $aggregator->today()->subDays(29)->toDateString();
        $aggregator->refresh($from, $to, $websiteId ? (int) $websiteId : null);

        $rows = DB::table('analytics_daily')->where('platform', '')->whereBetween('date', [$from, $to])
            ->when($websiteId, fn ($q, $id) => $q->where('website_id', $id))
            ->groupBy('website_id', 'event_name')
            ->selectRaw("website_id, event_name, sum(total) as total, sum(delivered) as delivered, sum(failed) as failed,
                sum(case when source = 'browser' then total else 0 end) as browser, sum(case when source = 'server' then total else 0 end) as server")
            ->orderByDesc('total')->get();
        $lastSeen = TrackingEvent::query()->where('is_test', false)->groupBy('website_id', 'event_name')
            ->selectRaw('website_id, event_name, max(received_at) as seen')->toBase()->get()
            ->mapWithKeys(fn ($r) => [$r->website_id.'|'.strtolower($r->event_name) => $r->seen]);
        $websites = Website::query()->when($websiteId, fn ($q, $id) => $q->whereKey($id))->get()->keyBy('id');

        $events = $rows->filter(fn ($r) => isset($websites[$r->website_id]))->map(fn ($r) => [
            'website_id' => $r->website_id, 'website' => $websites[$r->website_id]->name, 'event_name' => $r->event_name,
            'total' => (int) $r->total, 'delivered' => (int) $r->delivered, 'failed' => (int) $r->failed,
            'browser' => (int) $r->browser, 'server' => (int) $r->server,
            'last_seen' => isset($lastSeen[$k = $r->website_id.'|'.strtolower($r->event_name)]) ? str_replace(' ', 'T', substr($lastSeen[$k], 0, 19)).'Z' : null,
            'enabled' => ! in_array($r->event_name, $websites[$r->website_id]->trackingConfig()['disabled_events'], true),
        ])->values();

        // Disabled events stay listed even with no recent traffic.
        foreach ($websites as $website) {
            foreach ($website->trackingConfig()['disabled_events'] as $name) {
                if (! $events->contains(fn ($e) => $e['website_id'] === $website->id && $e['event_name'] === $name)) {
                    $events->push(['website_id' => $website->id, 'website' => $website->name, 'event_name' => $name, 'total' => 0, 'delivered' => 0, 'failed' => 0, 'browser' => 0, 'server' => 0, 'last_seen' => null, 'enabled' => false]);
                }
            }
        }

        return Inertia::render('Events/Manager', ['events' => $events, 'websiteId' => $websiteId, 'standardEvents' => config('tracking.allowed_event_names')]);
    }

    public function index(EventFilterRequest $request): Response
    {
        return Inertia::render('Events/Logs', [
            'filters' => $request->filters(),
            'eventNames' => config('tracking.allowed_event_names'),
            // No total count: it is slow on large tables.
            'events' => $request->events()->with(['website:id,name', 'deliveries'])->simplePaginate(25)->withQueryString()->through(EventRow::make(...)),
        ]);
    }

    public function show(TrackingEvent $event): JsonResponse
    {
        return response()->json(EventRow::detail($event));
    }

    public function export(EventFilterRequest $request, AuditLogger $audit): StreamedResponse
    {
        $audit->log('events.exported', changes: ['filters' => array_filter($request->filters())]);
        $query = $request->events()->with(['website:id,name', 'deliveries']);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Event ID', 'Event name', 'Website', 'Source', 'Status', 'Event time', 'Received at', 'Duration (ms)', 'Platform', 'Delivery status', 'HTTP status', 'Attempts', 'Error', 'Test'], escape: '');
            foreach ($query->lazy(500)->take(100000) as $event) {
                foreach ($event->deliveries->isEmpty() ? [null] : $event->deliveries as $d) {
                    fputcsv($out, array_map($this->cell(...), [
                        $event->event_id, $event->event_name, $event->website?->name, $event->source, $event->processing_status,
                        $event->event_time?->toIso8601String(), $event->received_at?->toIso8601String(), $event->durationMs(),
                        $d?->provider, $d?->status, $d?->http_status, $d?->attempts, $d?->last_error, $event->is_test ? 'yes' : 'no',
                    ]), escape: '');
                }
            }
            fclose($out);
        }, 'trackflow-events-'.now()->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function retry(TrackingEvent $event, EventActions $actions): RedirectResponse
    {
        $count = $actions->retry($event);
        $this->toast($count ? __('Retrying :count deliveries.', ['count' => $count]) : 'Nothing to retry.', $count ? 'success' : 'warning');

        return back();
    }

    public function replay(TrackingEvent $event, EventActions $actions, AuditLogger $audit): RedirectResponse
    {
        $ok = $actions->replay($event->load('website'));
        if ($ok) {
            $audit->log('event.replayed', $event, ['event_id' => $event->event_id], $event->website_id);
        }
        $this->toast($ok ? 'Event queued again for every destination.' : 'This event is still being processed.', $ok ? 'success' : 'warning');

        return back();
    }

    public function destroy(TrackingEvent $event, AuditLogger $audit): RedirectResponse
    {
        $audit->log('event.deleted', $event, ['event_id' => $event->event_id], $event->website_id);
        $event->delete();
        $this->toast('Event deleted.');

        return back();
    }

    public function prune(RetentionService $retention, AuditLogger $audit): RedirectResponse
    {
        $r = $retention->prune();
        $audit->log('retention.applied', changes: $r);
        $this->toast(__('Retention applied: :events events and :logs log lines deleted, identities erased on :identities events.', $r));

        return back();
    }

    /** Stops spreadsheet programs from running a cell as a formula. */
    private function cell(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && str_contains("=+-@\t\r", $value[0]) && ! is_numeric($value) ? "'".$value : $value;
    }
}

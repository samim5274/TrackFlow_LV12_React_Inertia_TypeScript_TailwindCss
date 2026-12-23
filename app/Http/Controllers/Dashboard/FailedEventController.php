<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\FailedEventRecord;
use App\Services\AuditLogger;
use App\Services\Tracking\EventActions;
use App\Services\Tracking\ProviderRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FailedEventController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'website_id' => ['nullable', 'integer'],
            'platform' => ['nullable', Rule::in(ProviderRegistry::keys())],
            'state' => ['nullable', Rule::in(['open', 'resolved'])],
        ]);
        $state = $filters['state'] ?? 'open';
        $query = fn (): Builder => FailedEventRecord::query()
            ->when($state === 'open', fn ($q) => $q->whereNull('resolved_at'), fn ($q) => $q->whereNotNull('resolved_at'))
            ->when($filters['website_id'] ?? null, fn ($q, $id) => $q->where('website_id', $id))
            ->when($filters['platform'] ?? null, fn ($q, $p) => $q->where('provider', $p));

        return Inertia::render('Failed', [
            'filters' => ['website_id' => $filters['website_id'] ?? null, 'platform' => $filters['platform'] ?? null, 'state' => $state],
            'summary' => $query()->toBase()->groupBy('provider', 'error_code')->selectRaw('provider, error_code, count(*) as total, max(error_message) as message')
                ->orderByDesc('total')->limit(6)->get(),
            'failures' => $query()->with(['website:id,name', 'event:id,public_id,event_name,event_id'])->latest('failed_at')->paginate(25)->withQueryString()
                ->through(fn (FailedEventRecord $f) => [
                    'id' => $f->id, 'website' => $f->website->name, 'platform' => $f->provider, 'error_code' => $f->error_code,
                    'error' => $f->error_message, 'is_retryable' => $f->is_retryable, 'attempts' => $f->attempts,
                    'failed_at' => $f->failed_at->toIso8601String(), 'resolution' => $f->resolution,
                    'event' => ['id' => $f->event->public_id, 'name' => $f->event->event_name, 'event_id' => $f->event->event_id],
                ]),
        ]);
    }

    public function retry(Request $request, EventActions $actions, AuditLogger $audit): RedirectResponse
    {
        $ids = $this->ids($request);
        $count = $actions->retryDeliveries(FailedEventRecord::query()->whereIn('id', $ids)->whereNull('resolved_at')->pluck('event_delivery_id')->all());
        $audit->log('failures.retried', changes: ['count' => $count]);
        $this->toast($count ? __('Retrying :count deliveries.', ['count' => $count]) : 'Nothing to retry.', $count ? 'success' : 'warning');

        return back();
    }

    public function dismiss(Request $request, AuditLogger $audit): RedirectResponse
    {
        $count = FailedEventRecord::query()->whereIn('id', $this->ids($request))->whereNull('resolved_at')
            ->update(['resolved_at' => now(), 'resolution' => 'dismissed']);
        $audit->log('failures.dismissed', changes: ['count' => $count]);
        $this->toast(__(':count failures dismissed.', ['count' => $count]));

        return back();
    }

    /** @return list<int> */
    private function ids(Request $request): array
    {
        return $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer']])['ids'];
    }
}

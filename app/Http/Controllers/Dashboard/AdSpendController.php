<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsFilterRequest;
use App\Models\AdSpend;
use App\Models\ExchangeRate;
use App\Models\Website;
use App\Services\Analytics\AdSpendImporter;
use App\Services\Analytics\AnalyticsAggregator;
use App\Services\Analytics\AnalyticsService;
use App\Services\Analytics\RoasService;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdSpendController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(AnalyticsFilterRequest $request, AnalyticsService $analytics, RoasService $roas): Response
    {
        $filters = array_intersect_key($analytics->filters(array_filter($request->validated())), array_flip(['from', 'to', 'website_id']));
        $currency = strtoupper((string) ($request->validate(['currency' => ['nullable', 'regex:/^[A-Za-z]{3}$/']])['currency'] ?? '')) ?: $roas->defaultCurrency($filters['website_id']);

        return Inertia::render('AdSpend', [
            'filters' => [...$filters, 'currency' => $currency],
            'report' => $roas->report($filters, $currency),
            'timezone' => app(AnalyticsAggregator::class)->timezone(Website::query()->find($filters['website_id'])),
            'spend' => AdSpend::query()->with('website:id,name')->whereBetween('date', [$filters['from'], $filters['to']])
                ->when($filters['website_id'], fn ($q, $id) => $q->where('website_id', $id))
                ->orderByDesc('date')->orderBy('platform')->orderBy('id')->paginate(25)->withQueryString()
                ->through(fn (AdSpend $s) => ['id' => $s->id, 'date' => substr($s->date, 0, 10), 'website' => $s->website->name, 'platform' => $s->platform, 'campaign' => $s->campaign, 'currency' => $s->currency, 'amount' => (float) $s->amount]),
            'rates' => ExchangeRate::query()->orderByDesc('date')->orderBy('currency')->limit(100)->get()
                ->map(fn (ExchangeRate $r) => ['id' => $r->id, 'date' => substr($r->date, 0, 10), 'currency' => $r->currency, 'quote' => $r->quote, 'rate' => (float) $r->rate]),
            'currencies' => Website::query()->distinct()->orderBy('currency')->pluck('currency')->push($currency)->unique()->values(),
        ]);
    }

    /** The same day, platform and campaign again replaces the amount. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'date' => ['required', 'date_format:Y-m-d'],
            'platform' => ['required', Rule::in(AdSpend::PLATFORMS)],
            'campaign' => ['nullable', 'string', 'max:150'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
        ]);
        $spend = AdSpend::query()->updateOrCreate(
            ['website_id' => $data['website_id'], 'date' => $data['date'], 'platform' => $data['platform'], 'campaign' => $data['campaign'] ?? ''],
            ['currency' => $data['currency'], 'amount' => $data['amount']],
        );
        $this->audit->log('ad_spend.saved', null, ['date' => $data['date'], 'platform' => $spend->platform, 'amount' => (float) $spend->amount, 'currency' => $spend->currency], (int) $data['website_id']);
        $this->toast('Ad spend saved.');

        return back();
    }

    public function import(Request $request, AdSpendImporter $importer): RedirectResponse
    {
        $data = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'file' => ['required', 'file', 'max:2048', 'extensions:csv,txt'],
        ]);
        $count = $importer->import(Website::query()->findOrFail($data['website_id']), $request->file('file')->getRealPath());
        $this->audit->log('ad_spend.imported', null, ['rows' => $count], (int) $data['website_id']);
        $this->toast(__('Ad spend imported: :count entries.', ['count' => $count]));

        return back();
    }

    public function destroy(AdSpend $spend): RedirectResponse
    {
        $this->audit->log('ad_spend.deleted', null, ['date' => substr($spend->date, 0, 10), 'platform' => $spend->platform, 'amount' => (float) $spend->amount, 'currency' => $spend->currency], $spend->website_id);
        $spend->delete();
        $this->toast('Ad spend deleted.');

        return back();
    }

    public function storeRate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'quote' => ['required', 'regex:/^[A-Z]{3}$/', 'different:currency'],
            'date' => ['required', 'date_format:Y-m-d'],
            'rate' => ['required', 'numeric', 'min:0.00000001', 'max:99999999'],
        ]);
        ExchangeRate::query()->updateOrCreate(array_intersect_key($data, array_flip(['currency', 'quote', 'date'])), ['rate' => $data['rate']]);
        $this->audit->log('exchange_rate.saved', null, $data);
        $this->toast('Exchange rate saved.');

        return back();
    }

    public function destroyRate(ExchangeRate $rate): RedirectResponse
    {
        $this->audit->log('exchange_rate.deleted', null, ['currency' => $rate->currency, 'quote' => $rate->quote, 'date' => substr($rate->date, 0, 10), 'rate' => (float) $rate->rate]);
        $rate->delete();
        $this->toast('Exchange rate deleted.');

        return back();
    }
}

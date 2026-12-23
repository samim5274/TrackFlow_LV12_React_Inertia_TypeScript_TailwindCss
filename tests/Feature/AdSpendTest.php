<?php

namespace Tests\Feature;

use App\Models\AdSpend;
use App\Models\ExchangeRate;
use App\Models\TrackingEvent;
use App\Models\Website;
use App\Services\Analytics\AnalyticsAggregator;
use App\Services\Analytics\RoasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdSpendTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 12:00:00');
        $this->site = $this->website();
        $this->site->update(['currency' => 'BDT']);
    }

    private function sale(string $at, float $value, string $currency = 'BDT', array $more = []): void
    {
        TrackingEvent::factory()->create(['website_id' => $this->site->id, 'received_at' => $at, 'custom_data' => ['value' => $value, 'currency' => $currency], ...$more]);
    }

    /** @return array<string, mixed> */
    private function report(string $currency = 'BDT'): array
    {
        return app(RoasService::class)->report(['from' => '2026-12-10', 'to' => '2026-12-20', 'website_id' => $this->site->id], $currency);
    }

    public function test_roas_converts_with_the_rate_of_each_day(): void
    {
        $this->sale('2026-12-12 05:00:00', 5000);
        $this->sale('2026-12-16 05:00:00', 100.50, 'USD');
        $this->sale('2026-12-16 06:00:00', 999, more: ['is_test' => true]);
        $this->sale('2026-12-16 07:00:00', 999, more: ['event_name' => 'AddToCart']);
        $spend = ['website_id' => $this->site->id, 'platform' => 'meta', 'currency' => 'USD'];
        $this->post('/ad-spend', $spend + ['date' => '2026-12-12', 'amount' => 10])->assertSessionHasNoErrors();
        $this->post('/ad-spend', $spend + ['date' => '2026-12-16', 'amount' => 99])->assertSessionHasNoErrors();
        $this->post('/ad-spend', $spend + ['date' => '2026-12-16', 'amount' => 20])->assertSessionHasNoErrors();
        $this->assertSame(2, AdSpend::count(), 'the same day and platform is replaced');

        // No rate: no guess, and no ratio of half a total.
        $report = $this->report();
        $this->assertSame([5000.0, 0.0, null], [$report['revenue'], $report['spend'], $report['roas']]);
        $this->assertSame([['currency' => 'USD', 'quote' => 'BDT', 'date' => '2026-12-12']], $report['missing_rates']);

        $this->post('/ad-spend/rates', ['currency' => 'USD', 'quote' => 'BDT', 'date' => '2026-12-01', 'rate' => 120])->assertSessionHasNoErrors();
        $this->post('/ad-spend/rates', ['currency' => 'USD', 'quote' => 'BDT', 'date' => '2026-12-15', 'rate' => 125])->assertSessionHasNoErrors();
        $report = $this->report();
        $this->assertSame([5000 + 100.5 * 125, 10 * 120 + 20 * 125.0, 2], [$report['revenue'], $report['spend'], $report['orders']]);
        $this->assertSame(round(17562.5 / 3700, 2), $report['roas']);
        $this->assertSame(1850.0, $report['cost_per_order']);
        $this->assertSame([], $report['missing_rates']);

        // The other way round uses the inverse.
        $this->assertSame(round(5000 / 120 + 100.5, 2), $this->report('USD')['revenue']);
        $this->get('/ad-spend?website_id='.$this->site->id.'&from=2026-12-10&to=2026-12-20&currency=USD')->assertOk()
            ->assertInertia(fn ($page) => $page->component('AdSpend')->where('report.spend', 30)->has('spend.data', 2)->has('rates', 2));
    }

    public function test_revenue_survives_the_deletion_of_raw_events(): void
    {
        $this->sale('2026-12-12 05:00:00', 5000);
        app(AnalyticsAggregator::class)->freezeBefore($this->site, Carbon::parse('2026-12-14'));
        TrackingEvent::query()->delete();
        $this->assertSame(5000.0, $this->report()['revenue']);
    }

    public function test_a_csv_is_imported_completely_or_not_at_all(): void
    {
        $import = fn (string $csv) => $this->post('/ad-spend/import', ['website_id' => $this->site->id, 'file' => UploadedFile::fake()->createWithContent('spend.csv', $csv)]);

        $good = "\xEF\xBB\xBFDate,Platform,Campaign,Currency,Amount\n2026-12-12,Facebook,Winter,USD,10.25\n2026-12-12,meta,winter,USD,5\n2026-12-13,Google Ads,,,\"1,25,000.50\"\n\n";
        $import($good)->assertSessionHasNoErrors();
        $import($good)->assertSessionHasNoErrors();
        $this->assertSame([['meta', 'USD', 15.25], ['google_ads', 'BDT', 125000.5]], AdSpend::orderBy('date')->get()->map(fn ($s) => [$s->platform, $s->currency, (float) $s->amount])->all());

        $import("date;platform;amount\n2026-12-14;tiktok;7\n")->assertSessionHasNoErrors();
        $this->assertSame(3, AdSpend::count());
        foreach (["date,platform,amount\n2026-12-15,meta,5\n2026-02-30,meta,5\n", "date,platform,amount\n2026-12-15,meta,\"12,50\"\n", "date,platform,amount\n2026-12-15,myspace,5\n", "date,platform,amount\n2026-12-15,meta,-5\n", "date,amount\n2026-12-15,5\n", "date,platform,amount\n"] as $bad) {
            $import($bad)->assertSessionHasErrors('file');
        }
        $this->assertSame(3, AdSpend::count());
        $this->post('/ad-spend/import', ['website_id' => $this->site->id, 'file' => UploadedFile::fake()->create('x.php', 1)])->assertSessionHasErrors('file');
    }

    public function test_entries_are_validated_and_deleted(): void
    {
        $this->post('/ad-spend', ['website_id' => 999, 'date' => '12/12/2026', 'platform' => 'x', 'currency' => 'usd', 'amount' => -1])->assertSessionHasErrors(['website_id', 'date', 'platform', 'currency', 'amount']);
        $this->post('/ad-spend/rates', ['currency' => 'USD', 'quote' => 'USD', 'date' => '2026-12-01', 'rate' => 0])->assertSessionHasErrors(['quote', 'rate']);
        $spend = AdSpend::create(['website_id' => $this->site->id, 'date' => '2026-12-12', 'platform' => 'meta', 'campaign' => '', 'currency' => 'BDT', 'amount' => 5]);
        $rate = ExchangeRate::create(['currency' => 'USD', 'quote' => 'BDT', 'date' => '2026-12-01', 'rate' => 120]);
        $this->delete("/ad-spend/{$spend->id}")->assertRedirect();
        $this->delete("/ad-spend/rates/{$rate->id}")->assertRedirect();
        $this->assertSame([0, 0], [AdSpend::count(), ExchangeRate::count()]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ad_spend.deleted', 'website_id' => $this->site->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'exchange_rate.deleted']);
    }
}

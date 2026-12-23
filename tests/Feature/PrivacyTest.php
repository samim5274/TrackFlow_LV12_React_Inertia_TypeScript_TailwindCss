<?php

namespace Tests\Feature;

use App\Models\EventDelivery;
use App\Models\TrackingEvent;
use App\Models\Website;
use App\Services\Tracking\EventActions;
use App\Services\Tracking\PrivacyPolicy;
use App\Support\SensitiveData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PrivacyTest extends TestCase
{
    use RefreshDatabase;

    private const GRANTED = ['marketing' => true, 'analytics' => true];

    /** Everything a hospital page might leak, in every field that can carry it. */
    private function leaky(Website $site): array
    {
        return [
            'event_name' => 'Contact', 'event_id' => '01712345678', 'consent' => self::GRANTED,
            'event_source_url' => $site->url.'/doctors/cardiology?patient_id=P-778899&disease=diabetes&fbclid=CLICK123',
            'user_data' => ['email' => 'rahim@example.com', 'phone' => '01712345678', 'first_name' => 'Rahim', 'last_name' => 'Uddin', 'date_of_birth' => '19800102', 'external_id' => 'P-778899', 'gender' => 'm', 'city' => 'Balora', 'fbp' => 'fb.1.1.VISITOR', 'fbc' => 'fb.1.1.CLICK123', 'gclid' => 'CLICK123'],
            'custom_data' => ['disease' => 'diabetes', 'doctor_name' => 'Dr Karim', 'note' => 'call rahim@example.com', 'content_name' => 'Cardiology', 'phone' => '01712345678', 'department' => 'opd'],
            'context' => ['title' => 'Cardiology - Dr Karim', 'referrer' => $site->url.'/patient/P-778899', 'client_id' => 'VISITOR', 'session_id' => 'VISITOR', 'utm' => ['campaign' => 'diabetes-camp'], 'language' => 'bn', 'sdk_version' => '1.1.0'],
        ];
    }

    private const TRACES = ['rahim', 'uddin', '1712345678', '19800102', 'P-778899', 'diabetes', 'Karim', 'ardiology', 'VISITOR', 'CLICK123', 'Balora'];

    public function test_healthcare_mode_leaves_no_identity_or_health_data_in_the_database_or_payloads(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1]), 'business-api.tiktok.com/*' => Http::response(['code' => 0]), '*' => Http::response('', 200)]);
        config(['tracking.webhook.unsafe_allowed_hosts' => ['localhost']]);
        $site = $this->website(['healthcare_mode' => true, 'allowed_custom_keys' => ['department']]);
        $this->pixel($site);
        $this->pixel($site, 'tiktok');
        $this->pixel($site, 'webhook', ['external_id' => 'https://localhost/hook']);

        $this->collect($site, $this->leaky($site))->assertStatus(202)->assertJsonPath('results.0.status', 'accepted');
        $this->send(['event_id' => 'rahim@example.com', 'user_data' => $this->leaky($site)['user_data'] + ['client_ip_address' => '203.0.113.7', 'client_user_agent' => 'Mozilla/5.0']] + $this->leaky($site))->assertStatus(202);

        $this->assertSame(6, EventDelivery::where('status', 'delivered')->count());
        $bodies = Http::recorded()->map(fn ($pair) => $pair[0]->body())->implode("\n");
        $rows = TrackingEvent::all()->map(fn ($e) => json_encode([...$e->getAttributes(), 'user_data' => $e->user_data], JSON_UNESCAPED_UNICODE))->implode("\n")
            .json_encode([DB::table('event_deliveries')->get(), DB::table('tracking_logs')->get(), DB::table('failed_event_records')->get()]);
        foreach (self::TRACES as $trace) {
            $this->assertStringNotContainsStringIgnoringCase($trace, $bodies, "payload: {$trace}");
            $this->assertStringNotContainsStringIgnoringCase($trace, $rows, "database: {$trace}");
        }
        foreach (['rahim@example.com', '8801712345678', '01712345678'] as $value) {
            $this->assertStringNotContainsString(hash('sha256', $value), $bodies.$rows);
        }
        $event = TrackingEvent::firstOrFail();
        $this->assertSame($site->url.'/', $event->event_source_url);
        $this->assertSame(['department' => 'opd'], $event->custom_data);
        $this->assertSame(['client_ip_address', 'client_user_agent'], array_keys($event->user_data));
        $this->assertNull($event->email_index);
    }

    public function test_healthcare_mode_needs_consent_and_an_allowed_event(): void
    {
        $site = $this->website(['healthcare_mode' => true, 'consent_mode' => 'none', 'allowed_paths' => ['/about', '/branches/*']]);

        $this->collect($site)->assertJsonPath('results.0.reason', 'consent_required');
        $this->collect($site, ['event_name' => 'Purchase', 'consent' => self::GRANTED, 'custom_data' => ['value' => 1]])->assertJsonPath('results.0.reason', 'event_not_allowed');
        $this->send(['event_name' => 'Lead', 'consent' => self::GRANTED])->assertJson(['status' => 'ignored', 'reason' => 'event_not_allowed']);
        foreach (['/about?x=1' => '/about', '/branches/dhaka' => '/branches/dhaka', '/doctors/a' => '/'] as $in => $out) {
            $this->collect($site, ['event_id' => $in, 'consent' => self::GRANTED, 'event_source_url' => $site->url.$in])->assertJsonPath('results.0.status', 'accepted');
            $this->assertSame($site->url.$out, TrackingEvent::latest('id')->first()->event_source_url);
        }
    }

    public function test_events_stored_before_healthcare_mode_are_restricted_on_retry_and_replay(): void
    {
        Http::fake(['*' => Http::response('', 400)]);
        $site = $this->website();
        $this->pixel($site);
        $this->collect($site, $this->leaky($site));
        $this->assertStringContainsString(hash('sha256', 'rahim@example.com'), Http::recorded()->last()[0]->body());

        $site->update(['tracking_config' => ['healthcare_mode' => true]]);
        app(EventActions::class)->retry(TrackingEvent::sole());
        app(EventActions::class)->replay(TrackingEvent::sole()->load('website'));

        $this->assertCount(3, Http::recorded());
        foreach (Http::recorded()->slice(1) as [$request]) {
            $this->assertSame(['client_ip_address', 'client_user_agent'], array_keys($request->data()['data'][0]['user_data']));
            $this->assertSame($site->url.'/', $request->data()['data'][0]['event_source_url']);
            $this->assertArrayNotHasKey('custom_data', $request->data()['data'][0]);
        }
    }

    public function test_healthcare_settings_reach_the_sdk(): void
    {
        $site = $this->website(['healthcare_mode' => true, 'auto_forms' => true, 'auto_clicks' => true, 'auto_product_view' => true, 'meta_pixel_bridge' => true, 'excluded_urls' => [['type' => 'prefix', 'value' => '/patient']]]);

        $this->getJson("/api/v1/sites/{$site->public_id}/config")->assertOk()->assertJson([
            'auto' => ['page_view' => true, 'forms' => false, 'clicks' => false, 'product_view' => false],
            'cookies' => false, 'consent_mode' => 'opt_in', 'meta_pixel_bridge' => false,
            'attribution' => ['capture_utm' => false, 'capture_click_ids' => false],
            'privacy' => ['exclude' => [['prefix', '/patient']], 'strict' => ['events' => ['PageView', 'Contact'], 'paths' => [], 'click_ids' => false]],
        ]);
        $plain = Website::factory()->create();
        $this->getJson("/api/v1/sites/{$plain->public_id}/config")->assertJsonMissingPath('privacy')->assertJsonMissingPath('banner');
    }

    public static function urls(): array
    {
        return [
            ['/patient', 'exact', '/patient/', true], ['/patient?id=1', 'exact', '/patient', true], ['/patients', 'exact', '/patient', false],
            ['/Patient/9', 'prefix', '/patient', true], ['/a/patient', 'prefix', '/patient', false],
            ['/a?tab=report', 'contains', 'tab=report', true], ['/a', 'contains', 'tab=report', false],
            ['/reports/2026/x', 'wildcard', '/reports/*/x', true], ['/reports/x', 'wildcard', '/reports/*/x', false],
            ['/%E0%A6%B0%E0%A7%8B%E0%A6%97%E0%A7%80/1', 'prefix', '/রোগী', true], ['/%70atient/1', 'prefix', '/patient', true],
            ['/a.b', 'wildcard', '/a?b', false], ['/x', 'contains', '', false],
        ];
    }

    #[DataProvider('urls')]
    public function test_url_exclusion(string $path, string $type, string $value, bool $expected): void
    {
        $this->assertSame($expected, PrivacyPolicy::urlMatches('https://h.example'.$path, $type, $value));
    }

    public function test_excluded_pages_are_refused_for_browser_and_server(): void
    {
        $site = $this->website(['excluded_urls' => [['type' => 'prefix', 'value' => '/patient']]]);

        $this->collect($site, ['event_source_url' => $site->url.'/patient/7'])->assertJsonPath('results.0.reason', 'url_excluded');
        $this->send(['event_source_url' => $site->url.'/patient/7'])->assertJson(['reason' => 'url_excluded']);
        $this->collect($site, ['context' => ['referrer' => $site->url.'/patient/7']]);
        $this->assertArrayNotHasKey('referrer', TrackingEvent::sole()->context ?? []);
    }

    public function test_the_sanitiser_removes_health_keys_and_phones_but_keeps_order_data(): void
    {
        $clean = SensitiveData::sanitize([
            'nid' => '1', 'NID' => '1', 'patientId' => 'x', 'patient-name' => 'x', 'disease_name' => 'x', 'doctorname' => 'x', 'Diagnosis' => 'x', 'member' => ['prescription' => 'x', 'plan' => 'gold'],
            'unidentified' => 'keep', 'note' => 'Call 01712-345678 now', 'text' => '০১৭১২৩৪৫৬৭৮', 'mobile' => 1712345678, 'intl' => '+44 20 7946 0958', 'contact_phone' => '5551234567',
            'order_id' => '01712345678', 'content_ids' => ['01712345678', 8801712345678], 'contents' => [['id' => '01812345678', 'quantity' => 2, 'item_price' => 1712345678]],
            'value' => 1712345678, 'created' => 1712345678, 'invoice' => '01912345678', 'content_name' => 'Galaxy S24', 'site_code' => 'extra',
        ], ['site code']);

        $this->assertSame([
            'member' => ['plan' => 'gold'], 'unidentified' => 'keep', 'note' => 'Call [redacted] now', 'text' => '[redacted]', 'mobile' => '[redacted]', 'intl' => '[redacted]', 'contact_phone' => '[redacted]',
            'order_id' => '01712345678', 'content_ids' => ['01712345678', 8801712345678], 'contents' => [['id' => '01812345678', 'quantity' => 2, 'item_price' => 1712345678]],
            'value' => 1712345678, 'created' => 1712345678, 'invoice' => '01912345678', 'content_name' => 'Galaxy S24',
        ], $clean);
        $this->assertSame('https://a.example/p/redacted?patient_id=redacted&q=redacted&order_id=01712345678&page=2',
            SensitiveData::cleanUrl('https://a.example/p/01712345678?patient_id=7&q=01712345678&order_id=01712345678&page=2'));
    }

    public function test_ip_and_user_agent_can_be_withheld_per_pixel(): void
    {
        $this->fakeMeta();
        $site = $this->website();
        $this->pixel($site, 'meta', ['external_id' => '1111111111', 'settings' => ['send_ip' => false]]);
        $this->pixel($site, 'meta', ['external_id' => '2222222222', 'settings' => ['send_user_agent' => false]]);
        $this->send();

        Http::assertSentCount(1);
        $this->assertArrayNotHasKey('client_ip_address', Http::recorded()->first()[0]->data()['data'][0]['user_data']);
        $skipped = EventDelivery::where('status', 'skipped')->sole();
        $this->assertStringContainsString('requires client_user_agent', $skipped->last_error);
        $this->assertStringContainsString('user agent is turned off for this pixel', $skipped->last_error);
    }
}

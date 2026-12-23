<?php

namespace Tests\Feature;

use App\Models\EventDelivery;
use App\Models\TrackingEvent;
use App\Services\Security\WebhookUrlGuard;
use App\Services\Tracking\IntegrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdapterTest extends TestCase
{
    use RefreshDatabase;

    private function payload(int $index = 0): Request
    {
        return Http::recorded()[$index][0];
    }

    public function test_meta_payload(): void
    {
        $this->fakeMeta();
        $site = $this->website(['default_phone_country_code' => '880']);
        $this->pixel($site, pixel: ['external_id' => '1234567890']);

        $this->send(['event_time' => $time = now()->subHour()->timestamp, 'user_data' => [
            'email' => ' Buyer@Example.com', 'phone' => '01712-345678', 'first_name' => 'Ada', 'country' => 'BD', 'city' => 'New Dhaka',
            'client_ip_address' => '203.0.113.7', 'client_user_agent' => 'Mozilla/5.0', 'fbp' => 'fb.1.1.1', 'fbc' => 'fb.1.1.click', 'gclid' => 'g',
        ]]);

        $request = $this->payload();
        $this->assertSame('https://graph.facebook.com/v27.0/1234567890/events?access_token=meta-token-1234567890', $request->url());
        $data = $request->data();
        $this->assertArrayNotHasKey('test_event_code', $data);
        $this->assertArrayNotHasKey('access_token', $data);
        $this->assertEquals([
            'event_name' => 'Purchase', 'event_time' => $time, 'event_id' => 'order-1', 'action_source' => 'website',
            'event_source_url' => 'https://shop.example/thanks',
            'user_data' => [
                'em' => [hash('sha256', 'buyer@example.com')], 'ph' => [hash('sha256', '8801712345678')], 'fn' => [hash('sha256', 'ada')],
                'ct' => [hash('sha256', 'newdhaka')], 'country' => [hash('sha256', 'bd')],
                'client_ip_address' => '203.0.113.7', 'client_user_agent' => 'Mozilla/5.0', 'fbp' => 'fb.1.1.1', 'fbc' => 'fb.1.1.click',
            ],
            'custom_data' => ['value' => 100.0, 'currency' => 'USD', 'order_id' => 'A-1'],
        ], $data['data'][0]);
    }

    public function test_meta_test_mode_sends_the_code_and_already_hashed_values_pass_through(): void
    {
        $this->fakeMeta();
        $site = $this->website();
        $this->pixel($site, pixel: ['mode' => 'test', 'test_event_code' => 'TEST123']);
        $hash = hash('sha256', 'x@y.zz');

        $this->send(['user_data' => ['em' => $hash, 'client_user_agent' => 'UA']]);

        $this->assertSame('TEST123', $this->payload()['test_event_code']);
        $this->assertSame([$hash], $this->payload()['data'][0]['user_data']['em']);
        $this->assertTrue(EventDelivery::sole()->is_test);
    }

    public function test_meta_skips_what_meta_would_reject(): void
    {
        $site = $this->website();
        $this->pixel($site);
        $this->send(['user_data' => ['email' => 'a@b.com']]);

        $delivery = EventDelivery::sole();
        $this->assertSame('skipped', $delivery->status);
        $this->assertStringContainsString('client_user_agent', $delivery->last_error);
    }

    public function test_the_api_version_can_be_set_per_integration(): void
    {
        $this->fakeMeta();
        $site = $this->website();
        $this->pixel($site)->integration->update(['api_version' => 'v26.0']);
        $this->send();
        $this->assertStringContainsString('/v26.0/', $this->payload()->url());
    }

    public function test_meta_transient_codes_retry_even_with_http_400(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Temporary', 'code' => 2, 'is_transient' => true]], 400)]);
        $site = $this->website();
        $this->pixel($site);
        $this->send();
        $this->assertSame('retrying', EventDelivery::sole()->status);
    }

    public function test_meta_missing_pixel_access_is_explained(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => "Unsupported post request. Object with ID '1' does not exist", 'code' => 100, 'error_subcode' => 33]], 400)]);
        $site = $this->website();
        $this->pixel($site);
        $this->send();
        $this->assertStringStartsWith('This token has no access to the pixel', EventDelivery::sole()->last_error);
    }

    public function test_stored_payloads_and_dashboard_responses_are_masked(): void
    {
        $this->fakeMeta();
        $site = $this->website();
        $this->pixel($site);
        $this->send();

        $stored = json_encode(EventDelivery::sole()->request_payload);
        $this->assertStringNotContainsString(hash('sha256', 'buyer@example.com'), $stored);
        $body = $this->getJson('/logs/'.TrackingEvent::sole()->public_id)->assertOk()->getContent();
        $this->assertStringNotContainsStringIgnoringCase('buyer@example.com', $body);
        $this->assertStringNotContainsString('203.0.113.7', $body);
        $this->assertStringNotContainsString('meta-token', $body);
    }

    public function test_tiktok_payload(): void
    {
        Http::fake(['*' => Http::response(['code' => 0, 'message' => 'OK'])]);
        $site = $this->website();
        $this->pixel($site, 'tiktok', ['external_id' => 'C1ABCDEFGH']);

        $this->send(['user_data' => ['email' => 'a@b.com', 'phone' => '+8801712345678', 'ttclid' => 'tt'], 'custom_data' => ['value' => 5, 'currency' => 'USD', 'contents' => [['id' => 'S1', 'quantity' => 2, 'item_price' => 2.5]]]]);

        $request = $this->payload();
        $this->assertSame('https://business-api.tiktok.com/open_api/v1.3/event/track/', $request->url());
        $this->assertTrue($request->hasHeader('Access-Token', 'tiktok-token-1234567890'));
        $this->assertSame(['web', 'C1ABCDEFGH'], [$request['event_source'], $request['event_source_id']]);
        $event = $request['data'][0];
        $this->assertSame(['email' => hash('sha256', 'a@b.com'), 'phone' => hash('sha256', '+8801712345678'), 'ttclid' => 'tt'], $event['user']);
        $this->assertEquals([['content_id' => 'S1', 'price' => 2.5, 'quantity' => 2]], $event['properties']['contents']);
    }

    public function test_snapchat_payload_and_unmapped_events(): void
    {
        Http::fake(['*' => Http::response(['status' => 'VALID'])]);
        $site = $this->website();
        $this->pixel($site, 'snapchat', ['external_id' => 'abcd1234-aaaa-bbbb-cccc-1234567890ab']);

        $this->send();
        $this->send(['event_name' => 'MadeUp', 'event_id' => 'm']);

        Http::assertSentCount(1);
        $request = $this->payload();
        $this->assertStringStartsWith('https://tr.snapchat.com/v3/abcd1234-aaaa-bbbb-cccc-1234567890ab/events?access_token=', $request->url());
        $this->assertSame(['PURCHASE', 'WEB'], [$request['data'][0]['event_name'], $request['data'][0]['action_source']]);
        $this->assertGreaterThan(1e12, $request['data'][0]['event_time']);
        $this->assertSame('processed', TrackingEvent::where('event_name', 'MadeUp')->sole()->processing_status);
    }

    private function google()
    {
        $site = $this->website();
        $pixel = $this->pixel($site, 'google_ads', ['external_id' => '987654'],
            ['client_id' => 'cid', 'client_secret' => 'csecret-value', 'refresh_token' => 'refresh-value'], ['customer_id' => '123-456-7890']);
        $site->mappings()->create(['platform' => 'google_ads', 'tracking_pixel_id' => $pixel->id, 'source_event' => 'Purchase', 'target_event' => 'conversion', 'is_enabled' => true, 'priority' => 1]);

        return $pixel;
    }

    public function test_google_payload_uses_data_manager_and_caches_the_token(): void
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'short-lived', 'expires_in' => 3600]), 'datamanager.googleapis.com/*' => Http::response(['requestId' => 'req-1'])]);
        $this->google();

        $this->send(['consent' => ['marketing' => true], 'user_data' => ['email' => 'Ada.Love+x@gmail.com', 'gclid' => 'click']]);
        $this->send(['event_id' => 'order-2', 'user_data' => ['gclid' => 'click2']]);
        $this->send(['event_name' => 'Lead', 'event_id' => 'lead']);

        Http::assertSentCount(3);
        $request = $this->payload(1);
        $this->assertSame('https://datamanager.googleapis.com/v1/events:ingest', $request->url());
        $this->assertTrue($request->hasHeader('Authorization', 'Bearer short-lived'));
        $this->assertSame(['accountType' => 'GOOGLE_ADS', 'accountId' => '1234567890'], $request['destinations'][0]['operatingAccount']);
        $this->assertSame('987654', $request['destinations'][0]['productDestinationId']);
        $this->assertFalse($request['validateOnly']);
        $event = $request['events'][0];
        $this->assertSame(['A-1', ['gclid' => 'click'], [['emailAddress' => hash('sha256', 'adalove@gmail.com')]]], [$event['transactionId'], $event['adIdentifiers'], $event['userData']['userIdentifiers']]);
        $this->assertSame('CONSENT_GRANTED', $event['consent']['adUserData']);
        $this->assertSame('pending', EventDelivery::first()->confirmation_status);
    }

    public function test_google_conversions_are_confirmed_or_rejected_later(): void
    {
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 't', 'expires_in' => 3600]),
            '*events:ingest' => Http::sequence()->push(['requestId' => 'good'])->push(['requestId' => 'bad']),
            '*requestId=good' => Http::response(['requestStatusPerDestination' => [['requestStatus' => 'SUCCESS']]]),
            '*requestId=bad' => Http::response(['requestStatusPerDestination' => [['requestStatus' => 'FAILED', 'errorInfo' => ['errorCounts' => [['reason' => 'CLICK_NOT_FOUND', 'recordCount' => 1]]]]]]),
        ]);
        $this->google();
        $this->send(['user_data' => ['gclid' => 'a']]);
        $this->send(['event_id' => 'order-2', 'user_data' => ['gclid' => 'b']]);

        $this->travel(20)->minutes();
        $this->artisan('trackflow:confirm')->assertSuccessful();

        [$good, $bad] = EventDelivery::orderBy('id')->get();
        $this->assertSame(['delivered', 'confirmed'], [$good->status, $good->confirmation_status]);
        $this->assertSame(['failed', 'rejected', 'CLICK_NOT_FOUND'], [$bad->status, $bad->confirmation_status, $bad->last_error]);
    }

    public function test_google_oauth_failure_is_reported(): void
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['error' => 'invalid_grant', 'error_description' => 'Token has been revoked.'], 400)]);
        $this->google();
        $this->send(['user_data' => ['gclid' => 'a']]);

        $this->assertSame(['status' => 'failed', 'error_code' => 'oauth_invalid_grant'], EventDelivery::sole()->only(['status', 'error_code']));
    }

    private function publicDns(): void
    {
        $this->app->bind(WebhookUrlGuard::class, fn () => new WebhookUrlGuard(fn () => ['93.184.216.34']));
    }

    public function test_webhook_is_signed_and_hashes_identifiers(): void
    {
        $this->publicDns();
        Http::fake(['*' => Http::response('secret internal page')]);
        $site = $this->website();
        $this->pixel($site, 'webhook', ['external_id' => 'https://hooks.example.com/in'], ['signing_secret' => 'whsec-123456', 'custom_headers' => "X-Team: ads\nAuthorization: Bearer abc"]);

        $this->send();

        $request = $this->payload();
        $time = $request->header('X-TrackFlow-Timestamp')[0];
        $this->assertSame('sha256='.hash_hmac('sha256', $time.'.'.$request->body(), 'whsec-123456'), $request->header('X-TrackFlow-Signature')[0]);
        $this->assertTrue($request->hasHeader('X-Team', 'ads'));
        $this->assertSame(hash('sha256', 'buyer@example.com'), $request['event']['user_data']['em']);
        $this->assertSame(['http_status' => 200], EventDelivery::sole()->response_body);
    }

    public function test_connection_tests_report_real_results(): void
    {
        $site = $this->website();
        $meta = $this->pixel($site, pixel: ['external_id' => '555']);
        $snap = $this->pixel($site, 'snapchat', ['external_id' => 'abcd1234']);
        $tiktok = $this->pixel($site, 'tiktok', ['external_id' => 'C1ABCDEFGH']);
        Http::fake([
            'graph.facebook.com/*' => Http::sequence()->push(['id' => '555', 'name' => 'Shop'])->push(['error' => ['message' => 'Invalid token', 'code' => 190]], 400)->push(['error' => ['message' => 'No permission', 'code' => 200]], 403),
            'tr.snapchat.com/*' => Http::response(['status' => 'INVALID', 'reason' => 'bad token'], 401),
        ]);
        $service = app(IntegrationService::class);

        $this->assertSame(['ok', 'failed', 'warning'], [$service->test($meta->integration, $meta)->status, $service->test($meta->integration, $meta)->status, $service->test($meta->integration, $meta)->status]);
        $this->assertSame('failed', $service->test($snap->integration, $snap)->status);
        $this->assertStringContainsString('/events/validate', $this->payload(3)->url());
        // TikTok cannot be checked without a test code, and says so instead of claiming success.
        $this->assertSame('warning', $service->test($tiktok->integration, $tiktok)->status);
        Http::assertSentCount(4);
    }

    public function test_test_events_need_a_code_are_labelled_and_stay_out_of_analytics(): void
    {
        $this->fakeMeta();
        $site = $this->website();
        $pixel = $this->pixel($site);
        $body = ['website_id' => $site->id, 'pixel_id' => $pixel->id, 'event_name' => 'Purchase', 'value' => 10, 'email' => 'a@b.com'];

        $this->postJson('/test-events', $body)->assertOk()->assertJsonPath('deliveries.0.status', 'skipped');
        Http::assertNothingSent();

        $pixel->update(['test_event_code' => 'TEST9']);
        $this->postJson('/test-events/preview', $body)->assertOk()->assertJsonPath('ready', true)->assertJsonPath('payload.test_event_code', 'TEST9');
        Http::assertNothingSent();
        $this->postJson('/test-events', $body)->assertOk()->assertJsonPath('status', 'delivered');
        Http::assertSent(fn ($r) => $r['test_event_code'] === 'TEST9');

        $this->get('/')->assertInertia(fn ($page) => $page->where('report.kpis.total', 0));
    }
}

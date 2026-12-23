<?php

namespace App\Console\Commands;

use App\Models\AdSpend;
use App\Models\BusinessAccount;
use App\Models\EventDelivery;
use App\Models\EventMapping;
use App\Models\FailedEventRecord;
use App\Models\Integration;
use App\Models\TrackingEvent;
use App\Models\TrackingRule;
use App\Models\Website;
use App\Services\Tracking\IdentityIndex;
use App\Services\Tracking\MappingResolver;
use App\Services\Tracking\ProviderRegistry;
use App\Services\Tracking\TrackingLogger;
use App\Support\SensitiveData;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Made-up data for looking at the dashboard during development. Nothing is sent: DeliveryService
 * refuses demo accounts, and every event is stored with its final result, so no worker picks it up.
 */
class DemoDataCommand extends Command
{
    protected $signature = 'trackflow:demo {--events=1000 : How many events} {--days=30 : Over how many days} {--remove : Delete the demo data again}';

    protected $description = 'Add or remove demo data (development only)';

    /** .example is reserved, so these can never be real websites. */
    private const DOMAINS = ['shop' => 'demo-shop.example', 'fashion' => 'demo-fashion.example', 'clinic' => 'demo-clinic.example'];

    private const PRODUCTS = [['P-101', 'Cotton Panjabi', 1850], ['P-102', 'Jamdani Saree', 6500], ['P-103', 'Leather Wallet', 950], ['P-104', 'Running Shoes', 3200], ['P-105', 'Smart Watch', 4500], ['P-106', 'Backpack', 1650]];

    private const FUNNEL = ['PageView' => 46, 'ViewContent' => 19, 'Search' => 5, 'AddToCart' => 11, 'InitiateCheckout' => 6, 'Purchase' => 7, 'Lead' => 3, 'CompleteRegistration' => 2, 'Contact' => 1];

    private const AGENTS = [
        'Mozilla/5.0 (Linux; Android 15; Pixel 9) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Mobile Safari/537.36',
        'Mozilla/5.0 (iPhone; CPU iPhone OS 19_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/19.1 Mobile/15E148 Safari/604.1',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36',
    ];

    /** Campaign source => [utm_source, medium, click ID field, share]. */
    private const TRAFFIC = [['facebook', 'paid_social', 'fbc', 34], ['google', 'cpc', 'gclid', 22], ['tiktok', 'paid_social', 'ttclid', 14], ['snapchat', 'paid_social', 'sc_click_id', 8], [null, null, null, 22]];

    /** platform => [share that fails, error code, message, HTTP status, retryable]. */
    private const FAILURES = [
        'meta' => [4, '190', 'Demo: the access token has expired.', 400, false],
        'google_ads' => [5, 'INVALID_ARGUMENT', 'Demo: the click ID is not valid for this account.', 400, false],
        'tiktok' => [6, '40002', 'Demo: a parameter was not accepted.', 200, false],
        'snapchat' => [5, 'http_503', 'Demo: the service was unavailable on every attempt.', 503, true],
        'webhook' => [8, 'http_500', 'Demo: the endpoint answered HTTP 500.', 500, true],
    ];

    public function handle(ProviderRegistry $registry, MappingResolver $mapping, IdentityIndex $identities, TrackingLogger $logger): int
    {
        if (app()->isProduction()) {
            $this->error('Not in production: demo numbers would mix with real reports.');

            return self::FAILURE;
        }
        if ($this->option('remove')) {
            $removed = DB::transaction(fn () => [Website::query()->whereIn('domain', self::DOMAINS)->delete(), Integration::query()->where('settings->demo', true)->delete()]);
            $this->info("Removed {$removed[0]} demo websites with their events, and {$removed[1]} demo integrations.");

            return self::SUCCESS;
        }
        if (Website::query()->whereIn('domain', self::DOMAINS)->exists()) {
            $this->error('Demo data is already here. Remove it first with --remove.');

            return self::FAILURE;
        }

        $total = max(1, (int) $this->option('events'));
        $days = max(1, min(90, (int) $this->option('days')));
        $now = now();
        mt_srand(20261223); // The same picture every time.
        try {
            DB::transaction(function () use ($registry, $mapping, $identities, $logger, $total, $days, $now) {
                Carbon::setTestNow($now->copy()->subDays($days));
                $websites = $this->websites();
                $this->destinations($websites);
                $this->adSpend($websites, $now, $days);
                foreach ($websites as $website) {
                    $website->load(['mappings.parameters', 'pixels.integration.credentials']);
                }

                $times = $this->times($total, $days, $now);
                foreach ($times as $index => $time) {
                    Carbon::setTestNow($time);
                    $key = $this->pick(['shop' => 52, 'fashion' => 33, 'clinic' => 15]);
                    $this->event($websites[$key], $key, $index, $identities, $mapping, $registry, $logger, $time->gt($now->copy()->subDay()));
                }
            });
        } finally {
            Carbon::setTestNow();
        }

        $this->info("Added {$total} demo events over {$days} days. Remove them with: php artisan trackflow:demo --remove");

        return self::SUCCESS;
    }

    /** @return array<string, Website> */
    private function websites(): array
    {
        $account = BusinessAccount::query()->firstOrCreate([], ['name' => 'Default', 'timezone' => 'Asia/Dhaka', 'currency' => 'BDT']);
        $names = ['shop' => 'Demo Shop', 'fashion' => 'Demo Fashion', 'clinic' => 'Demo Clinic'];
        $sites = [];
        foreach (self::DOMAINS as $key => $domain) {
            $sites[$key] = $account->websites()->create([
                'public_id' => (string) Str::uuid(), 'name' => $names[$key], 'domain' => $domain, 'url' => "https://{$domain}", 'description' => 'Demo data, not a real website.',
                'timezone' => 'Asia/Dhaka', 'currency' => 'BDT', 'ingest_key_hash' => hash('sha256', Str::random(40)), 'is_active' => true,
                'tracking_config' => $key === 'clinic' ? ['healthcare_mode' => true] : ['default_phone_country_code' => '880'],
            ]);
            $sites[$key]->domains()->create(['host' => $domain, 'is_primary' => true, 'verification_token' => Str::random(40)]);
        }
        TrackingRule::create(['website_id' => $sites['shop']->id, 'name' => 'Phone link clicked', 'trigger_type' => 'click', 'selector' => 'a[href^="tel:"]', 'url_operator' => 'any', 'event_name' => 'Contact', 'is_enabled' => true]);
        TrackingRule::create(['website_id' => $sites['fashion']->id, 'name' => 'Newsletter form', 'trigger_type' => 'form_submit', 'selector' => '#newsletter', 'url_operator' => 'any', 'event_name' => 'Lead', 'is_enabled' => true]);

        return $sites;
    }

    /** @param array<string, Website> $sites */
    private function destinations(array $sites): void
    {
        $all = ['shop', 'fashion'];
        $plan = [
            ['meta', 'Demo Meta', [], '100000000000001', [...$all, 'clinic']],
            ['google_ads', 'Demo Google Ads', ['customer_id' => '1234567890'], '100000001', $all],
            ['tiktok', 'Demo TikTok', [], 'DEMOTIKTOKPIXEL00001', $all],
            ['snapchat', 'Demo Snapchat', [], '00000000-0000-4000-8000-000000000001', $all],
            ['webhook', 'Demo Webhook', [], 'https://hooks.demo-shop.example/trackflow', ['shop']],
        ];
        foreach ($plan as [$platform, $name, $settings, $external, $for]) {
            $integration = Integration::create(['name' => $name, 'platform' => $platform, 'settings' => [...$settings, 'demo' => true], 'is_active' => true]);
            $pixel = $integration->pixels()->create(['name' => "{$name} pixel", 'external_id' => $external, 'mode' => 'production', 'is_active' => true]);
            $pixel->websites()->attach(array_map(fn ($key) => $sites[$key]->id, $for));
        }
        foreach ($all as $key) {
            foreach (['Purchase', 'Lead'] as $event) {
                EventMapping::create(['website_id' => $sites[$key]->id, 'platform' => 'google_ads', 'source_event' => $event, 'target_event' => 'conversion', 'is_enabled' => true]);
            }
        }
    }

    /** @param array<string, Website> $sites */
    private function adSpend(array $sites, Carbon $now, int $days): void
    {
        $budget = ['meta' => 900, 'google_ads' => 700, 'tiktok' => 350, 'snapchat' => 180];
        for ($day = $days - 1; $day >= 0; $day--) {
            foreach (['shop' => 1.0, 'fashion' => 0.6] as $key => $size) {
                foreach ($budget as $platform => $amount) {
                    AdSpend::create([
                        'website_id' => $sites[$key]->id, 'date' => $now->copy()->setTimezone(config('tracking.reporting_timezone'))->subDays($day)->toDateString(),
                        'platform' => $platform, 'campaign' => 'Winter offer', 'currency' => 'BDT', 'amount' => round($amount * $size * mt_rand(75, 125) / 100, 2),
                    ]);
                }
            }
        }
    }

    /** Busier evenings and Fridays, slowly growing, oldest first. @return list<Carbon> */
    private function times(int $total, int $days, Carbon $now): array
    {
        $times = [];
        while (count($times) < $total) {
            $time = $now->copy()->subSeconds(mt_rand(120, $days * 86400 - 60));
            $local = $time->copy()->setTimezone('Asia/Dhaka');
            $hour = [2, 1, 1, 1, 1, 2, 3, 4, 5, 6, 7, 8, 8, 7, 7, 7, 8, 8, 9, 10, 10, 10, 8, 5][$local->hour] / 10;
            $growth = 0.55 + 0.45 * (1 - $time->diffInDays($now, true) / $days);
            if (mt_rand(0, 1000) / 1000 <= $hour * $growth * ($local->isFriday() ? 1.0 : 0.8)) {
                $times[] = $time;
            }
        }
        usort($times, fn ($a, $b) => $a <=> $b);

        return $times;
    }

    private function event(Website $site, string $key, int $index, IdentityIndex $identities, MappingResolver $mapping, ProviderRegistry $registry, TrackingLogger $logger, bool $recent): void
    {
        $policy = $site->privacy();
        $clinic = $key === 'clinic';
        $name = $clinic ? $this->pick(['PageView' => 85, 'Contact' => 15]) : $this->pick(self::FUNNEL);
        $visitor = mt_rand(1, 260);
        [$sku, $title, $price] = self::PRODUCTS[mt_rand(0, 5)];
        $quantity = mt_rand(1, 10) > 8 ? 2 : 1;
        [$source, $medium, $click] = self::TRAFFIC[$this->pick(array_column(self::TRAFFIC, 3))];
        $known = in_array($name, ['InitiateCheckout', 'Purchase', 'Lead', 'CompleteRegistration', 'Contact'], true);
        $server = $name === 'Purchase' ? mt_rand(1, 10) <= 7 : ($known && mt_rand(1, 10) <= 2);
        $money = in_array($name, ['ViewContent', 'AddToCart', 'InitiateCheckout', 'Purchase'], true);

        $user = array_filter([
            'em' => $known ? "customer{$visitor}@example.com" : null,
            'ph' => $known && $visitor % 3 ? sprintf('+880170000%04d', $visitor) : null,
            'client_ip_address' => '203.0.113.'.($visitor % 254 + 1),
            'client_user_agent' => self::AGENTS[$visitor % 3],
            'fbp' => "fb.1.1766000000000.{$visitor}",
            $click ?? 'none' => $click === 'fbc' ? "fb.1.1766000000000.demo{$visitor}" : ($click ? "demo-{$visitor}" : null),
        ]);
        $path = ['PageView' => ['/', '/shop', '/about', '/offers'][mt_rand(0, 3)], 'Search' => '/search', 'AddToCart' => "/product/{$sku}", 'ViewContent' => "/product/{$sku}", 'InitiateCheckout' => '/checkout', 'Purchase' => '/thank-you'][$name] ?? '/contact';
        $custom = $money ? array_filter([
            'value' => (float) ($price * $quantity), 'currency' => 'BDT', 'content_type' => 'product', 'content_ids' => [$sku], 'content_name' => $title, 'num_items' => $quantity,
            'order_id' => $name === 'Purchase' ? sprintf('DEMO-%05d', $index + 1) : null,
        ]) : ($name === 'Search' ? ['search_string' => Str::lower($title)] : []);
        $user = $policy->user($user);
        $received = now();
        $event = TrackingEvent::create([
            'website_id' => $site->id, 'event_id' => $custom['order_id'] ?? 'demo-'.($index + 1), 'event_name' => $name, 'event_time' => $received->copy()->subSeconds(mt_rand(0, 3)),
            'event_source_url' => $policy->url("https://{$site->domain}{$path}"), 'action_source' => 'website', 'source' => $server ? 'server' : 'browser',
            'user_data' => $user, ...$identities->columns($user, $policy->config['default_phone_country_code']),
            'custom_data' => $policy->custom($custom),
            'context' => $policy->context(array_filter(['client_id' => "demo-visitor-{$visitor}", 'title' => $money ? $title : 'Demo page', 'language' => $visitor % 4 ? 'bn-BD' : 'en-US', 'utm' => $source ? ['source' => $source, 'medium' => $medium, 'campaign' => 'winter-offer'] : null])),
            'consent' => ['marketing' => true, 'analytics' => true], 'payload_hash' => hash('sha256', "demo-{$index}"),
            'processing_status' => 'processed', 'is_test' => false, 'is_conversion' => in_array($name, config('tracking.conversion_events'), true),
            'duplicate_count' => $name === 'Purchase' && $server && mt_rand(1, 10) <= 8 ? 1 : 0,
            'received_at' => $received, 'validated_at' => $received->copy()->addMilliseconds(8), 'queued_at' => $received->copy()->addMilliseconds(15), 'processed_at' => $received->copy()->addMilliseconds(mt_rand(300, 1200)),
        ]);
        $logger->event($event, 'received', 'Demo event.', ['source' => $event->source]);

        $results = [];
        $finished = $event->processed_at->copy();
        foreach ($site->pixels as $pixel) {
            $platform = $pixel->integration->platform;
            $mapped = $mapping->resolve($event, $pixel, $site);
            if (is_string($mapped)) {
                continue; // As in real life: this platform does not want this event.
            }
            $reason = $registry->for($platform)->skipReason($mapped, $pixel);
            [$share, $code, $message, $http, $retryable] = self::FAILURES[$platform];
            $failed = ! $reason && mt_rand(1, 100) <= $share;
            $status = $reason ? 'skipped' : ($failed ? 'failed' : 'delivered');
            $attempts = $reason ? 0 : ($failed && $retryable ? config('tracking.delivery.max_attempts') : (mt_rand(1, 100) <= 5 ? 2 : 1));
            $took = mt_rand(120, 900);
            $finished = $finished->max($received->copy()->addMilliseconds(1200 + $took));
            $results[] = $status;

            $delivery = EventDelivery::create([
                'tracking_event_id' => $event->id, 'tracking_pixel_id' => $pixel->id, 'integration_id' => $pixel->integration_id, 'website_id' => $site->id, 'provider' => $platform,
                'mapped_event_name' => $mapped->name, 'status' => $status, 'is_test' => false, 'attempts' => $attempts,
                'request_payload' => $reason ? null : SensitiveData::maskPayload(json_decode((string) json_encode($registry->for($platform)->payload($mapped, $pixel)), true)),
                'response_body' => $reason ? null : ['demo' => true, 'accepted' => ! $failed], 'http_status' => $reason ? null : ($failed ? $http : 200), 'duration_ms' => $reason ? null : $took,
                'error_code' => $reason ? 'skipped' : ($failed ? $code : null), 'last_error' => $reason ?? ($failed ? $message : null),
                'confirmation_status' => $platform === 'google_ads' && $status === 'delivered' ? 'confirmed' : null,
                'last_attempt_at' => $reason ? null : $received, 'delivered_at' => $status === 'delivered' ? $received : null,
            ]);
            $logger->delivery($delivery, $reason ? "Skipped: {$reason}" : ($failed ? "Failed permanently: {$message}" : 'Demo: accepted.'), $reason ? [] : ['attempt' => $attempts], $failed ? 'error' : ($reason ? 'warning' : 'info'));

            if ($failed) {
                // Older failures were dealt with; the latest ones wait on the Failed events page.
                FailedEventRecord::create([
                    'website_id' => $site->id, 'tracking_event_id' => $event->id, 'event_delivery_id' => $delivery->id, 'provider' => $platform, 'error_code' => $code, 'error_message' => $message,
                    'is_retryable' => $retryable, 'attempts' => $attempts, 'failed_at' => $received, 'resolved_at' => $recent ? null : $received->copy()->addHours(3), 'resolution' => $recent ? null : 'dismissed',
                ]);
                $pixel->integration->update(['last_error_at' => $received, 'last_error' => $message]);
            } elseif (! $reason) {
                $pixel->integration->update(['last_success_at' => $received]);
                $pixel->update(['last_event_at' => $received]);
            }
        }

        $failed = in_array('failed', $results, true);
        $delivered = in_array('delivered', $results, true);
        $event->update(['processing_status' => $failed ? ($delivered ? 'partial' : 'failed') : ($delivered ? 'delivered' : 'processed'), 'completed_at' => $finished]);
        $site->forceFill(['last_event_at' => $received])->save();
    }

    /** @template K of array-key @param array<K, int> $weights @return K */
    private function pick(array $weights): int|string
    {
        $left = mt_rand(1, array_sum($weights));
        foreach ($weights as $key => $weight) {
            if (($left -= $weight) <= 0) {
                return $key;
            }
        }

        return array_key_last($weights);
    }
}

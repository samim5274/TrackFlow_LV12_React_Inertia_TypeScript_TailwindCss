<?php

// Fills the throw-away database of tests/e2e/run.mjs. Prints what the test needs as JSON.

use App\Models\BusinessAccount;
use App\Models\EventMapping;
use App\Models\Integration;
use App\Models\TrackingPixel;
use App\Models\User;
use App\Models\Website;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (config('database.default') !== 'sqlite' || ! str_contains((string) config('database.connections.sqlite.database'), 'trackflow-e2e-')) {
    fwrite(STDERR, "Refusing to seed: this is not the end-to-end database.\n");
    exit(1);
}

$mock = getenv('E2E_MOCK');
$password = getenv('E2E_PASSWORD');
BusinessAccount::create(['name' => 'Default', 'timezone' => 'Asia/Dhaka', 'currency' => 'BDT']);
$site = function (string $name, string $domain, string $secret, array $config) {
    return Website::factory()->withSecret($secret)->tracking($config)->create(['name' => $name, 'domain' => $domain, 'url' => "http://{$domain}:".parse_url(getenv('E2E_MOCK'), PHP_URL_PORT), 'timezone' => 'Asia/Dhaka', 'currency' => 'BDT']);
};
$pixel = function (string $platform, string $name, string $id, array $credentials, array $settings, array $websites) {
    $integration = Integration::factory()->platform($platform, $credentials, $settings)->create(['name' => $name]);
    $pixel = TrackingPixel::factory()->for($integration)->create(['name' => $name, 'external_id' => $id]);
    $pixel->websites()->attach($websites);

    return $pixel;
};

$shop = $site('Shop', 'shop.test', 'shop-secret', ['consent_mode' => 'opt_out', 'excluded_urls' => [['type' => 'prefix', 'value' => '/private']]]);
$clinic = $site('Clinic', 'clinic.test', 'clinic-secret', ['healthcare_mode' => true, 'allowed_events' => ['PageView', 'Lead'], 'allowed_paths' => ['/about'], 'allowed_custom_keys' => ['value']]);
$both = [$shop->id, $clinic->id];

$pixel('meta', 'Meta main', '111111111111111', ['access_token' => 'good-meta-token'], [], $both);
$pixel('meta', 'Meta expired', '222222222222222', ['access_token' => 'expired-meta-token'], [], [$shop->id]);
$pixel('tiktok', 'TikTok', 'C1ABCDEFGHIJKLMNOPQR', ['access_token' => 'tiktok-token'], [], $both);
$pixel('snapchat', 'Snapchat', '0f0f0f0f-aaaa-bbbb-cccc-0f0f0f0f0f0f', ['access_token' => 'snap-token'], [], [$shop->id]);
$pixel('webhook', 'Own endpoint', $mock.'/webhook', ['signing_secret' => 'webhook-signing-secret'], [], $both)->update(['settings' => ['send_ip' => false]]);
$google = $pixel('google_ads', 'Google Ads', '987654321', ['client_id' => 'client', 'client_secret' => 'client-secret', 'refresh_token' => 'refresh'], ['customer_id' => '1234567890'], [$shop->id]);
EventMapping::create(['website_id' => $shop->id, 'platform' => 'google_ads', 'tracking_pixel_id' => $google->id, 'source_event' => 'Purchase', 'target_event' => 'Purchase', 'priority' => 100, 'is_enabled' => true]);

foreach (['en', 'bn'] as $locale) {
    User::factory()->create(['name' => 'Test Owner', 'email' => "owner-{$locale}@example.com", 'password' => $password, 'locale' => $locale])->forceFill(['role' => 'owner', 'is_active' => true])->save();
}

echo json_encode(['shop' => ['id' => $shop->id, 'site' => $shop->public_id], 'clinic' => ['id' => $clinic->id, 'site' => $clinic->public_id]]);

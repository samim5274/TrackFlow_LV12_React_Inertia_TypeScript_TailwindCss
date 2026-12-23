<?php

namespace App\Services\Tracking;

use App\Services\Tracking\Adapters\GoogleAdsAdapter;
use App\Services\Tracking\Adapters\MetaCapiAdapter;
use App\Services\Tracking\Adapters\SnapchatCapiAdapter;
use App\Services\Tracking\Adapters\TikTokEventsAdapter;
use App\Services\Tracking\Adapters\WebhookAdapter;
use InvalidArgumentException;

class ProviderRegistry
{
    /** @var array<string, class-string<ProviderAdapter>> */
    private const ADAPTERS = [
        'meta' => MetaCapiAdapter::class,
        'google_ads' => GoogleAdsAdapter::class,
        'tiktok' => TikTokEventsAdapter::class,
        'snapchat' => SnapchatCapiAdapter::class,
        'webhook' => WebhookAdapter::class,
    ];

    public function for(string $provider): ProviderAdapter
    {
        $class = self::ADAPTERS[$provider] ?? throw new InvalidArgumentException("Unsupported tracking provider: {$provider}");

        return app($class);
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::ADAPTERS);
    }

    /** Form schema for the dashboard. @return list<array<string, mixed>> */
    public function catalog(): array
    {
        return array_map(function (string $key) {
            $adapter = $this->for($key);

            return [
                'key' => $key,
                'label' => $adapter->label(),
                'credential_fields' => $adapter->credentialFields(),
                'setting_fields' => $adapter->settingFields(),
                'pixel_field' => $adapter->pixelField(),
                'target_events' => $adapter->targetEvents(),
                'default_api_version' => config("tracking.platforms.{$key}.api_version"),
            ];
        }, self::keys());
    }
}

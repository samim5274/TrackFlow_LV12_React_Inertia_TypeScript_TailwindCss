<?php

namespace App\Services\Tracking;

use InvalidArgumentException;

class ProviderRegistry
{
    public function for(string $provider): ProviderAdapter
    {
        return match ($provider) {
            'meta' => app(MetaCapiAdapter::class),
            'tiktok' => app(TikTokEventsAdapter::class),
            'google_ads' => app(GoogleAdsAdapter::class),
            default => throw new InvalidArgumentException("Unsupported tracking provider: {$provider}"),
        };
    }
}

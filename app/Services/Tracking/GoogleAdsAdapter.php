<?php

namespace App\Services\Tracking;

use App\Models\TrackingDestination;
use App\Models\TrackingEvent;
use RuntimeException;

/**
 * Google Ads Enhanced Conversions adapter placeholder.
 * Requires OAuth refresh flow, developer token, customer/conversion-action IDs,
 * click/order identifiers and Google Ads API version/configuration. Do not send
 * arbitrary website events as Google Ads conversions.
 */
class GoogleAdsAdapter implements ProviderAdapter
{
    public function send(TrackingEvent $event, TrackingDestination $destination): array
    {
        throw new RuntimeException(
            'Google Ads adapter is not enabled: configure OAuth, developer token, conversion action and consent workflow first.'
        );
    }
}

<?php

namespace App\Services\Tracking;

use App\Models\TrackingDestination;
use App\Models\TrackingEvent;

interface ProviderAdapter
{
    /** @return array{status:int, body:array} */
    public function send(TrackingEvent $event, TrackingDestination $destination): array;
}

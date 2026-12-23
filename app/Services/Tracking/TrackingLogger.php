<?php

namespace App\Services\Tracking;

use App\Models\EventDelivery;
use App\Models\TrackingEvent;
use App\Models\TrackingLog;

class TrackingLogger
{
    /** @param array<string, mixed> $context */
    public function event(TrackingEvent $event, string $stage, string $message, array $context = [], string $level = 'info'): void
    {
        $this->write($event->website_id, $event->id, null, $level, $stage, $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function delivery(EventDelivery $delivery, string $message, array $context = [], string $level = 'info'): void
    {
        $this->write($delivery->website_id, $delivery->tracking_event_id, $delivery->id, $level, 'delivery', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function website(int $websiteId, string $stage, string $message, array $context = [], string $level = 'warning'): void
    {
        $this->write($websiteId, null, null, $level, $stage, $message, $context);
    }

    /** @param array<string, mixed> $context */
    private function write(?int $site, ?int $event, ?int $delivery, string $level, string $stage, string $message, array $context): void
    {
        TrackingLog::create([
            'website_id' => $site,
            'tracking_event_id' => $event,
            'event_delivery_id' => $delivery,
            'level' => $level,
            'stage' => $stage,
            'message' => mb_substr($message, 0, 4000),
            'context' => $context ?: null,
        ]);
    }
}

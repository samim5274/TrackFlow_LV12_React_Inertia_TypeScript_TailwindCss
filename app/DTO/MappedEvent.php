<?php

namespace App\DTO;

use App\Models\TrackingEvent;

/** An event after mapping, ready for one platform. User data is still unhashed. */
final readonly class MappedEvent
{
    /**
     * @param  array<string, mixed>  $userData
     * @param  array<string, mixed>  $customData
     */
    public function __construct(
        public TrackingEvent $event,
        public string $name,
        public array $userData,
        public array $customData,
        public ?string $phoneCountryCode = null,
    ) {}
}

<?php

namespace App\Services\Tracking;

use App\DTO\ConnectionResult;
use App\DTO\DeliveryResult;
use App\DTO\MappedEvent;
use App\Models\Integration;
use App\Models\TrackingPixel;

/**
 * @phpstan-type Field array{key:string, label:string, required:bool, help:string, secret?:bool, multiline?:bool, placeholder?:string}
 */
interface ProviderAdapter
{
    public function key(): string;

    public function label(): string;

    /** @return list<Field> Encrypted values. */
    public function credentialFields(): array;

    /** @return list<Field> Non-secret account settings. */
    public function settingFields(): array;

    /** @return array{label:string, placeholder:string, pattern:string, help:string, test:string} */
    public function pixelField(): array;

    /** @return list<string> Event names to suggest in the mapping editor. */
    public function targetEvents(): array;

    /** The platform name for an unmapped event, or null when it must be mapped explicitly. */
    public function defaultEventName(string $source): ?string;

    /** Why this event cannot be sent, or null when it can. */
    public function skipReason(MappedEvent $event, TrackingPixel $pixel): ?string;

    /** @return array<string, mixed> The exact request body, without credentials. */
    public function payload(MappedEvent $event, TrackingPixel $pixel): array;

    public function send(MappedEvent $event, TrackingPixel $pixel): DeliveryResult;

    /** Checks credentials without recording a production conversion. */
    public function testConnection(Integration $integration, ?TrackingPixel $pixel): ConnectionResult;
}

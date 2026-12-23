<?php

namespace App\DTO;

use App\Models\TrackingEvent;

final readonly class IngestResult
{
    /** @param array<string, list<string>> $errors */
    public function __construct(
        /** accepted, duplicate, ignored or invalid */
        public string $status,
        public ?string $eventId = null,
        public ?string $reason = null,
        public array $errors = [],
        public ?TrackingEvent $event = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'event_id' => $this->eventId,
            'status' => $this->status,
            'reason' => $this->reason,
            'errors' => $this->errors ?: null,
        ], fn ($v) => $v !== null);
    }
}

<?php

namespace App\DTO;

final readonly class ConnectionResult
{
    /**
     * @param  'ok'|'warning'|'failed'  $status
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public string $status,
        public string $message,
        public array $details = [],
    ) {}
}

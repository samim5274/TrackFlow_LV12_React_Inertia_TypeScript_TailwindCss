<?php

namespace App\DTO;

final readonly class DeliveryResult
{
    /** @param array<string, mixed> $body */
    public function __construct(
        public bool $success,
        public ?int $httpStatus = null,
        public array $body = [],
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
        public bool $retryable = false,
        public ?int $retryAfter = null,
        public ?string $requestId = null,
        /** True when the platform confirms processing later, not in this response. */
        public bool $needsConfirmation = false,
    ) {}

    /** @param array<string, mixed> $body */
    public static function ok(int $status, array $body, ?string $requestId = null, bool $needsConfirmation = false): self
    {
        return new self(true, $status, $body, requestId: $requestId, needsConfirmation: $needsConfirmation);
    }

    /** @param array<string, mixed> $body */
    public static function fail(
        string $code,
        string $message,
        bool $retryable = false,
        ?int $status = null,
        array $body = [],
        ?int $retryAfter = null,
        ?string $requestId = null,
    ): self {
        return new self(false, $status, $body, $code, $message, $retryable, $retryAfter, $requestId);
    }
}

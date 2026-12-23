<?php

namespace App\Services\Tracking;

use App\DTO\DeliveryResult;
use App\Jobs\DeliverTrackingEvent;
use App\Models\EventDelivery;
use App\Models\FailedEventRecord;
use App\Support\SensitiveData;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Sends one event to one pixel and records the outcome. */
class DeliveryService
{
    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly MappingResolver $mapping,
        private readonly CircuitBreaker $breaker,
        private readonly EventProcessor $processor,
        private readonly TrackingLogger $logger,
    ) {}

    public function attempt(int $deliveryId): void
    {
        $claimed = EventDelivery::query()->whereKey($deliveryId)
            // A leftover job must not cut the retry delay short.
            ->where(fn ($q) => $q->where('status', 'pending')
                ->orWhere(fn ($r) => $r->where('status', 'retrying')->where(fn ($t) => $t->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', now()))))
            ->update(['status' => 'processing', 'last_attempt_at' => now(), 'next_retry_at' => null]);
        if (! $claimed) {
            return;
        }

        $delivery = EventDelivery::with(['event.website.mappings.parameters', 'pixel.integration.credentials'])->findOrFail($deliveryId);
        $pixel = $delivery->pixel;

        if ($delivery->attempts >= config('tracking.delivery.max_attempts')) {
            // Only reachable when a worker died after counting its last attempt.
            $this->fail($delivery, 'worker_interrupted', 'The worker stopped during every attempt. Check the server log, then retry.', true);

            return;
        }
        if (! $pixel || ! $pixel->is_active || ! $pixel->integration->is_active) {
            $this->skip($delivery, 'The pixel or its integration is disabled or was deleted.');

            return;
        }

        $integration = $pixel->integration;
        if ($integration->isDemo()) {
            $this->skip($delivery, 'This is a demo account. Nothing is sent.');

            return;
        }
        if (($wait = $this->breaker->remaining($integration)) > 0) {
            // Not an attempt: nothing was sent.
            $this->schedule($delivery, $wait + random_int(1, 30));
            $this->logger->delivery($delivery, "Paused for {$wait}s after repeated provider failures.", level: 'warning');

            return;
        }

        $adapter = $this->registry->for($integration->platform);
        $started = hrtime(true);

        try {
            $mapped = $this->mapping->resolve($delivery->event, $pixel, $delivery->event->website);
            $reason = is_string($mapped) ? $mapped : $adapter->skipReason($mapped, $pixel);
            if ($reason !== null) {
                $off = array_keys(array_filter(['IP address' => ! $pixel->setting('send_ip', true), 'user agent' => ! $pixel->setting('send_user_agent', true)]));
                if (! is_string($mapped) && $off) {
                    $reason .= ' Sending the '.implode(' and ', $off).' is turned off for this pixel.';
                }
                $this->skip($delivery, $reason);

                return;
            }

            $delivery->fill([
                'mapped_event_name' => $mapped->name,
                'attempts' => $delivery->attempts + 1,
                'is_test' => $delivery->event->is_test || $pixel->isTest(),
                'request_payload' => SensitiveData::maskPayload(json_decode((string) json_encode($adapter->payload($mapped, $pixel)), true)),
            ])->save();

            $result = $adapter->send($mapped, $pixel);
        } catch (Throwable $e) {
            report($e);
            $result = DeliveryResult::fail('internal_error', SensitiveData::scrub(class_basename($e).': '.$e->getMessage(), $integration->secretValues()));
        }

        $this->record($delivery, $result, (int) ((hrtime(true) - $started) / 1e6));
    }

    /** Marks an accepted delivery that the platform rejected afterwards. */
    public function reject(EventDelivery $delivery, string $message): void
    {
        $this->fail($delivery, 'rejected_after_processing', $message, false, ['confirmation_status' => 'rejected']);
    }

    private function record(EventDelivery $delivery, DeliveryResult $result, int $durationMs): void
    {
        $integration = $delivery->pixel->integration;
        $delivery->fill([
            'http_status' => $result->httpStatus,
            'response_body' => $result->body ?: null,
            'duration_ms' => $durationMs,
            'platform_request_id' => $result->requestId ? mb_substr($result->requestId, 0, 255) : null,
        ]);

        if ($result->success) {
            $this->breaker->success($integration);
            DB::transaction(function () use ($delivery, $result, $integration) {
                $delivery->fill([
                    'status' => 'delivered',
                    'delivered_at' => now(),
                    'error_code' => null,
                    'last_error' => null,
                    'confirmation_status' => $result->needsConfirmation ? 'pending' : null,
                ])->save();
                FailedEventRecord::query()->where('event_delivery_id', $delivery->id)->whereNull('resolved_at')
                    ->update(['resolved_at' => now(), 'resolution' => 'delivered']);
                $integration->update(['last_success_at' => now()]);
                $delivery->pixel->update(['last_event_at' => now()]);
            });
            $this->logger->delivery($delivery, "Accepted by {$this->registry->for($integration->platform)->label()}.", [
                'attempt' => $delivery->attempts, 'http_status' => $result->httpStatus, 'duration_ms' => $durationMs,
            ]);
            $this->processor->rollUp($delivery->tracking_event_id);

            return;
        }

        if ($result->retryable) {
            $this->breaker->failure($integration);
        }
        $integration->update(['last_error_at' => now(), 'last_error' => mb_substr((string) $result->errorMessage, 0, 2000)]);

        // Test events answer the person waiting on the page, so they are never retried.
        if ($result->retryable && ! $delivery->event->is_test && $delivery->attempts < config('tracking.delivery.max_attempts')) {
            $delay = $result->retryAfter ?? $this->backoff($delivery->attempts);
            $delivery->fill(['error_code' => $result->errorCode, 'last_error' => mb_substr((string) $result->errorMessage, 0, 4000)]);
            $this->schedule($delivery, $delay);
            $this->logger->delivery($delivery, "Attempt {$delivery->attempts} failed; retrying in {$delay}s. {$result->errorMessage}", [
                'code' => $result->errorCode, 'http_status' => $result->httpStatus,
            ], 'warning');

            return;
        }

        $this->fail($delivery, (string) $result->errorCode, (string) $result->errorMessage, $result->retryable);
    }

    /** @param array<string, mixed> $extra */
    private function fail(EventDelivery $delivery, string $code, string $message, bool $retryable, array $extra = []): void
    {
        $code = mb_substr($code, 0, 64);
        $message = mb_substr($message, 0, 4000);

        DB::transaction(function () use ($delivery, $code, $message, $retryable, $extra) {
            $delivery->fill(['status' => 'failed', 'error_code' => $code, 'last_error' => $message, ...$extra])->save();
            FailedEventRecord::updateOrCreate(['event_delivery_id' => $delivery->id], [
                'website_id' => $delivery->website_id,
                'tracking_event_id' => $delivery->tracking_event_id,
                'provider' => $delivery->provider,
                'error_code' => $code,
                'error_message' => $message,
                'is_retryable' => $retryable,
                'attempts' => $delivery->attempts,
                'failed_at' => now(),
                'resolved_at' => null,
                'resolution' => null,
            ]);
        });
        $this->logger->delivery($delivery, "Failed permanently: {$message}", ['code' => $code, 'attempt' => $delivery->attempts], 'error');
        $this->processor->rollUp($delivery->tracking_event_id);
    }

    private function skip(EventDelivery $delivery, string $reason): void
    {
        $delivery->update(['status' => 'skipped', 'error_code' => 'skipped', 'last_error' => $reason]);
        $this->logger->delivery($delivery, "Skipped: {$reason}", level: 'warning');
        $this->processor->rollUp($delivery->tracking_event_id);
    }

    private function schedule(EventDelivery $delivery, int $seconds): void
    {
        $delivery->fill(['status' => 'retrying', 'next_retry_at' => now()->addSeconds($seconds)])->save();

        if (config('queue.default') === 'sync') {
            return; // The sync driver ignores delays; the sweeper runs the retry when it is due.
        }

        try {
            DeliverTrackingEvent::dispatch($delivery->id)->onQueue(config('tracking.queues.deliver'))->delay($seconds);
        } catch (Throwable $e) {
            report($e); // The sweeper picks it up.
        }
    }

    private function backoff(int $attempt): int
    {
        $steps = config('tracking.delivery.backoff');
        $base = $steps[min($attempt, count($steps)) - 1] ?? 60;

        return $base + random_int(0, (int) ceil($base * 0.2));
    }
}

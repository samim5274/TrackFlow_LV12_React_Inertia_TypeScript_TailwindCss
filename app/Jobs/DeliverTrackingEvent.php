<?php

namespace App\Jobs;

use App\Services\Tracking\DeliveryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One event to one pixel. Provider failures are handled inside DeliveryService, which
 * stores the attempt count and schedules the next try; queue-level tries only cover
 * infrastructure errors such as a lost database connection.
 */
class DeliverTrackingEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public int $deliveryId)
    {
        $this->afterCommit();
    }

    public function handle(DeliveryService $deliveries): void
    {
        $deliveries->attempt($this->deliveryId);
    }
}

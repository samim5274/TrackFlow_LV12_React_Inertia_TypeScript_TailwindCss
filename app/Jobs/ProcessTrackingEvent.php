<?php

namespace App\Jobs;

use App\Services\Tracking\EventProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessTrackingEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public int $eventId)
    {
        $this->afterCommit();
    }

    public function handle(EventProcessor $processor): void
    {
        $processor->process($this->eventId);
    }
}

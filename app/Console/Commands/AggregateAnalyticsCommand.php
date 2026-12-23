<?php

namespace App\Console\Commands;

use App\Services\Analytics\AnalyticsAggregator;
use Illuminate\Console\Command;

class AggregateAnalyticsCommand extends Command
{
    protected $signature = 'trackflow:aggregate {--days=7 : How many days back to check}';

    protected $description = 'Update daily analytics';

    public function handle(AnalyticsAggregator $aggregator): int
    {
        $today = $aggregator->today();
        $aggregator->refresh($today->copy()->subDays((int) $this->option('days'))->toDateString(), $today->toDateString());
        $this->info('Analytics are up to date.');

        return self::SUCCESS;
    }
}

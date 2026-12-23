<?php

namespace App\Console\Commands;

use App\Models\Website;
use App\Services\Analytics\AnalyticsAggregator;
use Illuminate\Console\Command;

class AggregateAnalyticsCommand extends Command
{
    protected $signature = 'trackflow:aggregate {--days=7 : How many days back to check} 
        {--rebuild= : Website ID, or "all", to recalculate from raw events}
        {--previous-timezone= : The timezone the old totals used, after changing TRACKFLOW_REPORTING_TIMEZONE}';

    protected $description = 'Update daily analytics';

    public function handle(AnalyticsAggregator $aggregator): int
    {
        if ($id = $this->option('rebuild')) {
            $websites = Website::query()->when($id !== 'all', fn ($q) => $q->whereKey($id))->get();
            if ($websites->isEmpty()) {
                $this->error('No website has that ID.');

                return self::FAILURE;
            }
            $days = 0;
            foreach ($websites as $website) {
                $days += $aggregator->rebuild($website, $this->option('previous-timezone') ?? $aggregator->timezone($website));
                $aggregator->refresh('1970-01-01', $aggregator->today($website)->toDateString(), $website->id);
            }
            $this->info("{$days} days recalculated. Totals of days whose raw events were deleted are unchanged.");

            return self::SUCCESS;
        }

        $today = $aggregator->today();
        $aggregator->refresh($today->copy()->subDays((int) $this->option('days'))->toDateString(), $today->toDateString());
        $this->info('Analytics are up to date.');

        return self::SUCCESS;
    }
}

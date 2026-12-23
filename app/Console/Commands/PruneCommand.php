<?php

namespace App\Console\Commands;

use App\Services\RetentionService;
use Illuminate\Console\Command;

class PruneCommand extends Command
{
    protected $signature = 'trackflow:prune';

    protected $description = 'Delete events, identities and logs past their retention period';

    public function handle(RetentionService $retention): int
    {
        $r = $retention->prune();
        $this->info("Deleted {$r['events']} events, {$r['logs']} log lines, {$r['audit']} audit entries; erased identities on {$r['identities']} events.");

        return self::SUCCESS;
    }
}

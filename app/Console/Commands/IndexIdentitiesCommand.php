<?php

namespace App\Console\Commands;

use App\Services\PersonalDataService;
use Illuminate\Console\Command;

class IndexIdentitiesCommand extends Command
{
    protected $signature = 'trackflow:index-identities {--all : Rebuild every row, for example after changing TRACKFLOW_INDEX_KEY}';

    protected $description = 'Make older events findable on the Personal data page';

    public function handle(PersonalDataService $people): int
    {
        $this->info(number_format($people->index((bool) $this->option('all'))).' events indexed.');

        return self::SUCCESS;
    }
}

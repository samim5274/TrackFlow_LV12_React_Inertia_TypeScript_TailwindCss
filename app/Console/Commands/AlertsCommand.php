<?php

namespace App\Console\Commands;

use App\Services\Operations\Alerts;
use Illuminate\Console\Command;

class AlertsCommand extends Command
{
    protected $signature = 'trackflow:alerts {--test : Send a test message to every channel}';

    protected $description = 'Check for problems and tell the people listed in Settings';

    public function handle(Alerts $alerts): int
    {
        if ($this->option('test')) {
            $errors = $alerts->test();
            foreach ($errors as $error) {
                $this->error($error);
            }
            $errors ?: $this->info('Test message sent.');

            return $errors ? self::FAILURE : self::SUCCESS;
        }

        $result = $alerts->run();
        $this->info(count($result['new']).' reported, '.count($result['resolved']).' resolved.');

        return self::SUCCESS;
    }
}

<?php

namespace App\Logging;

use App\Support\SensitiveData;
use Illuminate\Log\Logger;
use Monolog\Formatter\FormatterInterface;
use Monolog\Handler\FormattableHandlerInterface;
use Monolog\LogRecord;

/** Last safety net for log files: an exception's text can contain whatever a visitor or a platform sent. */
class HidePersonalData
{
    public function __invoke(Logger $logger): void
    {
        foreach ($logger->getHandlers() as $handler) {
            if ($handler instanceof FormattableHandlerInterface) {
                $handler->setFormatter(new class($handler->getFormatter()) implements FormatterInterface
                {
                    public function __construct(private readonly FormatterInterface $formatter) {}

                    public function format(LogRecord $record): mixed
                    {
                        return $this->clean($this->formatter->format($record));
                    }

                    public function formatBatch(array $records): mixed
                    {
                        return $this->clean($this->formatter->formatBatch($records));
                    }

                    private function clean(mixed $line): mixed
                    {
                        return is_string($line) ? SensitiveData::redactText($line) : $line;
                    }
                });
            }
        }
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Operations\BackupService;
use Illuminate\Console\Command;
use Throwable;

class BackupCommand extends Command
{
    protected $signature = 'trackflow:backup
        {--new-key : Print a new encryption key for .env}
        {--verify= : Check an existing backup file}
        {--decrypt= : Backup file to decrypt}
        {--to= : Where to write the decrypted database}';

    protected $description = 'Create an encrypted database backup, or check or decrypt one';

    public function handle(BackupService $backups): int
    {
        if ($this->option('new-key')) {
            $this->line('TRACKFLOW_BACKUP_KEY='.base64_encode(random_bytes(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES)));
            $this->warn('Put this in .env, and keep a copy somewhere else together with APP_KEY. Without both, a backup cannot be used.');

            return self::SUCCESS;
        }

        try {
            if ($file = $this->option('verify')) {
                $this->info('The backup is complete: '.number_format($backups->verify($file) / 1024).' KB of data.');
            } elseif ($file = $this->option('decrypt')) {
                if (! $this->option('to')) {
                    $this->error('Say where to write it with --to=');

                    return self::FAILURE;
                }
                $backups->decrypt($file, $this->option('to'));
                $this->warn('Decrypted. This file contains personal data: delete it when you are done.');
            } else {
                $this->info('Backup created and checked: '.$backups->create());
            }
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

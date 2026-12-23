<?php

namespace App\Services\Operations;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/** Encrypted database backups. APP_KEY is never included: without it, tokens in a restored database stay unreadable. */
class BackupService
{
    private const NAME = '/^trackflow-\d{8}-\d{6}\.sql\.gz\.enc$/';

    private const NAME_SQLITE = '/^trackflow-\d{8}-\d{6}\.sqlite\.gz\.enc$/';

    public function key(): string
    {
        $key = base64_decode((string) config('tracking.backup.key'), true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('TRACKFLOW_BACKUP_KEY is missing or not valid. Create one with: php artisan trackflow:backup --new-key');
        }

        return $key;
    }

    public function directory(): string
    {
        $path = rtrim((string) (config('tracking.backup.path') ?: storage_path('app/private/backups')), '/');
        File::ensureDirectoryExists($path, 0700);
        $real = (string) realpath($path);
        if (str_starts_with($real.'/', realpath(public_path()).'/')) {
            throw new RuntimeException('Backups must not be stored under public/, where anyone could download them.');
        }

        return $real;
    }

    /** Creates a backup, reads it back, then deletes old ones. */
    public function create(): string
    {
        $lock = Cache::lock('trackflow:backup', 3600);
        if (! $lock->get()) {
            throw new RuntimeException('Another backup is running.');
        }
        try {
            $key = $this->key();
            $driver = DB::connection(config('tracking.backup.connection'))->getDriverName();
            $path = $this->directory().'/trackflow-'.now()->format('Ymd-His').($driver === 'sqlite' ? '.sqlite' : '.sql').'.gz.enc';
            $part = $path.'.part';
            try {
                BackupFile::write($part, $key, $driver === 'sqlite' ? $this->copySqlite() : $this->dumpMysql());
                $this->verify($part);
                rename($part, $path);
            } finally {
                @unlink($part);
            }
            $this->prune();
            AppSetting::write('backup', ['succeeded_at' => now()->toIso8601String(), 'file' => basename($path), 'bytes' => filesize($path), 'error' => null, 'failed_at' => null]);

            return $path;
        } catch (Throwable $e) {
            AppSetting::write('backup', ['error' => mb_substr($e->getMessage(), 0, 300), 'failed_at' => now()->toIso8601String()] + AppSetting::read('backup'));
            throw $e;
        } finally {
            $lock->release();
        }
    }

    /** Decrypts and unpacks the whole file and checks that the dump is complete. */
    public function verify(string $path): int
    {
        $bytes = 0;
        $head = $tail = '';
        foreach (BackupFile::read($path, $this->key()) as $chunk) {
            $head = strlen($head) < 100 ? substr($head.$chunk, 0, 100) : $head;
            $tail = substr($tail.$chunk, -200);
            $bytes += strlen($chunk);
        }
        if (! str_starts_with($head, "SQLite format 3\0") && ! str_contains($tail, '-- Dump completed')) {
            throw new RuntimeException('The backup does not contain a complete database.');
        }

        return $bytes;
    }

    public function decrypt(string $path, string $target): void
    {
        $file = @fopen($target, 'xb') ?: throw new RuntimeException("Cannot create {$target}. It must not exist yet.");
        chmod($target, 0600);
        try {
            foreach (BackupFile::read($path, $this->key()) as $chunk) {
                if (fwrite($file, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException('The disk is full.');
                }
            }
        } catch (Throwable $e) {
            fclose($file);
            unlink($target); // Never leave half a database behind.
            throw $e;
        }
        fclose($file);
    }

    /** Only files this service made are ever deleted, and the newest always stays. */
    public function prune(): int
    {
        $files = collect(File::files($this->directory()))
            ->filter(fn ($f) => preg_match(self::NAME, $f->getFilename()) || preg_match(self::NAME_SQLITE, $f->getFilename()))
            ->sortByDesc(fn ($f) => $f->getFilename())->values();
        $old = $files->slice(1)->filter(fn ($f) => $f->getMTime() < now()->subDays(config('tracking.backup.days'))->getTimestamp());
        $old->each(fn ($f) => unlink($f->getPathname()));

        return $old->count();
    }

    private function copySqlite(): iterable
    {
        $copy = tempnam(sys_get_temp_dir(), 'tfb');
        unlink($copy);
        try {
            DB::connection(config('tracking.backup.connection'))->statement('VACUUM INTO ?', [$copy]);
            $file = fopen($copy, 'rb');
            while (! feof($file)) {
                yield (string) fread($file, 65536);
            }
            fclose($file);
        } finally {
            @unlink($copy);
        }
    }

    private function dumpMysql(): iterable
    {
        $config = DB::connection(config('tracking.backup.connection'))->getConfig();
        // In a private file, because command arguments are visible to every user of the server.
        $options = tempnam(sys_get_temp_dir(), 'tfb');
        chmod($options, 0600);
        $quote = fn ($value) => '"'.addcslashes((string) $value, '"\\').'"';
        file_put_contents($options, "[client]\nuser={$quote($config['username'])}\npassword={$quote($config['password'])}\n"
            .(empty($config['unix_socket']) ? "host={$quote($config['host'])}\nport={$quote($config['port'])}\n" : "socket={$quote($config['unix_socket'])}\n"));
        try {
            $process = new Process([
                config('tracking.backup.mysqldump'), "--defaults-extra-file={$options}", '--single-transaction', '--quick', '--no-tablespaces', '--skip-lock-tables',
                '--default-character-set=utf8mb4', $config['database'],
            ], timeout: 3000);
            $process->start();
            foreach ($process as $type => $data) {
                if ($type === Process::OUT) {
                    yield $data;
                }
            }
            if (! $process->isSuccessful()) {
                throw new RuntimeException('mysqldump failed: '.mb_substr(trim($process->getErrorOutput()), 0, 200));
            }
        } finally {
            @unlink($options);
        }
    }
}

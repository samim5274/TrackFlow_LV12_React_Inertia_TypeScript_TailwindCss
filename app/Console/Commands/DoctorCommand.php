<?php

namespace App\Console\Commands;

use App\Models\AppSetting;
use App\Models\DashboardAccessSetting;
use App\Models\User;
use App\Services\Operations\Alerts;
use App\Services\Operations\HealthChecks;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Looks only: it changes nothing and sends nothing. */
class DoctorCommand extends Command
{
    protected $signature = 'trackflow:doctor {--production : Judge this installation as a production server}';

    protected $description = 'Check that this installation is ready for real traffic';

    /** @var array<string, int> */
    private array $count = ['pass' => 0, 'warn' => 0, 'fail' => 0];

    public function handle(HealthChecks $health): int
    {
        $live = $this->option('production') || app()->isProduction();
        $serious = $live ? 'fail' : 'warn';
        $access = null;

        $this->section('Settings');
        $this->check('Environment', app()->isProduction(), app()->environment(), 'Set APP_ENV=production in .env.', $serious);
        $this->check('Debug mode', ! config('app.debug'), config('app.debug') ? 'on' : 'off', 'Set APP_DEBUG=false. Error pages can show secrets.', $serious);
        $url = (string) (config('tracking.public_url') ?: config('app.url'));
        $this->check('Public address', str_starts_with($url, 'https://') && ! preg_match('#//(localhost|127\.|\[::1\])#', $url), $url, 'Set APP_URL (or TRACKFLOW_PUBLIC_URL) to the https address. Browsers block an http tracker on https pages.', $serious);
        $this->check('Secure cookies', (bool) config('session.secure'), config('session.secure') ? 'on' : 'off', 'Set SESSION_SECURE_COOKIE=true.', $serious);
        $this->check('Application key', (bool) config('app.key'), config('app.key') ? 'set' : 'missing', 'Run php artisan key:generate. Never change it later: saved tokens would be lost.');
        $this->check('Trusted proxies', (bool) config('tracking.dashboard.trusted_proxies'), config('tracking.dashboard.trusted_proxies') ? 'set' : 'none', 'Only needed behind Cloudflare, a load balancer or another proxy: set TRACKFLOW_TRUSTED_PROXIES to its addresses, or visitors get the proxy\'s IP.', 'warn');
        $log = config('logging.default') === 'stack' ? implode(',', config('logging.channels.stack.channels')) : config('logging.default');
        $this->check('Log level', config('logging.channels.'.explode(',', $log)[0].'.level') !== 'debug', $log, 'Set LOG_STACK=json and LOG_LEVEL=info.', 'warn');

        $this->section('Server');
        $missing = array_filter(['ctype', 'curl', 'dom', 'fileinfo', 'filter', 'hash', 'mbstring', 'openssl', 'pdo', 'session', 'sodium', 'tokenizer', 'xml'], fn ($e) => ! extension_loaded($e));
        $this->check('PHP '.PHP_VERSION, ! $missing, $missing ? 'missing: '.implode(', ', $missing) : 'extensions present', 'Install the missing PHP extensions.');
        $locked = array_filter([storage_path('logs'), storage_path('framework/views'), storage_path('app'), base_path('bootstrap/cache')], fn ($dir) => ! is_writable($dir));
        $this->check('Writable folders', ! $locked, $locked ? implode(', ', $locked) : 'yes', 'Give the web server\'s user write access to storage and bootstrap/cache.');
        $this->check('Built files', is_file(public_path('build/manifest.json')) && is_file(public_path('tracker.js')), is_file(public_path('tracker.js')) ? 'present' : 'missing', 'Run npm ci && npm run build.');
        $this->check('Development server', ! is_file(public_path('hot')), is_file(public_path('hot')) ? 'public/hot exists' : 'not in use', 'Delete public/hot. With it, the dashboard loads from the Vite development server.', $serious);
        $this->check('Cached configuration', app()->configurationIsCached(), app()->configurationIsCached() ? 'yes' : 'no', 'Run php artisan optimize after every change of .env.', 'warn');
        $free = @disk_free_space(storage_path());
        $this->check('Disk space', $free === false || $free > 2 * 1024 ** 3, $free === false ? 'unknown' : number_format($free / 1024 ** 3, 1).' GB free', 'Free some space, or shorten the retention period.', $free !== false && $free < 200 * 1024 ** 2 ? 'fail' : 'warn');

        $this->section('Database');
        $database = $health->database();
        $this->check('Connection', $database, config('database.default'), 'Check the DB_ settings in .env.');
        if ($database) {
            $pending = $this->pendingMigrations();
            $this->check('Migrations', $pending === 0, $pending ? "{$pending} pending" : 'up to date', 'Make a backup, then run php artisan migrate --force.');
            $this->databaseUser();
            if ($pending === 0) {
                $access = DashboardAccessSetting::current();
            }
        }

        $this->section('Background work');
        $this->check('Queue driver', config('queue.default') !== 'sync', config('queue.default'), 'Set QUEUE_CONNECTION=database or redis. With sync, visitors wait for the platforms.', $serious);
        $this->check('Cache', $health->cache(), config('cache.default'), 'Check the CACHE_ settings. A shared cache is needed for rate limits and locks.');
        $this->check('Queue worker', $health->workerRunning(), $health->workerRunning() ? 'running' : 'not seen', 'Start it with Supervisor: see deploy/supervisor.conf.', $serious);
        $this->check('Scheduler', $health->schedulerRunning(), $health->schedulerRunning() ? 'running' : 'not seen', 'Add the cron line from deploy/crontab.', $serious);
        if ($access) {
            $backlog = $health->backlogMinutes();
            $this->check('Backlog', $backlog < config('tracking.health.backlog_minutes'), $backlog ? "oldest event waits {$backlog} min" : 'none', 'Start more workers.', 'warn');
        }

        if ($access) {
            $this->section('Access');
            $mode = $access->effectiveMode();
            $login = User::loginRequired();
            $this->check('Login', $login, $login ? 'in use' : 'no owner account', 'Run php artisan trackflow:user owner you@example.com. Until then everyone who can open the dashboard can change everything.', $mode === 'public' && ! $access->access_key_enabled ? 'fail' : $serious);
            $weak = $login ? User::query()->accounts()->whereIn('role', ['owner', 'admin'])->where('is_active', true)->whereNull('two_factor_confirmed_at')->count() : 0;
            $this->check('Two-factor login', ! $weak, $weak ? "{$weak} owner(s) or admin(s) without it" : 'nothing missing', 'Each of them can turn it on under My account.', 'warn');
            $this->check('Dashboard network', $mode !== 'public', $mode, 'Prefer lan or allowlist: php artisan trackflow:access.', 'warn');

            $this->section('Safety');
            $this->backup($serious);
            $alerts = Alerts::settings();
            $this->check('Alerts', (bool) $alerts['enabled'], $alerts['enabled'] ? 'on' : 'off', 'Turn them on under Settings, so you hear about problems.', 'warn');
            $mail = config('mail.default');
            $this->check('E-mail', ! in_array($mail, ['log', 'array'], true), $mail, 'Set MAIL_MAILER and the MAIL_ settings, unless alerts only use a webhook.', $alerts['enabled'] && $alerts['emails'] ? 'fail' : 'warn');
        }

        $this->newLine();
        $this->line("{$this->count['pass']} passed, {$this->count['warn']} warnings, {$this->count['fail']} failed");
        if (! $live) {
            $this->line('Judged as a development computer. Add --production to judge it as a live server.');
        }

        return $this->count['fail'] ? self::FAILURE : self::SUCCESS;
    }

    private function section(string $name): void
    {
        $this->newLine();
        $this->line("<options=bold>{$name}</>");
    }

    private function check(string $name, bool $ok, string $detail, string $fix, string $otherwise = 'fail'): void
    {
        $result = $ok ? 'pass' : $otherwise;
        $this->count[$result]++;
        $label = ['pass' => '<fg=green>PASS</>', 'warn' => '<fg=yellow>WARN</>', 'fail' => '<fg=red>FAIL</>'][$result];
        $this->line("  {$label}  {$name}: {$detail}");
        if (! $ok) {
            $this->line("        → {$fix}");
        }
    }

    private function pendingMigrations(): int
    {
        /** @var Migrator $migrator */
        $migrator = app('migrator');
        if (! $migrator->repositoryExists()) {
            return count($migrator->getMigrationFiles(database_path('migrations')));
        }

        return count(array_diff(array_keys($migrator->getMigrationFiles(database_path('migrations'))), $migrator->getRepository()->getRan()));
    }

    /** One leaked password should not open every database on the server. */
    private function databaseUser(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        try {
            $wide = collect(DB::select('show grants'))->contains(fn ($row) => preg_match('/^GRANT (?!USAGE ON)(?=.*\b(ALL PRIVILEGES|SELECT|INSERT|UPDATE|DELETE|DROP|CREATE)\b).* ON \*\.\*/i', (string) array_values((array) $row)[0]));
        } catch (Throwable) {
            return;
        }
        $this->check('Database user', ! $wide, $wide ? 'can use every database on this server' : 'limited', 'Create a user that may only use TrackFlow\'s database: see docs/PRODUCTION_DEPLOYMENT.md.', 'warn');
        $password = (string) config('database.connections.'.config('database.default').'.password');
        $this->check('Database password', strlen($password) >= 16, strlen($password) >= 16 ? 'long enough' : 'shorter than 16 characters', 'Use a long random password.', 'warn');
    }

    private function backup(string $serious): void
    {
        if (! config('tracking.backup.key')) {
            $this->check('Backups', false, 'off', 'Run php artisan trackflow:backup --new-key and put the key in .env, or make sure something else backs up this database.', $serious);

            return;
        }
        $status = AppSetting::read('backup');
        $last = isset($status['succeeded_at']) ? Carbon::parse($status['succeeded_at']) : null;
        $this->check('Backups', $last !== null && $last->gt(now()->subHours(26)), $last ? 'last one '.$last->diffForHumans() : 'none yet', 'Run php artisan trackflow:backup and read its error.', $serious);
    }
}

<?php

namespace App\Services\Operations;

use App\Models\AppSetting;
use App\Models\TrackingEvent;
use App\Models\Website;
use App\Services\QueueMonitor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Facts about the running system, shared by alerts, the health endpoint and the doctor. */
class HealthChecks
{
    public const WORKER_SECONDS = 300;

    public const SCHEDULER_SECONDS = 300;

    /** Codes that mean the credential is wrong, expired or lacks permission. */
    private const AUTH_CODES = ['190', '102', '10', '200', 'UNAUTHENTICATED', 'PERMISSION_DENIED', '40001', '40100', '40102', '40104', '40105'];

    public function database(): bool
    {
        try {
            return DB::selectOne('select 1 as ok')->ok == 1;
        } catch (Throwable) {
            return false;
        }
    }

    public function cache(): bool
    {
        try {
            $value = Str::random(8);
            Cache::put('trackflow:health-probe', $value, 60);

            return Cache::get('trackflow:health-probe') === $value;
        } catch (Throwable) {
            return false;
        }
    }

    public function workerRunning(): bool
    {
        return config('queue.default') === 'sync' || $this->seen(QueueMonitor::WORKER_KEY, self::WORKER_SECONDS);
    }

    public function schedulerRunning(): bool
    {
        return $this->seen(QueueMonitor::SCHEDULER_KEY, self::SCHEDULER_SECONDS);
    }

    /** Minutes the oldest unprocessed event has been waiting. */
    public function backlogMinutes(): int
    {
        $oldest = DB::table('tracking_events')->whereIn('processing_status', ['stored', 'queued'])->min('received_at');

        return $oldest ? (int) max(0, now()->diffInMinutes($oldest, true)) : 0;
    }

    /**
     * Every problem that deserves a message. Keys are stable, so a problem is reported once.
     * Messages name websites and accounts only, never a visitor or an event.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, string>
     */
    public function problems(array $settings): array
    {
        return array_filter([
            'worker' => $this->workerRunning() ? null : 'The queue worker is not running. Events are stored but not sent.',
            'scheduler' => $this->schedulerRunning() ? null : 'The scheduler is not running. Retries, reports and data retention have stopped.',
            'backlog' => ($minutes = $this->backlogMinutes()) >= config('tracking.health.backlog_minutes') ? "Events have been waiting for {$minutes} minutes." : null,
            'failed_jobs' => ($jobs = DB::table('failed_jobs')->where('failed_at', '>', now()->subHour())->count()) ? "{$jobs} background jobs crashed in the last hour." : null,
            'backup' => $this->backupProblem(),
            ...$this->failureRates((int) $settings['failure_rate']),
            ...$this->refusedCredentials(),
            ...$this->silentWebsites((int) $settings['quiet_hours']),
        ]);
    }

    private function backupProblem(): ?string
    {
        if (! config('tracking.backup.key')) {
            return null;
        }
        $status = AppSetting::read('backup');
        $last = $status['succeeded_at'] ?? null;

        return $last && now()->diffInHours($last, true) < 36 ? null : ($last ? 'No database backup has succeeded for over 36 hours.' : 'Backups are turned on, but none has succeeded yet.');
    }

    /** @return array<string, string> */
    private function failureRates(int $limit): array
    {
        return DB::table('event_deliveries as d')->join('integrations as i', 'i.id', '=', 'd.integration_id')
            ->where('d.last_attempt_at', '>', now()->subHour())->where('d.is_test', false)->whereIn('d.status', ['delivered', 'failed', 'retrying'])
            ->groupBy('i.id', 'i.name')->selectRaw("i.id, i.name, count(*) as total, sum(case when d.status = 'delivered' then 0 else 1 end) as bad")
            ->get()->filter(fn ($r) => $r->total >= 10 && $r->bad * 100 >= $limit * $r->total)
            ->mapWithKeys(fn ($r) => ["failures:{$r->id}" => sprintf('%s: %d%% of deliveries failed in the last hour (%d of %d).', $r->name, round($r->bad * 100 / $r->total), $r->bad, $r->total)])->all();
    }

    /** @return array<string, string> */
    private function refusedCredentials(): array
    {
        return DB::table('event_deliveries as d')->join('integrations as i', 'i.id', '=', 'd.integration_id')
            ->where('i.is_active', true)->where('d.status', 'failed')->where('d.last_attempt_at', '>', now()->subDay())
            ->where(fn ($q) => $q->whereIn('d.http_status', [401, 403])->orWhereIn('d.error_code', self::AUTH_CODES)->orWhere('d.error_code', 'like', 'oauth\_%'))
            // Fixed as soon as anything is accepted again.
            ->where(fn ($q) => $q->whereNull('i.last_success_at')->orWhereColumn('i.last_success_at', '<', 'd.last_attempt_at'))
            ->distinct()->get(['i.id', 'i.name'])
            ->mapWithKeys(fn ($r) => ["credentials:{$r->id}" => "{$r->name}: the platform refused the access token. Create a new one and save it in Integrations."])->all();
    }

    /** Websites that usually send events at this time of day but have gone quiet. @return array<string, string> */
    private function silentWebsites(int $hours): array
    {
        if ($hours === 0) {
            return [];
        }
        $problems = [];
        foreach (Website::query()->where('is_active', true)->get(['id', 'name']) as $website) {
            $count = fn ($from, $to) => TrackingEvent::query()->where('website_id', $website->id)->where('is_test', false)
                ->where('received_at', '>', $from)->when($to, fn ($q) => $q->where('received_at', '<=', $to))->count();
            if ($count(now()->subHours($hours), null) > 0) {
                continue;
            }
            // The same hours on the last seven days.
            $usual = collect(range(1, 7))->map(fn ($day) => $count(now()->subDays($day)->subHours($hours), now()->subDays($day)));
            if ($usual->filter()->count() >= 3 && $usual->avg() >= 10) {
                $problems["silent:{$website->id}"] = sprintf('%s has sent no events for %d hours. It usually sends about %d.', $website->name, $hours, round($usual->avg()));
            }
        }

        return $problems;
    }

    private function seen(string $key, int $seconds): bool
    {
        try {
            return (int) Cache::get($key) > now()->getTimestamp() - $seconds;
        } catch (Throwable) {
            return false;
        }
    }
}

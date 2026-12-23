# Queue and scheduler

Both must run all the time. The **Queue** page shows whether they do.

| Process | Command | Without it |
|---|---|---|
| Worker | `php artisan queue:work --tries=3 --timeout=60 --max-time=3600` | Events are stored but not sent |
| Scheduler | cron: `* * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1` (or `schedule:work` locally) | Lost jobs are not recovered, retention is not applied |

`QUEUE_CONNECTION`: `database` works without extra software. `redis` is faster for busy sites. `failover` uses Redis and falls back to the database; run a worker for each: `queue:work redis` and `queue:work database`. `sync` is for tests only.

## Retries

Temporary failures (connection errors, 408, 425, 429, 5xx and the platforms' own temporary codes) are retried after about 30 s, 2 min, 10 min, 30 min and 2 h, or after `Retry-After`. Then the delivery appears under **Failed events**. Permanent errors, such as a bad token, go there at once. After 10 temporary failures in a row an integration pauses for 2 minutes.

Retrying a failed event sends it only where it failed. Replaying sends it everywhere again.

## Scheduled commands

| Command | When | Does |
|---|---|---|
| `trackflow:sweep` | every minute | Re-queues lost events and overdue retries |
| `trackflow:aggregate` | every 10 min | Daily analytics |
| `trackflow:confirm` | every 15 min | Final results of Google conversions |
| `trackflow:prune` | 03:10 UTC | Retention |

`php artisan trackflow:access` shows or changes dashboard access.

After every deployment run `php artisan queue:restart`: workers keep old code in memory.

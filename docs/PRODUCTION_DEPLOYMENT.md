# Production deployment

TrackFlow has two audiences on one host: **visitors' browsers** must reach `/tracker.js` and `/api/v1/*`, while the **dashboard** must stay private.

Ready-made files are in [`deploy/`](../deploy). Each says at the top where to copy it; values to change are marked `<-`. The owner's checklist in Bangla: [PRODUCTION_CHECKLIST_BN.md](audit/PRODUCTION_CHECKLIST_BN.md).

| File | For |
|---|---|
| `.env.production.example` | Settings. See [ENVIRONMENT.md](ENVIRONMENT.md) |
| `nginx.conf`, `php-fpm.conf` | Web server. `/tracker.js` and `/api/` are public. No visitor address or query string is logged |
| `supervisor.conf`, `crontab` | Two queue workers, and the scheduler |
| `logrotate.conf` | Only for `LOG_STACK=single`; the `json` and `daily` logs rotate by themselves |
| `deploy.sh`, `rollback.sh` | Install a version beside the running one, back up, migrate, switch, restart workers, check. **Not yet run on a real server: try them on a test server first** |

## 1. Database user

Use a user that can reach this database only. A leaked password must not open others on the same server.

```sql
CREATE DATABASE trackflow CHARACTER SET utf8mb4;
CREATE USER 'trackflow'@'localhost' IDENTIFIED BY 'a long random password';
GRANT ALL PRIVILEGES ON trackflow.* TO 'trackflow'@'localhost';
```

## 2. Deploy by hand

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan trackflow:backup
php artisan migrate --force
php artisan optimize
php artisan queue:restart
```

Delete `public/hot` if present: with it, pages look for the Vite dev server. After the first upgrade from a version without accounts, run `php artisan trackflow:index-identities` once.

Use HTTPS; browsers block an http tracker on an https page. TrackFlow then sends `Strict-Transport-Security`. A subdomain of the website is recommended.

## 3. Dashboard access

The default is LAN-only, so on a public server allow your address, then create the owner account:

```bash
php artisan trackflow:access allowlist --ip=203.0.113.7
php artisan trackflow:user owner you@example.com
```

**Behind Cloudflare, a load balancer or another proxy**, set `TRACKFLOW_TRUSTED_PROXIES` to its addresses. Until then the dashboard refuses proxied requests, and rate limits and the visitor IP sent to platforms would use the proxy's address. Make sure the server cannot be reached around the proxy.

## 4. Check

- `php artisan trackflow:doctor --production` reports 0 failed. It exits with an error code otherwise.
- From an outside network the dashboard answers 403 and `/tracker.js` answers 200.
- A test event is visible in each platform's own Events Manager; then switch the pixel to Production mode.
- An outside monitor watches `GET /api/v1/health` (needs `TRACKFLOW_HEALTH_TOKEN`; 503 means a part has stopped). `GET /up` only shows that PHP answers.

## 5. Backups

Set `TRACKFLOW_BACKUP_KEY` (`php artisan trackflow:backup --new-key`). A verified, encrypted backup is then made every night. Copy the files to another machine, and keep the backup key and `APP_KEY` somewhere else: without both, a backup cannot be used.

Restore: `php artisan trackflow:backup --decrypt=FILE --to=/root/restore.sql`, load it with `mysql`, delete the decrypted file. Try this once before you need it.

## 6. Roll back

`deploy/rollback.sh` starts the previous version. The database stays as it is: new migrations only add, so the older version keeps working.

## 7. Capacity

`npm run test:load` measures this computer, using only a database whose name ends in `_test`. On a laptop (Ryzen 5 PRO 3500U, 8 threads, 13 GB, everything on one machine) 16 PHP processes accepted 184 events/s over 50 connections (median 270 ms, p95 349 ms), and 26 events/s over one (41 ms). Two workers processed about 54 events/s, without time spent waiting for platforms.

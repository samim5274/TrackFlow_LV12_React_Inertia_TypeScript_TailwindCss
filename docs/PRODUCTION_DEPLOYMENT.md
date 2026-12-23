# Production deployment

TrackFlow has two audiences on one host: **visitors' browsers** must reach `/tracker.js` and `/api/v1/*`, while the **dashboard** must stay private.

## 1. Configure

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://track.example.com
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=redis
CACHE_STORE=redis
```

Use HTTPS; browsers block an http tracker on an https page. A subdomain of the website is recommended.

## 2. Deploy

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan queue:restart
```

Delete `public/hot` if present: with it, pages look for the Vite dev server.

## 3. nginx

```nginx
server {
    listen 443 ssl http2;
    server_name track.example.com;
    root /var/www/trackflow/public;
    index index.php;
    client_max_body_size 1m;

    location = /tracker.js { add_header Cache-Control "public, max-age=3600"; }
    location / { try_files $uri /index.php?$query_string; }
    location ~ ^/index\.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
    location ~ /\.(?!well-known) { deny all; }
}
```

## 4. Dashboard access

The default is LAN-only, so on a public server you cannot open the dashboard until you allow your address:

```bash
php artisan trackflow:access allowlist --ip=203.0.113.7
```

**Behind Cloudflare, a load balancer or another proxy**, set `TRACKFLOW_TRUSTED_PROXIES` to its addresses. Until then the dashboard refuses proxied requests, and rate limits and the visitor IP sent to platforms would use the proxy's address. Make sure the server cannot be reached around the proxy.

If you must use public mode, require an access key.

## 5. Supervisor

```ini
[program:trackflow-worker]
command=php /var/www/trackflow/artisan queue:work --tries=3 --timeout=60 --max-time=3600
numprocs=2
process_name=%(program_name)s_%(process_num)02d
autostart=true
autorestart=true
stopwaitsecs=70
user=www-data
```

Cron for the same user: `* * * * * cd /var/www/trackflow && php artisan schedule:run >> /dev/null 2>&1`

## 6. Check

- The **Queue** page shows worker and scheduler running.
- From an outside network the dashboard answers 403 and `/tracker.js` answers 200.
- A test event is delivered on each pixel; then switch it to Production mode.

## Backups

Back up MySQL **and** `APP_KEY`, separately. A database backup is useless for tokens without the key, and dangerous together with it.

Health check: `GET /up`.

# TrackFlow

Server-side event tracking for several websites. A small script or your own server sends events to TrackFlow, which validates, deduplicates and stores them, then delivers them to Meta, Google Ads, TikTok, Snapchat or your own webhook, with retries and a full log.

Laravel 12 · PHP 8.3+ · React 19 · TypeScript · Inertia · Tailwind 4 · MySQL 8

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate   # then set DB_*
php artisan migrate --seed
npm run build
php artisan serve          # dashboard, http://127.0.0.1:8000
php artisan queue:work     # delivers events
php artisan schedule:work  # retries lost jobs, analytics, retention
```

The dashboard opens only from the local network until you change that under Settings. Login starts once you create an owner: `php artisan trackflow:user owner you@example.com`. Before going live run `php artisan trackflow:doctor --production`.

| Guide | |
|---|---|
| [Installation](INSTALLATION.md) | Local setup, tests |
| [Environment](ENVIRONMENT.md) | Every variable |
| [Connect a website](WEBSITE_INSTALLATION.md) · [JavaScript SDK](SDK.md) · [API](API_DOCUMENTATION.md) | Sending events |
| [Meta](integrations/META.md) · [Google Ads](integrations/GOOGLE_ADS.md) · [TikTok](integrations/TIKTOK.md) · [Snapchat](integrations/SNAPCHAT.md) · [Webhook](integrations/WEBHOOK.md) | Destinations |
| [Queue and scheduler](QUEUE.md) · [Production](PRODUCTION_DEPLOYMENT.md) · [Security](SECURITY.md) · [Troubleshooting](TROUBLESHOOTING.md) | Operations |
| [Architecture](SYSTEM_ARCHITECTURE.md) · [Database](DATABASE_DESIGN.md) · [Audit](PROJECT_AUDIT.md) · [Plan](IMPLEMENTATION_PLAN.md) | Design |

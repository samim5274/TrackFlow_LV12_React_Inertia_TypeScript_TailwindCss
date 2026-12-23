# Installation

## Requirements

PHP 8.3+ with `pdo_mysql`, `curl`, `mbstring`, `openssl` and `intl` (for non-Latin domains); Composer; Node 20.19+; MySQL 8. Redis is optional: `predis` is bundled, so the PHP extension is not required.

## Steps

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Create a database, set `DB_*` in `.env`, then:

```bash
php artisan migrate --seed   # the seeder only adds the default business account
npm run build
```

Run three processes:

```bash
php artisan serve
php artisan queue:work
php artisan schedule:work
```

For frontend development run `npm run dev` as well. After changing `resources/sdk/tracker.js`, run `npm run build:sdk`.

**Keep `APP_KEY` safe.** It encrypts tokens and identities. If it is lost they cannot be recovered.

## First steps in the dashboard

1. **Websites → Add website.** Save the secret key: it is shown once.
2. **Integrations → Add integration**, then **Pixels & credentials → Add pixel**, and assign the website.
3. **Test events**: send one and read the platform's answer.
4. Paste the snippet from the website's **Install** tab.

## Upgrading the original skeleton

`php artisan migrate` converts the old `tracking_destinations` table into integrations and pixels, encrypts its token and drops the table. Back up the database first.

## Tests

```bash
php artisan test     # in-memory SQLite; every outgoing request is blocked or faked
npm run typecheck
```

# Changelog

## Unreleased (production-readiness)

Existing snippets, API routes, response fields, SDK methods and `data-tf-*` attributes keep working. New behaviour is off until you turn it on, except the security fixes.

### Added
- Accounts with owner, admin and viewer roles, and two-factor login. Login starts once `trackflow:user owner` has created the first account.
- Healthcare privacy mode, excluded pages, extra blocked fields and a consent banner per website.
- Personal data search and deletion; `trackflow:index-identities` for older events.
- Alerts by e-mail or webhook, `GET /api/v1/health`, and nightly encrypted backups (`trackflow:backup`).
- `trackflow:doctor`, files in `deploy/`, a CI workflow, `npm run test:e2e` and `npm run test:load`.
- Bangla dashboard, event quality page, ad spend with blended ROAS, reports in a website's own timezone.
- Tracking rules: several URL conditions, priority, destinations, preview on the site. Webhooks: method, timeout, payload template.
- A WordPress plugin that sends WooCommerce purchases from the server.
- `json` log channel. E-mail addresses, phone numbers and tokens are removed from log files.

### Changed
- Meta Graph API default is v27.0 (`META_GRAPH_VERSION` overrides it).
- The application stores times in UTC again. Days in reports follow `TRACKFLOW_REPORTING_TIMEZONE`.
- Event times in milliseconds are refused with a clear message.
- Consent and exclusions are checked again on every retry and replay.
- Each rate-limited route has its own counter.
- SQLite transactions take the write lock at the start, so simultaneous writes no longer fail queue jobs or logins with "database is locked". MySQL is not affected.

### Security
- Script nonces in the Content Security Policy; HSTS on HTTPS.
- Patient, disease, doctor, national ID and similar fields are never stored (`TRACKING_BLOCKED_KEYS`).
- A proxy that hides the visitor's address no longer counts as a local visitor.

### Upgrade
`php artisan migrate --force`, `php artisan optimize`, `php artisan queue:restart`, then once `php artisan trackflow:index-identities`.

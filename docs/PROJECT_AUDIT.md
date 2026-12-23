# TrackFlow — Project Audit

Audit of the project as found on 2026-12-23, before implementation. The *Resolution* column records what was done.

## Stack found

| Component | Version | Notes |
|---|---|---|
| PHP | 8.4.29 | `pdo_mysql`, `pdo_sqlite`, `curl`, `openssl` present; **`redis` extension absent** |
| Laravel | 12.78.0 | Slim skeleton, no auth scaffolding |
| Inertia | server 3.8.0 / React client 3.12 | Matching majors |
| React / TypeScript | 19.3 / 7.1.2 | No `tsconfig.json`, no `@types/react` |
| Vite / Tailwind | 7 / 4.3 | `@tailwindcss/vite` plugin, compatible |
| MySQL | 8.4.13 | 1 business account, 1 website, 1 Meta destination, 0 events |
| Queue / cache / session | `database` | Redis server running locally but unusable without a PHP client |

## Defects found

| # | Severity | Finding | Resolution |
|---|---|---|---|
| 1 | Critical | `tracking_destinations.access_token` held a **plaintext** Meta token although the model casts it as `encrypted`; reading it through the model would throw `DecryptException`, so no event could ever be delivered | Migration encrypts it into `integration_credentials` and drops the old table. **Rotate the token**: it existed in plaintext, including in backups |
| 2 | Critical | `routes/api.php` was never registered in `bootstrap/app.php`; the ingestion endpoint returned 404 | Registered |
| 3 | High | The route used `throttle:tracking` but no such limiter was defined | Limiters defined in `AppServiceProvider` |
| 4 | High | Website domain was stored as a full URL (`https://www…`) but compared with a bare host, so every browser request would be refused | Domains normalised into `website_domains` |
| 5 | High | Browser ingestion required the private ingest key, which would have to be exposed in JavaScript | Separate public endpoint (public ID + domain) and private server API |
| 6 | High | Duplicate detection searched the error text for `unique`, tying it to index naming | Typed `UniqueConstraintViolationException` |
| 7 | High | Dedup key was `(website, event_id)`; Purchase and Lead sharing an ID would collide | `(website, event_name, event_id)` |
| 8 | High | Job caught every delivery exception, so its `tries`/`backoff` never applied and nothing was retried | Per-delivery state machine with classified retries |
| 9 | High | Meta adapter treated any 2xx as success, always sent `test_event_code`, and hashed without per-field normalisation | Rewritten from the official docs |
| 10 | High | Google adapter was a stub that always threw | Implemented against the Data Manager API |
| 11 | Medium | `user_data` stored as plain JSON | Encrypted at rest |
| 12 | Medium | Graph API version hard-coded to v22.0 | Configurable, per integration and globally |
| 13 | Medium | `retry()` threw exceptions whose messages can contain the token in the URL | Central credential scrubbing |
| 14 | Low | `vite.config.js` and `vite.config.ts` both exist; Vite loads the `.js` file | Left in place; `.ts` is unused and may be deleted |
| 15 | Low | `bootstrap/app.providers.php` is unused | Left in place |
| 16 | Low | `ExampleTest` failed at baseline (no migrations in the in-memory DB) | Fixed |

## Security and performance risks addressed

- There is no user login, so dashboard access protection is the only barrier in front of credentials. The default is therefore **LAN-only**, not public.
- Custom webhooks introduce SSRF: guarded by URL validation, DNS pinning and no redirects.
- The Inertia DevTools recorder writes responses to disk in `local`; disabled by default because one-time secrets pass through flash data.
- Rate limiting on the `database` cache store costs a write per request; use Redis in production.

# Environment variables

Required: `APP_KEY`, `APP_URL`, `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `QUEUE_CONNECTION`, `CACHE_STORE`, `SESSION_DRIVER`. Platform tokens are **not** set here; add them in the dashboard, where they are encrypted.

| Variable | Default | Purpose |
|---|---|---|
| `TRACKFLOW_PUBLIC_URL` | address the dashboard is opened on | Base URL in snippets. Set it when websites reach TrackFlow at a different address |
| `TRACKFLOW_REPORTING_TIMEZONE` | `UTC` | Day boundaries in analytics. Choose before collecting data; existing days are not recalculated |
| `TRACKFLOW_DASHBOARD_MODE` | – | `public`, `lan` or `allowlist`. Overrides the saved mode, to recover from a lockout |
| `TRACKFLOW_TRUSTED_PROXIES` | – | Comma-separated proxy addresses allowed to set `X-Forwarded-For` |
| `TRACKING_MAX_PAYLOAD_KB` / `TRACKING_MAX_BATCH` | 64 / 20 | Request limits |
| `TRACKING_RATE_BROWSER_PER_IP` / `_PER_SITE` | 120 / 6000 | Browser requests per minute |
| `TRACKING_RATE_SERVER_PER_KEY` | 1200 | Server API requests per minute |
| `TRACKING_RETENTION_DAYS` | 90 | Events |
| `TRACKING_PII_RETENTION_DAYS` | 30 | Identities (email, phone, IP, click IDs) |
| `TRACKING_LOG_RETENTION_DAYS` / `TRACKING_AUDIT_RETENTION_DAYS` | 30 / 365 | Logs, audit log |
| `TRACKING_MAX_ATTEMPTS` | 6 | Delivery attempts |
| `TRACKING_BREAKER_THRESHOLD` / `_COOLDOWN` | 10 / 120 | Failures before an integration pauses; pause in seconds |
| `TRACKING_QUEUE_PROCESS` / `TRACKING_QUEUE_DELIVER` | `default` | Queue names |
| `TRACKFLOW_WEBHOOK_ALLOW_HTTP` | false | Allow plain-http webhooks |
| `TRACKFLOW_WEBHOOK_UNSAFE_HOSTS` | – | Development only: hosts that skip the private-network check |
| `META_GRAPH_VERSION`, `GOOGLE_DATA_MANAGER_VERSION`, `TIKTOK_API_VERSION`, `SNAPCHAT_API_VERSION` | v25.0, v1, v1.3, v3 | API versions; can be overridden per integration |
| `META_GRAPH_URL`, `GOOGLE_DATA_MANAGER_URL`, `GOOGLE_OAUTH_TOKEN_URL`, `TIKTOK_API_URL`, `SNAPCHAT_API_URL` | official hosts | Point at a mock when testing |

After a change in production run `php artisan config:cache` and `php artisan queue:restart`.

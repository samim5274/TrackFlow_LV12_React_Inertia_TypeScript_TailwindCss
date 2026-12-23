# TrackFlow — System Architecture

```
Browser (tracker.js) ── POST /api/v1/collect ──┐   public ID + domain check
Your server ─────────── POST /api/v1/events ───┤   secret key / API key
                                               ▼
                    IngestionService: validate → sanitise → consent/bot → store
                                               ▼
                     ProcessTrackingEvent (queue): route + map → event_deliveries
                                               ▼
                  DeliverTrackingEvent (queue, one per pixel) → ProviderAdapter
                                               ▼
              Meta · Google Data Manager · TikTok · Snapchat · Webhook
```

## Principles

- **Store first.** An event is committed before any queue or provider work. If dispatch fails, the event stays `stored` and `trackflow:sweep` re-dispatches it.
- **One delivery row per event and pixel**, with a unique key. It holds status, attempts, response and error, and is claimed atomically, so a job that runs twice does not send twice.
- **Retries are data, not queue internals.** Adapters classify failures as transient or permanent. Transient ones use exponential backoff with jitter; permanent ones fail at once.
- **Circuit breaker** per integration: repeated transient failures pause delivery without using up attempts.
- **Isolation.** Pixels reach a website only through an explicit assignment. Every dashboard sub-resource and API query is scoped by website.
- **Clients never choose destinations.** Public payloads cannot name a pixel, credential or endpoint.

## Event lifecycle

`received → validated → stored → queued → processing → delivered | partial | failed | processed`

`processed` means no enabled destination applied. `partial` means some destinations succeeded and others failed. Timestamps are kept to the millisecond; each step writes to `tracking_logs`.

## Code map

| Path | Responsibility |
|---|---|
| `app/Services/Tracking/Adapters` | Provider payloads, auth, response parsing, connection tests |
| `app/Services/Tracking` | Ingestion, normalisation, mapping, delivery, circuit breaker |
| `app/Services/Analytics` | Daily aggregation and dashboard queries |
| `app/Services/Security` | Webhook URL guard, dashboard access, masking |
| `app/Services/Websites` | Website and domain management |
| `app/Jobs`, `app/Console/Commands` | Asynchronous and scheduled work |
| `app/Http` | Thin controllers, form requests, middleware |
| `resources/js` | Inertia/React dashboard |
| `resources/sdk/tracker.js` → `public/tracker.js` | Browser SDK source and minified build |

## Decisions

- **Google uses the Data Manager API.** Google states that from 15 June 2026 new offline-conversion and enhanced-conversions-for-leads implementations must use it instead of the Google Ads API, whose upload method returns `CUSTOMER_NOT_ALLOWLISTED_FOR_THIS_FEATURE`. No developer token is needed.
- **Raw identifiers are stored encrypted, then hashed per platform**, because normalisation rules differ (Google strips Gmail dots; Meta wants phone digits; Google wants E.164 with `+`). A separate retention period erases them early.
- **No policies.** Without users there is no principal to authorise. Access is enforced by middleware plus website scoping.
- **No repository layer.** Eloquent is used directly; a repository would only forward calls.

# API

The dashboard's **API documentation** page shows the same reference with your URL and site ID filled in.

| Method | Path | Auth |
|---|---|---|
| POST | `/api/v1/collect` | Public site ID + allowed domain (used by the SDK) |
| GET | `/api/v1/sites/{publicId}/config` | None; public SDK settings only |
| POST | `/api/v1/events` | Secret key, or API key with `events:write` |
| GET | `/api/v1/events/{event_id}` | Secret key, or `events:read` |
| GET | `/api/v1/stats?from=&to=` | Secret key, or `stats:read` |
| POST | `/api/v1/track/{publicId}` | `X-Tracking-Key`; original endpoint, kept for compatibility |

Send `Authorization: Bearer KEY`. The key alone decides the website; a payload cannot name a website, pixel or credential.

## Send an event

```bash
curl -X POST https://track.example.com/api/v1/events \
  -H "Authorization: Bearer YOUR_SECRET_KEY" -H "Content-Type: application/json" \
  -d '{
    "event_name": "Purchase",
    "event_id": "ORDER-1001",
    "event_source_url": "https://shop.example.com/thank-you",
    "user_data": { "email": "buyer@example.com", "phone": "+8801712345678",
                   "client_ip_address": "203.0.113.7", "client_user_agent": "Mozilla/5.0 …" },
    "custom_data": { "value": 1499, "currency": "BDT", "order_id": "ORDER-1001" },
    "consent": { "marketing": true }
  }'
```

`202 {"accepted":true,"duplicate":false,"event_id":"ORDER-1001","status":"accepted"}`

Batch: `{"events":[…]}`, up to 20. The answer has `accepted` (count) and `results` (one per event).

| Field | Rule |
|---|---|
| `event_name` | Required, up to 50 characters. Custom names are allowed |
| `event_id` | Required, up to 128 characters, no spaces |
| `event_time` | Unix seconds, at most 7 days old. Default: now |
| `event_source_url` | Page URL. Needed by Meta, TikTok and Snapchat for website events |
| `action_source` | `website` (default), `app`, `phone_call`, `physical_store`, `email`, `chat`, `system_generated`, `business_messaging`, `other` |
| `user_data` | `email`, `phone`, `first_name`, `last_name`, `gender`, `date_of_birth`, `city`, `state`, `zip`, `country`, `external_id`, `client_ip_address`, `client_user_agent`, `fbp`, `fbc`, `ttclid`, `ttp`, `gclid`, `gbraid`, `wbraid`, `sc_click_id`, `sc_cookie1`. Other keys are dropped |
| `custom_data` | `value` (required for Purchase), `currency`, `order_id`, `content_ids`, `contents`, … |
| `consent` | `marketing: false` discards the event |

Send plain identifiers: TrackFlow encrypts them at rest and hashes them the way each platform requires. For website events pass the **visitor's** IP and user agent, not your server's; Meta skips events without a user agent.

## Deduplication

Events are unique by website, name and ID. The first copy is processed; later ones answer `duplicate`. The first copy wins, so its data is what platforms receive.

## Status codes

`202` processed (`status`: `accepted`, `duplicate`, `ignored` with `reason`) · `400` invalid JSON · `401`/`403` key, permission or domain · `404` unknown · `413` too large · `422` validation, see `errors` · `429` rate limited, see `Retry-After`.

`202` means stored, not delivered. Read delivery results from `GET /api/v1/events/{event_id}`.

## Health

`GET /api/v1/health` with `Authorization: Bearer TOKEN` for uptime monitors. It answers 404 until `TRACKFLOW_HEALTH_TOKEN` is set, 200 when the database, cache, queue worker, scheduler and backlog are fine, and 503 when one is not. The body names the failing part and nothing else.

# TrackFlow — Database Design

| Table | Purpose | Key constraints |
|---|---|---|
| `business_accounts` | Existing owner of websites; a default is used automatically | |
| `websites` | Configuration, public ID, hashed secret | unique `public_id` |
| `website_domains` | Allowlist and ownership verification | unique `(website_id, host)` |
| `integrations` | One provider account | index `platform` |
| `integration_credentials` | One encrypted value per credential key | unique `(integration_id, key)` |
| `tracking_pixels` | Pixel, dataset or conversion action | unique `(integration_id, external_id)` |
| `tracking_pixel_website` | Website assignments | primary `(tracking_pixel_id, website_id)` |
| `tracking_events` | Canonical events, `user_data` encrypted | unique `(website_id, event_name, event_id)`, unique `public_id` |
| `event_deliveries` | One event to one pixel | unique `(tracking_event_id, tracking_pixel_id)` |
| `event_mappings` / `event_parameters` | Name mapping, conditions, parameters | cascade |
| `tracking_rules` | No-code SDK triggers | cascade |
| `tracking_logs` | Lifecycle and attempt log | cascade |
| `failed_event_records` | Failure inbox with resolution state | unique `event_delivery_id` |
| `api_keys` | Hashed server API keys bound to one website | unique `key_hash` |
| `dashboard_access_settings` | Singleton access policy | |
| `audit_logs` | Administrative actions; survives website deletion | |
| `analytics_daily` | Aggregates | unique `(date, website_id, event_name, source, platform)` |
| `analytics_site_days` | Per website and day: fresh, dirty or frozen. Replaces `analytics_days`, which is no longer used | unique `(website_id, date)` |
| `analytics_revenue` | Purchase value per website, day and currency | |
| `ad_spend`, `exchange_rates` | Entered or imported by hand | |
| `users` | Dashboard accounts; two-factor secret encrypted | unique `email` |
| `app_settings`, `alert_states` | Alert settings, backup status, open problems | |

## Notes

- **Migration from the skeleton.** `tracking_destinations` rows become `integrations` + `integration_credentials` + `tracking_pixels`; then the table is dropped.
- **Identifiers.** Internal keys are integers. Anything public uses a UUID (`websites.public_id`) or ULID (`tracking_events.public_id`).
- **Deletion.** Deleting a website cascades to its domains, events, deliveries, rules and keys. Deleting a pixel keeps delivery history with a null pixel.
- **Denormalisation.** `event_deliveries.website_id` and `provider` are repeated on purpose: they scope and filter the largest table without joins and preserve history after a pixel is deleted.
- **Analytics.** `platform = ''` rows count events; other rows count deliveries per platform. Never sum the two. Days whose raw events were purged are frozen so aggregates survive retention.

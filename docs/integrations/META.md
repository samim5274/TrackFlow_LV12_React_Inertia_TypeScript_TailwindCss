# Meta Conversions API

1. In **Events Manager** choose your pixel (dataset) → **Settings → Conversions API → Generate access token**. Generate it from the same pixel you will enter here.
2. TrackFlow: **Integrations → Add integration → Meta**, paste the token.
3. **Pixels & credentials → Add pixel**: the Pixel / Dataset ID, the websites, mode **Test**, and the code from **Events Manager → Test events**.
4. **Test events**: send one. It appears in Events Manager → Test events.
5. Switch the pixel to **Production**.

"Test connection" reads the pixel. Tokens from Events Manager often lack that permission, so a warning there is not a failure; the test event decides.

**Sent:** `POST /{version}/{pixel}/events` with `event_name`, `event_time`, `event_id`, `action_source`, `event_source_url`, hashed `user_data` (plus `fbp`, `fbc`, IP and user agent in clear, as documented) and `custom_data`. Names are unchanged; custom names are accepted. `test_event_code` is included only in test mode and test events, because Meta counts such events too.

**Skipped, with the reason logged:** older than 7 days; website events without URL or user agent; no identifier.

**Deduplication with the pixel:** same event name and `event_id` within 48 hours.

Default version v27.0; change it with `META_GRAPH_VERSION` or per integration.

Reference: https://developers.facebook.com/docs/marketing-api/conversions-api

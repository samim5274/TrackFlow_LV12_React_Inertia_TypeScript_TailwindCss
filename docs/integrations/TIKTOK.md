# TikTok Events API

> **Needs a live check.** TikTok's reference pages could not be read while this was built, so the request format follows third-party documentation and has been tested only against a local mock. Send a test event and look for it in Events Manager before using production mode.

1. **TikTok Events Manager → your web pixel → Settings → Events API → Generate access token.**
2. TrackFlow: **Integrations → Add integration → TikTok**.
3. **Add pixel**: the pixel code, mode **Test**, and the code from **Test events**.
4. Send a test event and confirm it in Events Manager, then switch to **Production**.

**Sent:** `POST /open_api/v1.3/event/track/` with the token in the `Access-Token` header. Email, phone (E.164 with `+`) and external ID are hashed; `ttclid`, `ttp`, IP and user agent are not. `contents` and `content_ids` are converted to TikTok's fields.

**Names:** PageView → Pageview, Lead → SubmitForm, others unchanged. TikTok answers HTTP 200 even for errors, so TrackFlow reads the `code` in the body.

**Please confirm live:** the payload fields, `Pageview` as the page-view name, the position of `test_event_code`, and the error codes that count as temporary.

There is no dry run: "Test connection" sends a test event, and needs a test event code.

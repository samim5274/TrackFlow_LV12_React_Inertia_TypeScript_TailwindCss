# Troubleshooting

Open the event under **Event logs** first: its log states what happened and why.

| Symptom | Cause and fix |
|---|---|
| Dashboard: "not allowed" | Your address is outside the access mode, or a proxy is not trusted. On the server: `php artisan trackflow:access lan` or `allowlist --ip=…` |
| Access key lost | `php artisan trackflow:access --disable-key` |
| Changes to code have no effect on delivery | `php artisan queue:restart`, and start the worker again |
| Status stays Queued | No worker. See the Queue page |
| Status "No destination" | No active pixel is assigned, or the event has no mapping (always the case for Google until you add one). The log names the reason |
| No browser events | Look at the `collect` request in the browser's network tab. 403: domain not listed. 404: wrong site ID or inactive website. `bot_filtered`: headless browser. Nothing sent: consent is opt-in, or an ad blocker |
| Tracking rule does nothing | Settings are cached for a minute. Test the selector with `document.querySelector` in the console |
| Meta 100 / subcode 33, "Object with ID … does not exist" | The token has no access to that pixel, or the ID is wrong. Generate the token from that pixel's own Conversions API settings |
| Meta 190 | Token expired or revoked. Generate a new one |
| Meta "cannot read this pixel" when testing | Normal for tokens from Events Manager. Confirm with a test event |
| Skipped: `client_user_agent` | Server events to Meta need the visitor's user agent |
| Google `oauth_invalid_grant` | Refresh token revoked or expired. An OAuth app in "Testing" status issues tokens that last 7 days: publish the app |
| "Could not be decrypted" / MAC invalid | `APP_KEY` changed. Restore it or enter the tokens again |
| Styles missing in production | Delete `public/hot`, run `npm run build` |
| Webhook "private or reserved address" | Intended. Use a public https address |

Logs: `storage/logs/laravel.log`. Settings: `php artisan config:show tracking`.

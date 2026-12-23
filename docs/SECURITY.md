# Security

**Create an owner account first** (`php artisan trackflow:user owner you@example.com`). Until one exists, anyone the access mode lets in controls everything.

| Area | Measure |
|---|---|
| Dashboard | LAN-only by default; allowlist or public; optional hashed access key, 5 guesses a minute; replacing it signs everyone out. Settings that would lock you out are refused |
| Accounts | Owner, admin and viewer. Viewers are refused every change by default. Two-factor codes work once; recovery codes are hashed. A password change ends other sessions |
| Browser | Content Security Policy with script nonces, HSTS on HTTPS, no framing |
| Log files | E-mail addresses, phone numbers and tokens are removed from every line |
| Backups | Encrypted with a key of their own (XChaCha20-Poly1305), checked after writing |
| Proxies | A forwarded address from an untrusted proxy is refused, not believed |
| Platform tokens | Encrypted with `APP_KEY`; only the last four characters reach the browser; removed from errors and logs |
| Website and API keys | Stored as SHA-256; shown once; revocable; limited permissions |
| Browser endpoint | Public ID plus domain allowlist, rate limits, size limit, bot filter. `Origin` can be forged outside a browser, so treat browser events as untrusted and confirm purchases from your server |
| Identities | Encrypted at rest, hashed per platform before sending, masked in the UI, erased after 30 days |
| Prohibited data | Passwords, card numbers, CVV, tokens, national IDs and patient, disease, doctor or prescription fields are dropped on arrival; e-mail addresses and phone numbers in URLs and custom data are redacted. This is a safety net: do not send them |
| Webhooks | https only, public addresses only, address pinned against DNS rebinding, no redirects, HMAC signature |
| Rules and mappings | Data, never code. Mappings cannot read identities |
| Export | Cells that spreadsheets would run as formulas are escaped |
| Audit log | Every administrative change, never with secret values |

## If a token leaks

Revoke it on the platform, generate a new one, then **Integrations → Edit** and paste it. Rotating `APP_KEY` makes stored tokens and identities unreadable; put the old key in `APP_PREVIOUS_KEYS` first.

## Your responsibility

Consent, a privacy notice, and what the platforms allow. **Health-related websites need particular care**: Meta and others restrict health data, and a page URL or event name can reveal a condition. Turn on **Healthcare privacy mode** on the website's Privacy tab: it stores no identity and only the domain of a page, in the browser and on the server. IP address and user agent are still stored and sent unless you switch them off for the pixel. If a platform refuses health events, they stay refused. Do not send diagnoses, appointments' reasons or patient identifiers, and get legal advice before sending identities.

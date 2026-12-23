# Security

**Anyone who can open the dashboard controls everything**, because there are no user accounts. Access mode, and the optional access key, are the only barrier.

| Area | Measure |
|---|---|
| Dashboard | LAN-only by default; allowlist or public; optional hashed access key, 5 guesses a minute; replacing it signs everyone out. Settings that would lock you out are refused |
| Proxies | A forwarded address from an untrusted proxy is refused, not believed |
| Platform tokens | Encrypted with `APP_KEY`; only the last four characters reach the browser; removed from errors and logs |
| Website and API keys | Stored as SHA-256; shown once; revocable; limited permissions |
| Browser endpoint | Public ID plus domain allowlist, rate limits, size limit, bot filter. `Origin` can be forged outside a browser, so treat browser events as untrusted and confirm purchases from your server |
| Identities | Encrypted at rest, hashed per platform before sending, masked in the UI, erased after 30 days |
| Prohibited data | Passwords, card numbers, CVV, tokens and national IDs are dropped on arrival; e-mail addresses in URLs and custom data are redacted. This is a safety net: do not send them |
| Webhooks | https only, public addresses only, address pinned against DNS rebinding, no redirects, HMAC signature |
| Rules and mappings | Data, never code. Mappings cannot read identities |
| Export | Cells that spreadsheets would run as formulas are escaped |
| Audit log | Every administrative change, never with secret values |

## If a token leaks

Revoke it on the platform, generate a new one, then **Integrations → Edit** and paste it. Rotating `APP_KEY` makes stored tokens and identities unreadable; put the old key in `APP_PREVIOUS_KEYS` first.

## Your responsibility

Consent, a privacy notice, and what the platforms allow. **Health-related websites need particular care**: Meta and others restrict health data, and a page URL or event name can reveal a condition. Do not send diagnoses, appointments' reasons or patient identifiers, and get legal advice before sending identities.

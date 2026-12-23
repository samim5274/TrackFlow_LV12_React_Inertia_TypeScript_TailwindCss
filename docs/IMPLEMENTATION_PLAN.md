# TrackFlow — Implementation Plan

1. Back up the database; add React types and `predis/predis`.
2. Migrations, including conversion of the existing destination; models, factories, seeders.
3. Security services: access policy, URL guard, sanitising and masking.
4. Ingestion, processing, mapping, delivery, retry, circuit breaker.
5. Provider adapters from official documentation.
6. Analytics aggregation, retention, scheduled commands.
7. Public and server APIs; browser SDK.
8. Dashboard: 14 sections.
9. Automated tests with all external HTTP faked.
10. End-to-end run against a scratch MySQL database and a local mock provider, in a real browser.
11. Guides and completion report.

## Status, 2026-12-23

All steps are done. Automated tests, type check and production build pass. The browser run delivered events from a real page to mocks of all five destinations and covered retry, deduplication, consent and page exit.

**Not verified against live platforms:** successful delivery to Meta, Google, TikTok and Snapchat. That needs working credentials. A live Meta test event reached Meta and was refused because the saved token has no access to the configured pixel. TikTok's format also needs checking; see `integrations/TIKTOK.md`.

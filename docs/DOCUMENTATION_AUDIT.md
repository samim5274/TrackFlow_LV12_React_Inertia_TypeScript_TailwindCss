# Documentation audit

Audit of `README.md` (Bengali manual) and `TrackFlow_User_Guide_BN.pdf`, 23 December 2026. The PDF is generated from the README, so both hold the same text.

## Coverage

| Item | Result |
|---|---|
| Chapters | 22 of 22 |
| Sections | 179, all linked from the table of contents |
| Dashboard pages described | 14 of 14, plus website detail (6 tabs) and the access key page |
| API endpoints documented | 6 of 6, plus `/up` |
| TrackFlow Artisan commands | 5 of 5 |
| Environment variables | Every variable in `config/` and `.env.example`; those no TrackFlow feature uses are grouped |
| Troubleshooting topics | 21, each with symptoms, cause, diagnosis, solution and confirmation |

## Features and pages inspected

Read from source: Overview, Analytics, Event manager, Event logs, Failed events, Queue, Websites, Integrations, Pixels & credentials, Event mapping, Tracking rules, Test events, API documentation, Settings; the browser SDK; the five platform adapters; ingestion, mapping, delivery, analytics, retention and access control.

## How it was checked

| Check | Method | Result |
|---|---|---|
| Routes | Compared with `php artisan route:list` | All documented routes exist; no API route is missing |
| Commands | Compared with `php artisan list` and `package.json` scripts | All exist |
| Environment variables | Compared with `env()` calls in `config/` and `.env.example`, both directions | No difference |
| Interface labels | Bold English text searched for in the source; the rest reviewed by hand | Remaining items are third-party page names, general terms or shortened labels |
| Code samples | JSON parsed; shell, PHP and plain JavaScript syntax-checked | No errors. Samples were not executed as part of this audit; HTML, React, Vue, SQL, nginx and Supervisor samples were read only |
| Internal links | Every link compared with its anchor | None broken |
| Secrets | Searched for token formats and for values from `.env` | None found |
| PDF | Fonts embedded; no replacement characters; every Latin term in the README found in the PDF text; pages reviewed as images | Passed |

## Integrations not verified live

No platform has yet accepted a live event from this installation.

| Platform | Status |
|---|---|
| Meta | A real test event reached Meta and was refused: the token had no access to the pixel |
| Google Ads | Mock tests only; needs OAuth credentials |
| TikTok | Mock tests only; payload format comes from third-party documentation |
| Snapchat | Mock tests only |
| Webhook | Mock tests only; depends on the receiving endpoint |

Steps inside third-party consoles (Meta, Google, TikTok, Snapchat) were not walked through with a real account. Their menu names can change.

## Known limitations described in the manual

- No user accounts or roles; access is by network and one shared key.
- The website **Timezone** field is stored but not used. Reports use `TRACKFLOW_REPORTING_TIMEZONE`.
- Rules have no destination, priority or test control in the dashboard.
- Webhook method, payload structure and timeout are fixed.
- URL paths and page titles are not cleaned of health information, and the SDK cannot be switched off by URL.
- No failure alerts, built-in backup, consent banner, currency conversion, ad cost or ROAS reporting, mobile SDK or WordPress plugin.
- Minimum server resources are not stated because no load test was run.

## Files

- The earlier English README is kept as `docs/OVERVIEW.md`.
- Screenshots in `docs/images/` show demo data.
- No application code, database structure or configuration was changed.

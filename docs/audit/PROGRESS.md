# Progress

Prompt: `TRACKFLOW_PRODUCTION_PROMPT.md` (kept outside this repository, in the ERP project's `docs/`).
Branch: `production-readiness`. Nothing is pushed.

## Done
- Phase 0 and 1: baseline and audit.
- Phase 2: F01-F17 and F19-F21 fixed. F18 (database user) is an owner step.
- Phase 3: A1-A10, B11-B15, C16, C17.
- Phase 4: `trackflow:doctor`, `deploy/`, CI workflow, load test, JSON logs without personal data, CSP and security headers.
- Phase 5: verification, self-review and documentation. Results: `SST_AUDIT_REPORT_BN.md`, section 8.

## Next
- Owner steps in `PRODUCTION_CHECKLIST_BN.md`. Verdict: ready after listed owner steps.

## Decisions
- Uncommitted work at the start was committed as a snapshot after the owner said to continue.
- `config/app.php` timezone goes back to UTC (F01); reports use `TRACKFLOW_REPORTING_TIMEZONE`.
- Database `trackflow_test` was created for tests. The working database is never reset.
- Existing installations must not be locked out: login is required only once the first owner account exists. The first owner is created on the server, never in the browser.
- Healthcare mode still stores and sends IP address and user agent, because platforms require them. Each pixel can switch them off.
- ROAS is blended (all purchases / all spend). Missing exchange rates are reported, never guessed.
- One dependency added: `bacon/bacon-qr-code`, to draw the two-factor QR code without an outside service.
- Everything in `deploy/` runs as one user, `trackflow`, to avoid file ownership problems.
- Rollback does not touch the database. Migrations only add, and the old code was tested against a rolled-back schema.

## Not verified
- Live delivery to any platform, a real HTTPS server, real e-mail, `deploy.sh`, `rollback.sh` and the CI workflow (syntax checked only), WooCommerce's classic checkout.

## Open questions
- None that block work.

# Progress

Prompt: `TRACKFLOW_PRODUCTION_PROMPT.md` (kept outside this repository, in the ERP project's `docs/`).
Branch: `production-readiness`. Nothing is pushed.

## Done
- Phase 0 baseline and Phase 1 audit.

## Next
- Phase 2: fix F01–F20 (tests in `tests/Feature/AuditFindingsTest.php`).
- Phase 3: A1–A10, then B11–B15, then C16–C17. Phase 4, Phase 5.

## Decisions
- Uncommitted work at the start was committed as a snapshot after the owner said to continue. `docs/local-project-live-test.txt` is the owner's own file and stays untracked.
- `config/app.php` timezone goes back to UTC (F01); the owner set `TRACKFLOW_REPORTING_TIMEZONE=Asia/Dhaka` for reports.
- Database `trackflow_test` was created for tests. The working database is never reset.
- Existing installations must not be locked out: login is required only once the first owner account exists.

## Open questions
- None that block work.

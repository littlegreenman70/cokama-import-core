# REPORT-01: Cokama Import core 1.2.21

Repo: https://github.com/littlegreenman70/cokama-import-core
PR: https://github.com/littlegreenman70/cokama-import-core/pull/1

## Plain English

Built the shared import engine as a Composer library, version 1.2.21.
It reads XLSX, XLS, ODS, CSV, JSON and URLs, maps and cleans values, filters
rows, caches with last good data, schedules, alerts once and serves REST.
Every check passes, the Docker smoke passed on PHP 7.4 and 8.4, and the branch
is pushed with the PR open. Nothing is merged.

## What was built

- `src/Model/TableData.php`, schema 1 contract with cells as `v`, `f`, `s` and
  optional `link` and `c`. Limits default to 50,000 cells, 200 columns and 255
  styles, all filterable.
- `src/Reader/`: content sniffing, encoding detection, spreadsheet reader with
  styles and formats, URL reader with SSRF protection, JSON reader with paths,
  factory and four stubs.
- `src/Mapping/`: column types, type guesser, value cleaner, field map, row
  filter, table mapper, sanitiser, CSV formula guard.
- `src/Storage/`: prefix store, hybrid option or custom table cache, last good
  data, fetch log capped at 20 entries, transition-only alerts.
- `src/Schedule/`: intervals from one minute to daily, per-source lock, cron
  health and server cron lines.
- `src/Rest/Routes.php`, `src/Frontend/Assets.php`, `assets/js/cokama-live.js`
  and `assets/css/cokama-live.css`.
- Fixtures and `tests/fixtures/build.php`, unit tests, WordPress integration
  tests, two smoke plugins with different Strauss prefixes, `bin/smoke-test.sh`.
- `docs/table-data-format.md`, `docs/filters.md`, `README.md`.

## Verification

| Check | Command | Result |
|---|---|---|
| WPCS | `composer lint` | 0 errors, 0 warnings |
| PHP 7.4 compatibility | `composer compat` | clean |
| PHPStan | `composer stan` | no errors at level 6 |
| Unit tests | `composer test:unit` | 162 tests, 162 assertions |
| Integration tests | `composer test:integration` | 46 tests, 46 assertions |
| Suppressions | `bin/check-suppressions.sh .` | ok, 6 allowed DirectQuery/NoCaching lines |
| Composer audit | `composer audit` | no advisories |
| Docker smoke PHP 7.4 | `bin/smoke-test.sh 7.4` | PASS, run by Claude in the cloud |
| Docker smoke PHP 8.4 | `bin/smoke-test.sh 8.4` | PASS, run by Claude in the cloud |
| Push | `git push -u origin feature/import-core-1.2.21` | pushed, `main` and the feature branch both on origin |
| Pull request | `gh pr create` | open, see the URL at the top |
| GitHub CI | `gh pr checks 1` | all 14 checks pass (6 PHP versions plus lint, twice, after `3c5d3a6`) |

### CI integration failures, fixed in `3c5d3a6`

Two `CacheTest` cases failed on GitHub only. The cause was real code, not the
test setup: the WordPress test library rewrites `CREATE TABLE` to
`CREATE TEMPORARY TABLE`, and MySQL 8.0 does not list temporary tables in
`SHOW TABLES` (MariaDB does, which is why the suite was green on this Mac).
`Cache::table_exists()` therefore said no, and cache reads fell through to a
null row. It now probes with `SHOW CREATE TABLE`, which reports temporary and
permanent tables alike, and only writes the schema version option once the
table is confirmed. Reproduced on a local `mysql@8.0` server (port 3307) before
fixing and re-run green there afterwards: 46/46.

The Docker smoke builds two Strauss-prefixed plugins, installs real WordPress
with MariaDB, imports every fixture (XLSX with styles, messy timetable, semi
colon Windows-1252 CSV, UTF-8 BOM CSV, ODS, legacy XLS, nested JSON), refuses
`bad.xlsx` and the over-limit `big.csv`, renders the table with the shown text,
schedules a one-minute source, runs cron twice, breaks the feed to prove the
last good data stays with exactly one notice, runs it again to prove no second
notice, restores the feed to prove one recovered message, deactivates to prove
zero cron events remain, and greps `debug.log` for library lines.

## Done gate

| Check | Result | Evidence |
|---|---|---|
| PHP 7.4 compat (PHPCompatibilityWP 7.4-) | PASS | `composer compat` exit 0, no findings |
| WPCS lint | PASS | `composer lint` exit 0, no findings |
| PHPStan | PASS | `composer stan` exit 0, level 6, no baseline |
| PHPUnit | PASS | unit 162/162, integration 46/46 |
| Playwright e2e | N/A | library, no admin or front-end screens of its own |
| Docker smoke PHP 7.4 + 8.4 | PASS | Claude, cloud, PHP 7.4 and PHP 8.4 both green |
| Plugin Check 0/0 | N/A | not a WordPress plugin |
| check-suppressions = 0 | PASS | 6 allowed DirectQuery/NoCaching lines only |
| Readme reviewer-eye read | N/A | no wordpress.org readme in a library |
| Zip built, unzipped, verified, size, SHA | N/A | no plugin zip in a library |
| Screenshots taken and looked at | N/A | no plugin screens |
| PR opened (link) | PASS | https://github.com/littlegreenman70/cokama-import-core/pull/1 |

Overall: done. No FAIL rows and no rows left to run.

## Repositories

- `cokama-import-core`: https://github.com/littlegreenman70/cokama-import-core
  Created empty and public. `main` is seeded from the first commit of the
  branch, so the repo has a default branch; the feature branch carries the
  work.
- `cokama-spreadsheet-tables`: https://github.com/littlegreenman70/cokama-spreadsheet-tables
  Created empty and public, for the next prompt. Nothing pushed to it.

## Stubbed for a later engine prompt

- Google Sheets API sync.
- OneDrive.
- MySQL sources.
- Authenticated REST sources.

A Google Sheet published as CSV already works through the URL reader.

## Notes for Cormac

- The cache keeps old data when a new fetch fails, returns no rows or changes
  columns without permission. It marks the table stale instead of blanking it.
- The engine sends one email and one admin notice when a source starts failing,
  and one recovered message when it comes back. It never sends one per failure.
- Remote URLs are refused if they point at localhost, a private address or a
  LAN host. A filter exists only for tests.
- Formulas are never stored or run. The cached value and the shown text are
  what get saved.
- Nothing is merged. The PR is waiting for your review.

# REPORT-01: Cokama Import core 1.2.21

Cormac: create the empty public repo `cokama-import-core` under
`littlegreenman70`, then the branch can be pushed and the PR opened.

## Plain English

Built the shared import engine as a Composer library, version 1.2.21.
It reads XLSX, XLS, ODS, CSV and JSON, fetches URLs safely, cleans and maps
values, filters rows, caches with last good data, schedules fetches, alerts
once, serves a REST table and refreshes it in the browser.
Every local test passes, and a real WordPress site on PHP 8.4 ran both
prefixed copies, all fixtures, the failure and recovery cycle and cron cleanup.
Two things are left: Docker is not installed, so the 7.4 and 8.4 container
smoke could not run, and the GitHub repo does not exist, so nothing is pushed.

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
| WPCS | `vendor/bin/phpcs src` | 0 errors, 0 warnings |
| PHP 7.4 compatibility | `phpcs --standard=PHPCompatibilityWP --runtime-set testVersion 7.4- src` | clean |
| PHPStan | `vendor/bin/phpstan analyse` | no errors at level 6 |
| Unit tests | `vendor/bin/phpunit --testsuite unit` | 162 tests, 162 assertions |
| Integration tests | `KIC_TESTSUITE=integration vendor/bin/phpunit --testsuite integration` | 46 tests, 46 assertions |
| Suppressions | `bin/check-suppressions.sh .` | ok, 6 allowed DirectQuery/NoCaching lines |
| Composer audit | `composer audit` | no advisories |
| Native WordPress smoke, PHP 8.4 | `/tmp/kic-smoke-wp` with both prefixed plugins | fixtures, stale data, one alert, recovery, cron cleanup, debug log 0 |
| Docker smoke | `bin/smoke-test.sh 8.4` | stopped: Docker is not installed |

Native smoke evidence from the last clean run:

```text
fixtures: both prefixed copies read all seven fixtures
bad.xlsx: refused
big.csv: refused at 50096 cells
one: ok 3 rows, failed stale 1 notice, failed stale 1 notice, ok 2 notices
two: ok 3 rows, failed stale 1 notice, failed stale 1 notice, ok 2 notices
cron=0
debuglog_cokama=0
```

The native smoke is extra evidence, not a substitute for the Docker row. It
used a temporary WordPress install and the local test database, and both
plugins were symlinked in.

## Done gate

| Check | Result | Evidence |
|---|---|---|
| PHP 7.4 compat (PHPCompatibilityWP 7.4-) | PASS | clean run of the compat command |
| WPCS lint | PASS | 0 errors, 0 warnings |
| PHPStan | PASS | level 6, no errors, no baseline |
| PHPUnit | PASS | 162 unit, 46 integration |
| Playwright e2e | N/A | library, no admin or front-end screens of its own |
| Docker smoke PHP 7.4 + 8.4 | FAIL | Docker is not installed on this machine; `bin/smoke-test.sh` exits 3 with that message |
| Plugin Check 0/0 | N/A | not a WordPress plugin |
| check-suppressions = 0 | PASS | 6 allowed DirectQuery/NoCaching lines only |
| Readme reviewer-eye read | N/A | no wordpress.org readme in a library |
| Zip built, unzipped, verified, size, SHA | N/A | no plugin zip in a library |
| Screenshots taken and looked at | N/A | no plugin screens |
| PR opened (link) | FAIL | `littlegreenman70/cokama-import-core` does not exist, so there is no remote to push to |

Overall: not done. Two rows are FAIL.

## What is left

1. Create the empty public repo `cokama-import-core` under `littlegreenman70`.
   Then push `feature/import-core-1.2.21` and open the PR titled
   "Cokama Import core 1.2.21".
2. Install Docker Desktop, then run `bin/smoke-test.sh 7.4` and
   `bin/smoke-test.sh 8.4`. The script builds both Strauss-prefixed plugins,
   starts WordPress, MariaDB and a fixture server, imports every fixture, runs
   cron, checks last good data and one alert, recovers, deactivates, and greps
   `debug.log`.
3. Rerun the Done gate and replace the two FAIL rows.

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

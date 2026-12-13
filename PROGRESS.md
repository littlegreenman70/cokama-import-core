# Progress

## Done

- Repository skeleton, branch `feature/import-core-1.2.21`, house rules copied.
- `composer.json` for `cokama/import-core` 1.2.21, PSR-4 `Cokama\Import\`, PHP `>=7.4`, PhpSpreadsheet `~1.30.0`, dev tools, scripts `lint`, `compat`, `stan`, `test`.
- `Version::VERSION = '1.2.21'`.
- `TableData` schema 1 with limits, normalisation, signatures, merges, row heights, styles, cells and `link`/currency fields.
- Readers: `SpreadsheetReader` (XLSX, XLS, ODS, CSV), `UrlReader`, `JsonReader`, `ReaderFactory`, content sniffing, encoding and delimiter detection, read filters and caps.
- Stubs throwing `NotImplementedException`: Google Sheets, OneDrive, database, REST.
- Column types, type guesser, value cleaner, field map, row filter, table mapper, sanitiser and CSV guard.
- Store, hybrid cache with last good data, fetch log, state-change alerts, scheduler, cron health.
- REST route with ETag and published check, live refresh JS/CSS, asset helper.
- Unit tests: 162 passing. Integration tests with the WordPress test library: 46 passing.
- WPCS, PHPCompatibilityWP 7.4-, PHPStan level 6 and suppression audit all clean.
- Fixtures and generator committed.
- Smoke plugin sources for two prefixed copies, `bin/smoke-test.sh`, native WordPress smoke on PHP 8.4 passed.
- Docs: table data format, filters. README with Composer and Strauss setup.

## Next

- Create `github.com/littlegreenman70/cokama-import-core`, push the branch and open the PR.
- Run `bin/smoke-test.sh 7.4` and `bin/smoke-test.sh 8.4` on a machine with Docker, then record both results.

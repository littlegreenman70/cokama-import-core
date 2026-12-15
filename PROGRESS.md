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
- Smoke plugin sources for two prefixed copies, `bin/smoke-test.sh`, Docker smoke
  passed on PHP 7.4 and PHP 8.4 (run by Claude in the cloud).
- Docs: table data format, filters. README with Composer and Strauss setup.
- `github.com/littlegreenman70/cokama-import-core` created and pushed: `main`
  seeded from the first commit, `feature/import-core-1.2.21` at `42c6473`.
- PR opened: https://github.com/littlegreenman70/cokama-import-core/pull/1

- CI fix (prompt 02): `Cache::table_exists()` uses `SHOW CREATE TABLE`, which sees temporary tables. Integration suite now passes on MySQL 8.0 (reproduced locally on mysql@8.0 port 3307) and MariaDB 12.3.

## Next

- Review and merge the PR when Cormac is ready. Nothing is merged by the agent.
- Prompt 02 builds `cokama-spreadsheet-tables`; the empty public repo exists at
  https://github.com/littlegreenman70/cokama-spreadsheet-tables

## Prompt 05: shared themes

- `Cokama\Import\Theme\Theme`: six family themes (Clean, Minimal, Striped, Bold, Dark, Soft cards), accent colour, token resolution, WCAG AA contrast maths and a plain-English warning. One filter, `cokama_import_themes`, lets an add-on add more.
- Unit tests cover the theme list, token completeness, AA pass for every theme at the default accent, a pale-accent warning, unknown-id fallback, accent token resolution, CSS prefixing and the contrast maths.

## Prompt 06

- CI: Subversion install no longer depends on the Microsoft apt index that 403s on Ubuntu 26.04.
## Prompt 07

- Fixed `bin/smoke-test.sh`: TCP MariaDB `SELECT 1` wait with 120-second timeout; here-string checks; offline `SMOKE_EXTRA` activates bundled plugins only.
- Added `accent-ink` theme token so a pale accent falls back to readable body text on headings and links.
- Next: green PR checks and merge by Cormac.

## Prompt 12

- Added shared capture helper in `tests/e2e/helpers/capture-helper.js` (hide-only Elementor licence overlay plus DOM/computed-style assertions) and `--local` smoke mode in `bin/smoke-test.sh`.
- Step 1 readers: `GoogleSheetsLinkReader`, `GoogleSheetsServiceAccountReader` (RS256 JWT via OpenSSL, cached token), `OneDriveLinkReader`, `MySqlReader` (table mode, guarded read-only query mode, read-only transaction, limit, disable constant), `RestJsonReader` (GET only, API key/header, JSON path, four pagination modes, page cap, SSRF guard), `MatrixBuilder`, `SecretBox`.
- Facade readers (`GoogleSheetsReader`, `OneDriveReader`, `DatabaseReader`, `RestReader`) now delegate to the real readers.
- Unit suite: 308 tests / 658 assertions passing; lint, compat (7.4), PHPStan and check-suppressions clean.
- Next: rebundle core into Spreadsheet Tables and Pro 1.2.21.

## Prompt 14

- Done: all core user-facing strings go through `Strings::get()`/`Strings::format()` with the consuming plugin text domain; added the shared glossary (`languages/GLOSSARY.md`), `bin/check-i18n.sh`, `bin/build-i18n.sh` and `composer i18n`.
- Done: core `.pot` and draft translation catalog prepared for bundling into the eight plugins (de_DE, fr_FR, es_ES, it_IT, nl_NL, 100% drafted, marked Cokama draft).
- Next for nightly review: full checks and verification of bundled core strings in each plugin's POT.

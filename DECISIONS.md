# Decisions

One line per judgement call, with the reason.

- 2026-12-13: GitHub repo `littlegreenman70/cokama-import-core` does not exist yet (checked with `gh repo view`), so the work is local on branch `feature/import-core-1.2.21`. Cormac needs to create the empty public repo before a push or PR can happen.
- 2026-12-13: Version 1.2.21 matches the rest of the Cokama Import suite, as the prompt directs.
- 2026-12-13: PhpSpreadsheet pinned to `~1.30.0` (installed 1.30.9) because 1.30.x is the last line that supports PHP 7.4. `composer audit` reports no advisories for the installed tree.
- 2026-12-13: PHPStan level 6 with no baseline. Opaque arrays are documented as `array<mixed>` rather than guessed shapes, so level 6 passes without inventing types that callers cannot rely on.
- 2026-12-13: WPCS ruleset excludes `WordPress.Security.EscapeOutput` for `src/`. The library never echoes; it throws exceptions and returns data, and consuming plugins escape at render time. This is a ruleset decision, not an inline suppression, and `bin/check-suppressions.sh` still reports 0.
- 2026-12-13: WPCS ruleset allows local filesystem calls (`file_get_contents`, `fopen`, `fclose`, `file_put_contents`, `unlink`) because readers open uploads and temporary files where WP_Filesystem is not loaded; remote reads still go through `wp_safe_remote_get`.
- 2026-12-13: `Support\Url` and `Support\Json` prefer `wp_parse_url` and `wp_json_encode` and fall back to the PHP functions so unit tests run without WordPress. The ruleset allows those two fallbacks.
- 2026-12-13: `WordPress.WP.CronInterval` is excluded because intervals come from `Scheduler::INTERVALS` and are validated, so the sniff cannot see a literal.
- 2026-12-13: Cache payloads up to 500 KB live in a non-autoloaded option; larger payloads go to `{$wpdb->prefix}{$prefix}import_cache`. This keeps `wp_options` small and avoids loading table data on every request.
- 2026-12-13: A fetch only replaces the cache when it parsed, has at least one row, and its column signature still matches, unless `allow_column_changes` is set. Otherwise the old table is kept and marked stale.
- 2026-12-13: Alerts fire on state transitions only (ok to failing, failing to ok), not once per failed fetch.
- 2026-12-13: URL fetches refuse `localhost`, `.local`, `.internal`, `.lan` and private or reserved addresses before the request. `cokama_import_allow_private_hosts` is the deliberate test opt-in.
- 2026-12-13: `ReaderInterface::read()` has no native return type for PHP 7.4 friendliness at the interface level; implementations declare `TableData` where useful. The four stubs declare `TableData` and throw `NotImplementedException`.
- 2026-12-13: `Scheduler::register_intervals()` adds `add_intervals()` as the `cron_schedules` callback. The public smoke test found that registering `register_intervals()` itself as a callback returns null; separating the filter callback fixed it.
- 2026-12-13: Source ids are validated to letters, numbers, hyphens and underscores, so fixture ids with dots are normalised in the smoke plugins.
- 2026-12-13: Docker is not installed on this machine, so `bin/smoke-test.sh` stops with a clear message. A native WordPress smoke test ran on PHP 8.4 with both prefixed copies and passed; PHP 7.4 was covered by PHPCompatibility only, not by a runtime smoke test.
- 2026-12-13: The local smoke test used a temporary WordPress install at `/tmp/kic-smoke-wp` and the local test database, not a live site. Plugins were symlinked into it, as the house rules require.
- 2026-12-13: `github.com/littlegreenman70/cokama-import-core` did not exist when the first prompt ran, so that prompt finished locally. Prompt 01b created it empty and public, then pushed.
- 2026-12-13: The repo had no `main`, so `main` was created at the branch's first commit (`2df051f`) and set as the default branch, exactly as prompt 01b directs. The feature branch keeps the full history and the PR diff is the six commits after that point.
- 2026-12-13: Claude's smoke-test fix `42c6473` was pushed unchanged. No history was rewritten and nothing was rebased.
- 2026-12-13: `cokama-spreadsheet-tables` was created empty and public for a later prompt. Nothing was pushed to it.
- 2026-12-13: `Cache::table_exists()` now uses `SHOW CREATE TABLE` instead of `SHOW TABLES LIKE`. The WordPress test library rewrites `CREATE TABLE` to `CREATE TEMPORARY TABLE`; MySQL 8.0 does not list temporary tables in `SHOW TABLES` (MariaDB does), so the CI-only failures were ours, not the test setup's. The same check also proves the table after `dbDelta()` before the schema version option is written, so a failed CREATE is retried rather than skipped.
- **Themes are tokens, not stylesheets.** A theme is a map of CSS custom properties plus a resolved accent. Every plugin writes its own CSS against those variables, so a theme keeps the same family look without the library shipping plugin markup or class names.
- **Six themes are always on, and the filter can only add.** `cokama_import_themes` lets Pro add a theme but never remove one, so no free theme can be locked away.
- **Text on the accent colour is chosen, not asked for.** `readable_on()` picks white or near-black, so a user accent never produces unreadable button text. The warning covers headings written in the accent and fixed theme pairs instead.
- **Contrast is checked in PHP, not only by eye.** The picker shows the same AA maths the tests use, so a colour that passes in the browser passes in CI.
- **PhpSpreadsheet is optional, not required.** It is now `suggest` plus a dev dependency, and every entry point that needs it checks for it first. That lets Timetables and Stock Ticker share `Theme`, `UrlReader` and `JsonReader` without shipping 10 MB of spreadsheet code they never call. Tables lists it explicitly in its own composer.json.
- **The spreadsheet reader is created on demand.** `UrlReader` used to build one in its constructor, which loaded PhpSpreadsheet even for a JSON feed. It is now made only when a spreadsheet is actually read.
- 2026-12-14: Prompt 06 CI fail was `apt-get update` exiting 100 because GitHub's `ubuntu-latest` image now includes a Microsoft apt source that 403s on Ubuntu 26.04. Subversion is still installed; the unused Microsoft source files are removed first so the update can succeed. Tests are not skipped.
- 2026-12-14: `accent-ink` is a resolved token, not a new user setting. When the chosen accent fails AA against the theme page or surface, headings and links use the theme's text colour so a pale yellow accent stays readable.
- 2026-12-15: `MySqlReader` executes user SQL through MySQL server-side prepared statements (`PREPARE ... FROM %s` via `$wpdb->prepare`, then `EXECUTE`) inside `START TRANSACTION READ ONLY`. This keeps dynamic SQL out of raw `$wpdb->query/get_results` (WPCS `PreparedSQL`) while MySQL itself enforces read-only execution.
- 2026-12-15: `MySqlReader` bans semicolons anywhere in a query, including string literals, as the simplest strict rule that prevents stacked statements; queries needing a literal semicolon are not supported in v1.
- 2026-12-15: Service-account private keys and REST API keys are encrypted by `SecretBox` (AES-256-CBC + HMAC-SHA256, key derived from WordPress salts) when stored, and error messages never echo key material.
- 2026-12-15: Private OneDrive/SharePoint (Microsoft app registration) is deferred; `OneDriveLinkReader` only supports shared links and returns the plain-English sign-in message when Microsoft serves a sign-in page.
- 2026-12-15: `GoogleSheetsServiceAccountReader` signs RS256 JWTs with OpenSSL directly (no Google SDK), caches access tokens with a 60-second safety window, and reads `values.get` for a tab/range.
- 2026-12-15: `RestJsonReader` supports GET only and routes every paginated URL through `UrlReader::validate_url()`, refusing non-HTTPS and private/LAN addresses (cap: 20 pages, 5000 records).

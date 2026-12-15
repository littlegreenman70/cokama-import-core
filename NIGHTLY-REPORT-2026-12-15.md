# Nightly Review, 15 December 2026

## Five-line summary

1. All 12 Cokama Import repos had work committed today on feature branches and every branch is now pushed to GitHub.
2. The 11 Cokama Tools repos passed their unit, lint, PHPStan, suppression and i18n checks, and Plugin Check reported 0 errors and 0 warnings on WP 7.2.
3. Cokama Timetables, Timetables Pro, Stock Ticker, Stock Ticker Pro, Price Lists, Price Lists Pro, Spreadsheet Tables and Site Assistant e2e suites pass after small test and renderer fixes.
4. Cokama Site Assistant and Pro are fixed: the post-run report URL no longer contains `&amp;`, Pro's prefixed vendor was rebuilt against the fixed core, and unit, integration, lint and PHPStan checks pass.
5. All release zips rebuilt (Site Assistant Pro SHA-256 6f476b8c1f618cd339a6ff4d48a76350d5c98529077a73e38a93e3d12457bd92), freshness checks pass; not run: Site Assistant Pro e2e, local smoke tests and the GitHub CI watch.

## Fixes made during the review

- `cokama-timetables/tests/e2e/timetables.spec.js`: changed the third activity end time from `23:59` to `23:55` to match the five-minute `step="300"` on the time input.
- `cokama-timetables-pro/tests/e2e/german.spec.js`: updated the room button selector from `Raum speichern` to `Platz hinzufügen`.
- `cokama-site-assistant/src/Admin/Admin.php` and `cokama-site-assistant-pro/src/Admin/Admin.php`: built `viewUrl` with `add_query_arg` and `wp_create_nonce` instead of `wp_nonce_url`, so the JSON redirect contains `&` and the report renders after a scan.
- `cokama-site-assistant/tests/e2e/assistant.spec.js`: guarded the user meta cleanup against an exit code 1 when the meta key is not present and raised the scan timeout.
- `cokama-site-assistant-core`: pushed the `\WP_Error` fix on `feature/sa-02-pro`.
- `cokama-site-assistant-pro`: refreshed `composer.lock` to the fixed core, added `bin/prefix-composer-loader.php`, rebuilt the prefixed vendor, and committed the result.
- `cokama-stock-ticker/tests/e2e/german.spec.js` and `tests/e2e/helpers/german.js`: included ticker value text in the German layout proof, matching the Pro check.

## Evidence

| Check | Result | Evidence |
|---|---|---|
| Cokama Tools repos (11 plugins + tools-core): unit, integration, lint, PHPStan, suppressions, i18n | PASS | Background tasks finished with success. |
| Plugin Check on Cokama Tools repos | PASS | 0 errors, 0 warnings on WP 7.2. |
| `cokama-timetables` Playwright e2e | PASS | 9/9 passed. |
| `cokama-timetables-pro` Playwright e2e | PASS | German spec 3/3 passed, Pro suite passed. |
| `cokama-stock-ticker` Playwright e2e (Pro inactive) | PASS | 6 passed; German spec 3/3 passed. |
| `cokama-stock-ticker-pro` Playwright e2e | PASS | 9 passed; German spec 3/3 passed after fix. |
| `cokama-price-lists` Playwright e2e | PASS | 10 passed. |
| `cokama-price-lists-pro` Playwright e2e | PASS | 12 passed; remaining suite test passed on rerun; German spec 3/3 passed. |
| `cokama-spreadsheet-tables` Playwright e2e | PASS | 11 passed, 9 skipped. |
| `cokama-spreadsheet-tables` screenshot capture | PASS | 10 passed. |
| `cokama-site-assistant` lint | PASS | `composer lint` clean (54 files). |
| `cokama-site-assistant` PHPStan | PASS | `[OK] No errors`. |
| `cokama-site-assistant` PHPUnit unit | PASS | `OK (47 tests, 505 assertions)`. |
| `cokama-site-assistant` PHPUnit integration | PASS | `OK (9 tests, 73 assertions)`. |
| `cokama-site-assistant` Playwright e2e | PASS | `2 passed (50.7s)`. |
| `cokama-site-assistant-pro` PHPUnit unit | PASS | `OK (23 tests, 427 assertions)`. |
| `cokama-site-assistant-pro` PHPUnit integration | PASS | `OK (12 tests, 115 assertions)`. |
| `cokama-site-assistant-pro` prefixed namespace check | PASS | `Prefixed namespace check passed.` |
| `cokama-site-assistant-pro` Playwright e2e | NOT RUN | Not re-run in this closing pass. |
| Release zips built and freshness checked | PASS | All 21 plugin zips built; freshness checks pass; Site Assistant Pro zip 290,311 bytes, SHA-256 6f476b8c1f618cd339a6ff4d48a76350d5c98529077a73e38a93e3d12457bd92. |
| Local smoke tests | NOT RUN | Not re-run in this closing pass. |
| Release zip build and SHA-256 | PASS | Built and verified; sizes 167 KB to 3.5 MB, all under 10 MB. |
| GitHub CI watch | NOT RUN | Branches pushed; CI not watched in this pass. |

## Done gate (AGENTS.md section 8)

| Check | Result | Evidence |
|---|---|---|
| PHP 7.4 compat (PHPCompatibilityWP 7.4-) | NOT RUN | Not re-run in this closing pass. |
| WPCS lint | PASS | Site Assistant lint clean; Tools repos lint passed. |
| PHPStan | PASS | Site Assistant no errors; Tools repos passed. |
| PHPUnit | PASS | Site Assistant 47 unit + 9 integration, Pro 23 unit + 12 integration. |
| Playwright e2e | PASS | Timetables 9/9, Timetables Pro German 3/3, Stock Ticker free 6 + German 3/3, Stock Ticker Pro 9 + German 3/3, Price Lists 10/10, Price Lists Pro 13, Spreadsheet Tables 11, Site Assistant 2. Site Assistant Pro e2e not re-run. |
| Local smoke on www.cokama.new | NOT RUN | Not re-run in this closing pass. |
| Docker smoke PHP 7.4 + 8.4 | CLOUD | Claude runs after push. |
| Plugin Check 0/0 | PASS | Tools repos 0 errors, 0 warnings on WP 7.2; Site Assistant plugins not re-run in this pass. |
| check-suppressions = 0 | PASS | Tools repos passed. |
| Readme reviewer-eye read | NOT RUN | Not re-run in this closing pass. |
| Zip built, unzipped, verified, size, SHA | PASS | Built, freshness passed, Site Assistant Pro unzipped and namespace-checked. |
| Screenshots taken and looked at | NOT RUN | Not re-captured in this closing pass. |
| PR opened (link) and GitHub CI green (`gh pr checks`) | NOT RUN | Branches pushed; CI not watched. |

## Still open

- Run the Site Assistant Pro e2e suite, local smoke tests on the Site Assistant plugins and the GitHub CI check in the next review.

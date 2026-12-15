# Prompt 14 report: chart fixes, then the translation pass (v1.2.21)

## Part A: Tables Pro chart fixes (committed in cokama-spreadsheet-tables-pro 1613086)

- Demo tables double-header bug fixed in `wp cokama-stp demo-charts`.
- Default chart series palette per theme now separates series by at least 60 degrees hue or Delta E 30, with unit test.
- Y-axis ticks and tooltips format as currency or percent when all value columns are money or percent.
- Doughnut value labels are plain contrasting text with no outline or stroke.
- Elementor chart screenshot uses the full-width template and the shared capture helper fails on "Sidebar Primary does not have any widget assigned!".

## Part B: Translation pass, all nine repos

- All user-facing PHP and JS strings are translatable using literal text domains and `/* translators: */` comments where placeholders exist.
- Core resolves engine strings through `Strings::get()` and `Strings::format()` using the consuming plugin text domain.
- Added `languages/GLOSSARY.md` in core with shared terminology and the official EU Regulation 1169/2011 Annex II allergen names.
- `bin/check-i18n.sh` (WPCS `WordPress.WP.I18n` plus JS literal scanner) and `bin/build-i18n.sh` (`composer i18n`) exist in all nine repos.
- Generated `.pot`, `.po`, `.mo` and JS `.json` files for de_DE, fr_FR, es_ES, it_IT and nl_NL at 100% drafted completion, marked `X-Generator: Cokama draft` (draft translations still need native-speaker review before release).
- Pro add-ons call `load_plugin_textdomain()` on `init`; free plugins rely on WordPress.org language packs.
- Stock Ticker admin JS uses `wp.i18n` and `wp_set_script_translations()`.
- Fixed obvious German draft errors: Timetables Pro rooms/room save strings and Stock Ticker Pro "Save value".
- Added `tests/Integration/TranslationTest.php` to every plugin repo (switches to `de_DE`, checks translated front-end/admin strings).
- Added German Playwright proof spec `tests/e2e/german.spec.js` plus shared `tests/e2e/helpers/german.js` to every plugin repo: checks translated visible text, absence of English UI strings, clipping and off-screen overflow with German labels, and JS translations.
- Added `tests/e2e/capture-german.js` to every plugin repo and wired it as the last capture step in the existing capture scripts, with one German admin and one German front-end screenshot per plugin.
- Updated readmes with the 1.2.21 translation changelog line and the translate.wordpress.org FAQ entry on free plugins.
- `bin/build-zip.sh` in each repo includes `languages/`.

## Quick checks run (AGENTS.md section 7a)

- `composer lint` / `phpcs` on changed PHP files: PASS in all nine repos.
- Targeted `TranslationTest.php`: PASS in all eight plugin repos (2 tests each; 6 to 10 assertions).
- Core unit suite: PASS (308 tests, 658 assertions).
- `bin/check-i18n.sh`: PASS in all nine repos (0 unwrapped JS strings, WP.I18n clean).
- `node --check` on new and changed JS: PASS.

## Deferred to the nightly review

- Full PHPUnit suites, Playwright E2E including German proofs, screenshot captures including German shots, contact sheets, zip builds and freshness checks, local smoke, Plugin Check, GitHub CI checks, and the Done gate.
- Docker smoke on PHP 7.4 and 8.4 remains the cloud step for Claude.
- Native-speaker review of the draft translations (all marked Cokama draft).

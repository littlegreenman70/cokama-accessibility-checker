# Progress

## 1.0.0 (27 Nov 2026)

- [x] Plugin skeleton from Health Check conventions (Strauss-bundled core, menu under iWorks Tools)
- [x] Tables, payload sanitiser, storage, dismissals
- [x] Scan, Pages (+ detail), Issues, Report, Dismissed, Overview screens
- [x] In-browser scanner (axe-core 4.14.1), resume, single-page check, row action, admin bar link
- [x] Front-end highlighter
- [x] WCAG 2.2 / EN 301 549 report
- [x] Uninstall (multisite aware)
- [x] Unit + integration tests, PHPCS, PHPStan, CI
- [x] Real-browser end-to-end check on PHP 7.4 + WP 6.5 and newer PHP/WP

## CI fixes (2026-11-27)

- [x] install-wp-tests.sh tag matching for WP 6.5 integration matrix

## 2026-11-28 final 1.0.0 pass
- Plural forms for report/issues/scan-finished strings; helpers + unit tests for count-of-1. `wp-i18n` for JS.
- Lint/analyse/unit/integration/build/Plugin Check re-run; zip refreshed in ~/Downloads.


## 2026-11-29 Check page fix (pre-1.2.18)
- [x] Url::for_scan www twin + path + scheme-less; inline field errors; admin/home mismatch notice; 30s iframe timeout; unit + AJAX tests

## 2026-11-29 version 1.2.18
- [x] Bumped Version header, constant, Stable tag, pot, changelog to 1.2.18

## 2026-11-29 version 1.2.19
- [x] Prefilled Check one page with the home URL when no direct page request is present.
- [x] Bumped Version header, constant, Stable tag, pot and changelog to 1.2.19

## 1.2.19 footer

- Pass site_page_url + service_line into shared core footer.

## 1.2.19 phpcs (2026-11-30 Europe/Dublin)

- PHP 8.3 quality: aligned Core::boot array arrows after site_page_url was added.

## v1.2.20 Cokama rename (2026-12-01 Europe/Dublin)

- Renamed to Cokama Accessibility Checker (`cokama-accessibility-checker`, `COKAMA_AC_`, `cokama_ac_`).
- Shared core 1.3.0 (`cokama/tools-core`).
- Path helpers use WordPress directory APIs. Output escaped late.

## 2026-12-01 (Prompt 15 follow-up)

- Require tagged `cokama/tools-core` ^1.3 so CI can resolve the renamed core on GitHub main.

## Prompt 15: translation pass (2026-12-15)

- Every PHP, JS and user-facing literal wrapped with gettext functions using the literal `cokama-accessibility-checker` domain, with `/* translators: */` comments and numbered placeholders where needed.
- `languages/cokama-accessibility-checker.pot` regenerated after the core domain rewrite so it includes bundled core strings.
- Draft `de_DE`, `fr_FR`, `es_ES`, `it_IT`, `nl_NL` `.po`, `.mo` and JS `.json` files added; `bin/build-i18n.sh` and `bin/build.php` include `languages/` in builds.
- `bin/check-i18n.sh` added and wired into CI; readme changelog and translate.wordpress.org FAQ entry added under 1.2.21.
- Translation proof PHPUnit integration test added; quick targeted run passed. Next: nightly review (full PHPUnit, Playwright, screenshots, local smoke, Plugin Check, zip build, CI checks).

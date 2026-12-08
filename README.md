# Cokama Accessibility Checker

Free full-site WordPress accessibility checker for [wordpress.org](https://wordpress.org/plugins/cokama-accessibility-checker/), built on [axe-core](https://github.com/dequelabs/axe-core) and [`cokama-tools-core`](https://github.com/littlegreenman70/cokama-tools-core).

## Requirements

- WordPress 6.5+
- PHP 7.4+ (code is written for 7.4; checked with PHPCompatibilityWP for 7.4 and up)
- Composer (development)

## How the scan works

1. **Scan tab** asks WordPress for the list of URLs (`cokama_ac_build_queue`): home, one sample of each template, and published content of the chosen post types. The list is stored in the `cokama_ac_queue` option so a scan can be resumed.
2. The browser loads each URL in a same-origin iframe with `?cokama_ac_scan=<nonce>` (which hides the admin bar for that request), injects the bundled `assets/vendor/axe-core/axe.min.js`, runs it with the WCAG 2.x A/AA tags (+ `best-practice` if enabled), trims the result and posts it to `cokama_ac_save_result`.
3. PHP validates the payload strictly (`Scan\PayloadSanitizer`) and stores it in three per-site tables: `{prefix}cokama_ac_pages`, `{prefix}cokama_ac_issues`, `{prefix}cokama_ac_dismissals`.

Nothing is sent outside the site.

## Local development

```bash
composer install
ln -sfn "$(pwd)" /opt/homebrew/var/www/www.iworks.new/wp-content/plugins/cokama-accessibility-checker
wp plugin activate cokama-accessibility-checker --path=/opt/homebrew/var/www/www.iworks.new
```

Core is resolved from the local path `../cokama-tools-core` in development and from the public GitHub VCS repo in CI.

```bash
composer lint
composer analyse
composer test:unit
bin/install-wp-tests.sh cokama_tests_ac root '' 127.0.0.1 latest
composer test:integration
composer build
```

Real-browser end-to-end checks (Playwright + Chromium) scan a throwaway site with known-broken pages, exercise dismiss/restore, the report and the highlighter, and run axe against the plugin's own admin screens:

```bash
WP=wp WP_CORE_DIR=/path/to/clean-wp-copies tests/e2e/setup.sh wp71 8071 cokama_ac_e2e
php -S 127.0.0.1:8071 -t /tmp/sites/wp71 &
cd tests/e2e && npm install && node run.js http://localhost:8071 local
```

## Updating axe-core

```bash
npm pack axe-core@<version> && tar xzf axe-core-<version>.tgz
cp package/axe.min.js package/LICENSE assets/vendor/axe-core/
```

Then bump `Plugin::AXE_VERSION`, the "Third-party libraries" section of `readme.txt`, and `Wcag::AUTOMATED` if the rule set changed.

## License

GPL-2.0-or-later. axe-core is MPL-2.0 (see `assets/vendor/axe-core/LICENSE`).

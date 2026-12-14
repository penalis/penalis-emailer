# AGENTS.md — Penalis Emailer

Repository instructions for AI agents working in this repository.

## Overview
- **Role:** Internal `wp-admin`-only bulk writer announcement plugin with draft autosave, WP-Cron queue processing, per-email throttling, retry backoff, CC support, and delivery history.
- **Language convention:** Use **English** across all UI copy, code, comments, tests, and documentation.
- **PHP standard:** Profile A WordPress coding standards (`phpcs.xml.dist`), tab indentation, `array()` syntax, `Penalis_Emailer_` prefixing.
- **Target roles:** `penalis_writer`, `author`, `contributor` (excluding `pending` and `suspended` accounts), managed from `Penalis Email` (`manage_options`).

## Architecture
- `penalis-emailer.php` — Plugin bootstrap, constants (`PENALIS_EMAILER_VERSION`, `PENALIS_EMAILER_BASENAME`), and class autoloader
- `includes/` — Core services (`class-config.php`, `class-database.php`, `class-service-container.php`, `class-email-sender.php`, `class-email-queue-processor.php`, `class-email-template.php`, `class-email-logger.php`)
- `includes/repositories/` & `includes/validators/` — Queue, history/draft, and input validation layers
- `includes/admin/` — Admin menu pages, views, and `wp_ajax_*` handlers
- `assets/js/admin.js` & `assets/css/admin.css` — Admin UI scripts (jQuery) and styles
- `tests/queue-worker.php` — Queue worker & concurrency lock regression tests
- `scripts/deploy-release.sh` — Atomic VPS release deploy script

## Verification Gates
```bash
composer check
find . -name '*.php' -not -path './vendor/*' -print0 | xargs -0 -n1 php -l
node --check assets/js/admin.js
bash -n scripts/deploy-release.sh
```

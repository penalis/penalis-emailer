# AGENTS.md — Penalis Emailer

Orientation for AI agents working on **Penalis Emailer**. Follow the workspace `AGENTS.md` for local/production environments and release authorization rules.

---

## 1. Overview & Language Convention

- **Role:** Internal `wp-admin`-only bulk writer announcement plugin with draft auto-save, WP-Cron queue processing, per-email throttling, exponential retry backoff, single-recipient CC support, and delivery history.
- **Language convention:** Use **English** across all UI copy (`wp-admin` screens, notices, emails), code, comments, tests, and documentation.
- **PHP standard:** Profile A WordPress coding standards (`phpcs.xml.dist`), tab indentation, `array()` syntax, `Penalis_Emailer_` class prefixing, no `extract()`, strict comparisons, and `wp_safe_redirect()`.

---

## 2. Architecture & File Map

- `penalis-emailer.php` — Plugin bootstrap, constants (`PENALIS_EMAILER_VERSION`, `PENALIS_EMAILER_BASENAME`), and `Penalis_Emailer_` autoloader
- `uninstall.php` — Opt-in cleanup only (`penalis_delete_data_on_uninstall`)
- `includes/` — Core services (`class-config.php`, `class-database.php`, `class-service-container.php`, `class-email-sender.php`, `class-email-queue-processor.php`, `class-email-template.php`, `class-email-logger.php`, `class-markdown-parser.php`)
- `includes/repositories/`, `includes/validators/`, `includes/interfaces/`, `includes/exceptions/` — Queue/history/draft DB repositories, input validation, contracts, and typed exceptions
- `includes/admin/` & `includes/admin/views/` — Admin menu pages (`Penalis Email`), `wp_ajax_*` handlers, and card templates (variables passed directly in method scope, never via `extract()`)
- `assets/js/admin.js` & `assets/css/admin.css` — Admin UI scripts (jQuery) and styles
- `tests/queue-worker.php` — Queue worker & concurrency lock regression tests
- `scripts/deploy-release.sh` — Atomic VPS release deploy script

---

## 3. Queue & Delivery Contracts

- **Eligible recipients:** `Penalis_Emailer_Config::get_eligible_user_query_args()` targets `penalis_writer`, `author`, and `contributor` accounts while excluding `pending` and `suspended` accounts (guarded for environments where `penalis-platform` is inactive).
- **Single-recipient CC:** CC selection is restricted to `administrator` and `editor` roles and ignored when sending to multiple primary recipients.
- **Async queue processing:** Queue batches run via WP-Cron under a non-blocking MySQL advisory lock (`GET_LOCK` / `RELEASE_LOCK`), plus a 5-minute watchdog event (`Penalis_Emailer_Config::QUEUE_WATCHDOG_HOOK`) to recover stalled schedules.

---

## 4. Security & Runtime Invariants

- **Admin-only surface:** Every admin page, form submission, and `wp_ajax_*` endpoint requires `manage_options` and nonce verification (`check_ajax_referer` / `wp_verify_nonce` with `wp_unslash()` + sanitization).
- **Safe redirects & escaping:** Use `wp_safe_redirect()`, `rawurlencode()`, `wp_strip_all_tags()`, and `wp_json_encode()`. Keep template HTML output properly escaped (only pre-rendered Markdown email HTML fragments inside `Penalis_Emailer_Email_Template::get_body_wrapper_html()` intentionally skip `esc_html`).
- **Opt-in uninstall:** Custom tables and plugin options are removed on uninstall only when explicitly enabled.

---

## 5. Verification Gates & Release Checklist

Run all checks from the plugin root before committing or tagging a release:

```bash
composer check
find . -name '*.php' -not -path './vendor/*' -print0 | xargs -0 -n1 php -l
node --check assets/js/admin.js
bash -n scripts/deploy-release.sh
```

Release checklist (only when explicitly asked):
1. Keep semantic version aligned across `penalis-emailer.php` (`Version:` header and `PENALIS_EMAILER_VERSION`) and `readme.txt` (`Stable tag:` + `== Changelog ==`).
2. Never commit, push, or touch production unless explicitly requested.

# Developer Guide

This document covers the architecture, file structure, key components, database schema, and configuration options for developers working on or extending **Penalis Emailer** (`v3.0.0+`).

## Architecture

The plugin follows clean architecture principles with five layers:

```text
┌─────────────────────────────────────────┐
│         Presentation Layer              │
│  (Admin Pages, Views, Assets)           │
├─────────────────────────────────────────┤
│         Application Layer               │
│  (Controllers, AJAX, Validators)        │
├─────────────────────────────────────────┤
│          Business Layer                 │
│  (Email Sender, Queue Processor,        │
│   Template, Markdown Parser)            │
├─────────────────────────────────────────┤
│           Data Layer                    │
│  (Repositories, Logger,                 │
│   Custom DB Tables)                     │
├─────────────────────────────────────────┤
│       Infrastructure Layer              │
│  (WordPress APIs, Service Container,    │
│   WP-Cron)                              │
└─────────────────────────────────────────┘
```

## File Structure

```text
penalis-emailer/
├── penalis-emailer.php                             # Plugin entry point, autoloader, DI setup, hooks
├── uninstall.php                                   # Opt-in cleanup on plugin deletion
├── readme.txt                                      # WordPress plugin readme & changelog
├── includes/
│   ├── class-config.php                            # Centralized configuration, roles, and active-user query helper
│   ├── class-database.php                          # Custom table schema, install, and v2 migration
│   ├── class-service-container.php                 # Reflection-based dependency injection container
│   ├── class-email-sender.php                      # Manual email enqueuer (pushes recipients into queue)
│   ├── class-email-queue-processor.php             # WP-Cron batch processor with throttling & retry backoff
│   ├── class-email-template.php                    # Responsive HTML email template & placeholder renderer
│   ├── class-email-logger.php                      # Manual email logging and draft facade
│   ├── class-markdown-parser.php                   # Email-safe Markdown to HTML converter
│   ├── admin/
│   │   ├── class-admin-interface.php               # Admin menu registration (Admin-only), form handlers, assets
│   │   ├── class-admin-page.php                    # Base page class (capability checks, localized nonces, notices)
│   │   ├── class-dashboard-page.php                # Dashboard overview with stats, recent activity, queue widgets
│   │   ├── class-compose-page.php                  # Compose email page with infinite scroll & CC support
│   │   ├── class-draft-page.php                    # Draft management page
│   │   ├── class-history-page.php                  # Manual email history page
│   │   ├── class-settings-page.php                 # Sender/Branding, Queue/Throttling, and Uninstall settings
│   │   ├── class-queue-monitor-page.php            # Queue monitor page
│   │   ├── class-ajax-handler.php                  # Admin AJAX endpoints
│   │   └── views/                                  # HTML view partials
│   │       ├── email-content-card.php
│   │       ├── email-details-card.php
│   │       ├── preview-modal.php
│   │       └── recipients-card.php
│   ├── validators/
│   │   └── class-email-validator.php               # Input validation rules
│   ├── repositories/
│   │   ├── class-email-log-db-repository.php       # DB-backed log & draft repository
│   │   ├── class-email-queue-repository.php        # Queue table CRUD
│   │   └── class-email-log-options-repository.php  # Legacy wp_options repository (unused, kept for reference)
│   ├── interfaces/
│   │   ├── interface-email-sender.php
│   │   ├── interface-email-template.php
│   │   ├── interface-email-validator.php
│   │   ├── interface-email-logger.php
│   │   ├── interface-markdown-parser.php
│   │   └── interface-email-log-repository.php
│   └── exceptions/
│       ├── class-penalis-exception.php
│       ├── class-validation-exception.php
│       ├── class-container-exception.php
│       ├── class-template-exception.php
│       ├── class-repository-exception.php
│       └── class-email-send-exception.php
└── assets/
    ├── css/admin.css
    └── js/admin.js
```

## Key Components

### Namespace Isolation & Autoloader

Since `v3.0.0`, all PHP classes, interfaces, and exceptions use the `Penalis_Emailer_` prefix to prevent class collisions with **Penalis Platform** (`Penalis_*`) and **Penalis Event** (`Penalis_Event_*`).

The custom `spl_autoload_register` in `penalis-emailer.php` maps `Penalis_Emailer_*` class names directly to files:

| Class name pattern | File location |
| --- | --- |
| `Penalis_Emailer_Exception` | `includes/exceptions/class-penalis-exception.php` |
| `Penalis_Emailer_(Admin\|Compose\|History\|Settings\|Ajax\|Dashboard\|Draft\|Queue)*` | `includes/admin/class-*.php` |
| `Penalis_Emailer_*_Interface` | `includes/interfaces/interface-*.php` |
| `Penalis_Emailer_*_Exception` | `includes/exceptions/class-*.php` |
| `Penalis_Emailer_*_Repository` | `includes/repositories/class-*.php` |
| `Penalis_Emailer_*_Validator` | `includes/validators/class-*.php` |
| Everything else | `includes/class-*.php` |

### Service Container

All core services, repositories, and admin pages are registered as singletons in `penalis-emailer.php` and resolved via reflection:

```php
$compose_page = penalis_emailer_get_service(Penalis_Emailer_Compose_Page::class);
```

### Database Manager (`class-database.php`)

Manages custom table creation, schema versioning (`SCHEMA_VERSION = '2.0.3'`), and legacy v1 `wp_options` migration via `dbDelta()`.

| Table | Purpose |
| --- | --- |
| `{prefix}penalis_email_log` | Completed manual email send records (legacy `automatic` rows preserved in DB but filtered out of v3 UI) |
| `{prefix}penalis_email_queue` | Per-recipient async send jobs |
| `{prefix}penalis_email_draft` | Saved drafts |

### Eligible Writers & Penalis Platform Compatibility

`Penalis_Emailer_Config::get_eligible_user_query_args()` centralizes recipient queries across `Compose_Page` and `Ajax_Handler`:

- Targets `Penalis_Emailer_Config::get_eligible_roles()` — default `['penalis_writer', 'author', 'contributor']`.
- Excludes users whose `_penalis_account_status` user meta is `pending` or `suspended`, while remaining compatible with legacy users without that meta key and with sites where `penalis-platform` is not active.

### Email Queue (`class-email-queue-processor.php`)

Processes queued manual emails in batches via WP-Cron (`penalis_process_email_queue`).

**Retry backoff schedule:**

| Attempt | Retry after |
| --- | --- |
| 1st failure | 5 minutes |
| 2nd failure | 15 minutes |
| Max attempts reached (default: 3) | Permanently failed |

## Data Flow

### Manual Email Send Flow

```text
Admin fills Compose form and clicks "Send Email"
  │
  ▼
Penalis_Emailer_Compose_Page::handle_submission()
  ├─ verify_security() — nonce + manage_options capability check
  ├─ sanitize_inputs() — wp_unslash, sanitize_text_field, wp_kses_post, intval
  └─ Penalis_Emailer_Email_Validator::validate_manual_email()
  │
  ▼
Penalis_Emailer_Email_Sender::send_manual_email()
  ├─ apply_filters('penalis_email_recipients', $user_ids)
  ├─ validate each user_id — skip invalid users
  ├─ generate job_id
  ├─ apply CC only when exactly 1 recipient is selected
  └─ Penalis_Emailer_Email_Queue_Repository::bulk_enqueue()
  │
  ▼
Penalis_Emailer_Email_Queue_Processor::schedule_next_run()
  └─ Schedule a near-term batch, moving an existing retry event earlier if needed
  │
  ▼
HTTP redirect with job_id in URL
  └─ JS QueueProgressHandler polls penalis_get_queue_status
  │
  ▼ (background via WP-Cron)
Penalis_Emailer_Email_Queue_Processor::process_batch()
  ├─ Acquire the nonblocking database lock for the queue worker
  ├─ Close interrupted claims as delivery unknown
  ├─ get_pending_batch(batch_size)
  ├─ For each item:
  │   ├─ Atomically claim the still-eligible attempt or skip the item
  │   ├─ render_flexible_email() — replace placeholders → parse Markdown → wrap HTML
  │   ├─ wp_mail() (with optional CC header)
  │   ├─ mark_sent() or mark_failed() with retry backoff
  │   └─ usleep(throttle_delay)
  ├─ maybe_log_completed_job() — writes consolidated entry to penalis_email_log
  └─ Release the worker lock and schedule the next eligible batch or retry
```

`penalis_check_email_queue_schedule` runs every five minutes through WP-Cron.
It restores a missing batch event if there are pending, retryable, or interrupted
items, including items queued before the update. `processing` rows left by an
interrupted worker move to `permanently_failed` with an unknown-delivery error.
The SMTP server may already have accepted those messages. Check the mail log
before deciding whether to resend them.

## Placeholder System

Placeholders are replaced before Markdown parsing in `Penalis_Emailer_Email_Template::replace_user_placeholders()`:

| Placeholder | Replaced with |
| --- | --- |
| `{USER_NAME}` | Recipient's `display_name` |
| `{USER_EMAIL}` | Recipient's `user_email` |
| `{USERNAME}` | Recipient's `user_login` |
| `{DATE}` | Current date (WordPress date format) |
| `{SITE_NAME}` | Blog name from WordPress settings |
| `{SITE_URL}` | Site home URL |

## Markdown Parser

`includes/class-markdown-parser.php` is a lightweight, email-safe parser outputting inline-styled HTML:

| Syntax | Output |
| --- | --- |
| `**text**` or `__text__` | `<strong>text</strong>` |
| `*text*` or `_text_` | `<em>text</em>` |
| `[link text](url)` | Inline-styled `<a>` |
| `[button: Text](url)` | Table-based HTML CTA button |
| `- item` or `* item` | `<ul><li>...</li></ul>` |
| `1. item` | `<ol><li>...</li></ol>` |
| Blank line | New `<p>` paragraph |
| Single line break | `<br>` |
| Bare `https://...` URL | Auto-linked `<a>` |

## Configuration

All constants live in `includes/class-config.php`. UI-configurable options are managed under **Penalis Email → Settings** (`admin.php?page=penalis-emailer-settings`) and **Queue Monitor**:

| Constant | Default | UI configurable | Description |
| --- | --- | --- | --- |
| `PAGE_SLUG` | `'penalis-email'` | No | Main admin menu slug |
| `SETTINGS_PAGE_SLUG` | `'penalis-emailer-settings'` | No | Settings submenu slug (avoids collision with `penalis-platform`'s legacy `penalis-email-settings` redirect) |
| `DEFAULT_FROM_NAME` | `'Penalis'` | Yes | Default sender display name |
| `DEFAULT_LOGO_URL` | Penalis logo URL | Yes | Email header logo URL |
| `ELIGIBLE_ROLES` | `['penalis_writer', 'author', 'contributor']` | Filter (`penalis_eligible_roles`) | Roles eligible as recipients |
| `CC_ELIGIBLE_ROLES` | `['administrator', 'editor']` | No | Roles eligible as CC recipients |
| `RECIPIENTS_INITIAL_LOAD` | `30` | No | Compose sidebar infinite-scroll batch size |
| `DEFAULT_QUEUE_BATCH_SIZE` | `30` | Yes | Emails sent per cron run (1–200) |
| `DEFAULT_QUEUE_THROTTLE_DELAY` | `500000` | Yes | Microseconds between emails in a batch (0–5000 ms in UI) |
| `DEFAULT_QUEUE_INTERVAL` | `60` | Yes | Seconds between consecutive cron batches (10–3600) |
| `DEFAULT_QUEUE_MAX_ATTEMPTS` | `3` | Yes | Max retry attempts before permanent failure (1–10) |
| `LOG_CLEANUP_KEEP_COUNT` | `100` | No | Bounded log retention count |

## Security

- **Capability checks:** All admin pages, `admin_post_*` handlers, and `wp_ajax_*` endpoints require `manage_options` (`Penalis_Emailer_Config::CAP_ADMIN`).
- **Nonce verification:** Enforced on every form submission and AJAX request.
- **Sanitization & escaping:** `wp_unslash()` + `sanitize_text_field()` / `wp_kses_post()` / `esc_url_raw()` on input; `esc_html()`, `esc_attr()`, `esc_url()` on output.
- **Prepared SQL:** All custom table queries use `$wpdb->prepare()`.

## Deployment

A pushed `vMAJOR.MINOR.PATCH` tag triggers `.github/workflows/release.yml`.
The workflow verifies version metadata, runs PHP lint and the queue worker
tests, publishes the runtime ZIP to GitHub Releases, and deploys that same ZIP
through the `production` environment. The ZIP contains `penalis-emailer.php`,
`uninstall.php`, `readme.txt`, `license.txt`, `includes/`, and `assets/`.

Configure `SSH_HOST`, `SSH_PORT`, `SSH_USER`, `SSH_PRIVATE_KEY`,
`SSH_KNOWN_HOSTS`, `REMOTE_BASE`, and `POST_DEPLOY_CMD` in the `production`
environment. Use a pinned SSH host key and a restricted deployment account
with write access to the plugin's release directory and passwordless sudo
for the post-deploy hook only.

For a first deployment, seed `$REMOTE_BASE/releases/penalis-emailer/` with
a copy of the installed plugin, point `current` to that copy, and make
`$REMOTE_BASE/public/wp-content/plugins/penalis-emailer` a symlink to `current`.
Preserve the existing plugin activation and keep the original directory as a
rollback copy. The workflow requires this layout before deploying.

The deploy script stages each version in its own directory and atomically
switches `current`. It invokes the shared PHP-FPM and WordPress cache hook,
then checks the public site's HTTP response without sending mail. If either
check fails, it restores the previous symlink target. It keeps the five newest
version directories and preserves the bootstrap snapshot. Plugin runtime
database upgrades, when present, are managed by the plugin. Switching the
code symlink does not revert database changes.

# Penalis Emailer

A WordPress plugin for composing and sending manual bulk email announcements to Penalis writers, featuring background queue processing, draft management, single-recipient CC support, and delivery history.

This plugin is developed for internal use at [Penalis](https://penalis.com). Transactional emails (registration, password reset, and editorial publication notifications) are handled by [Penalis Platform](https://github.com/penalis/penalis-platform); Penalis Emailer is dedicated exclusively to manual administrator-initiated emails.

## Why This Plugin Exists

Most WordPress email plugins focus on newsletter marketing or external SaaS sync.  
Penalis Emailer is built specifically for editorial teams that need to send clean, direct announcements to their WordPress writers:

- manual single or bulk writer communication
- background-safe delivery via WP-Cron with throttling and retry backoff
- draft collaboration with auto-save and audit attribution
- lightweight architecture with zero external dependencies and full compatibility alongside **Penalis Platform**

## Features

- **Manual Email Composer** — Markdown-based email editor with responsive HTML rendering, dynamic user placeholders, live preview modal, and single-recipient CC support (administrators & editors)
- **Active Writer Selection** — Targets `penalis_writer`, `author`, and `contributor` roles with AJAX search, infinite scroll, and role quick-select (**All**, **Writers**, **Authors**, **Contributors**), automatically excluding `pending` and `suspended` accounts
- **Background Queue System** — Sends emails asynchronously in configurable WP-Cron batches with per-email throttle delay and exponential retry backoff
- **Draft Management** — Auto-saves drafts every 60 seconds while composing and tracks who created, last edited, and sent each draft
- **Queue Monitor** — Tracks active and recently completed jobs, allows cancelling running jobs, and surfaces WP-Cron health warnings
- **Email History** — Logs sent manual emails with recipient counts, recipient name tooltips, CC list, sender attribution, and bulk cleanup tools
- **Centralized Settings** — Configure Default From Name, Header Logo URL, Queue & Throttling parameters, and opt-in uninstall data deletion
- **Admin-Only Access** — Restricted to WordPress Administrators (`manage_options`)

## Requirements

- WordPress 6.6 or higher
- PHP 8.2 or higher (tested on PHP 8.4)
- No external dependencies required

## Installation

1. Download the latest ZIP from the [Releases](../../releases) page (or symlink into `wp-content/plugins/penalis-emailer` for local development)
2. In WordPress admin, go to **Plugins → Add New → Upload Plugin**, upload the ZIP, and click **Activate**
3. Configure an SMTP plugin (e.g., FluentSMTP or WP Mail SMTP) for reliable delivery
4. Review sender branding and queue throttling at **Penalis Email → Settings** (`admin.php?page=penalis-emailer-settings`)

## Usage

### Compose Email

Go to **Penalis Email → Compose Email**:

1. Enter the subject and sender display name (pre-filled from **Settings**)
2. Write the message in Markdown using optional placeholders (`{USER_NAME}`, `{USER_EMAIL}`, `{USERNAME}`, `{DATE}`, `{SITE_NAME}`, `{SITE_URL}`)
3. Select recipients from active writers (`penalis_writer`, `author`, `contributor`), and optionally add CC recipients when sending to a single user
4. Click **Preview** to inspect the rendered HTML, then click **Send Email**

Emails are queued and sent asynchronously in the background. A real-time progress banner tracks delivery status.

### Drafts

Go to **Penalis Email → Drafts** to manage saved drafts. Drafts auto-save every 60 seconds while composing and record who created, last edited, and sent them.

### Queue Monitor

Go to **Penalis Email → Queue Monitor** to monitor active jobs, inspect recently completed batches, cancel running jobs, and check WP-Cron health.

Temporary mail failures are retried when their backoff expires. A recurring
queue check restores missing batch events. If a worker stops during delivery,
the queue records that item as permanently failed with an unknown delivery
outcome. Check the mail log before resending to that recipient.

### Email History

Go to **Penalis Email → Email History** to review sent manual emails, inspect recipient lists and CC addresses, or clean up old entries in bulk.

### Settings

Go to **Penalis Email → Settings** (`admin.php?page=penalis-emailer-settings`) to configure:

- **Sender & Branding** — Default From Name and Header Logo URL
- **Queue & Throttling** — Batch Size, Throttle Delay (ms), Batch Interval (seconds), and Max Retry Attempts
- **Uninstall Settings** — Opt-in data deletion on plugin uninstall (disabled by default to prevent accidental data loss)

## Known Limitations

- WP-Cron (or a real server cron hitting `wp-cron.php`) must be active for queued emails to process
- Throughput depends on cron frequency, batch settings, and SMTP provider rate limits (default: 30 emails/minute)
- Designed for internal editorial/writer announcements rather than high-volume marketing campaigns

## Development & Quality Checks

```bash
# Install WPCS dev tooling (PHPCS)
composer install

# Run Profile A WPCS checks + queue worker regression tests
composer check

# PHP syntax lint across shipped & test PHP files
find . -name '*.php' -not -path './vendor/*' -print0 | xargs -0 -n1 php -l

# Validate admin JS & deploy script syntax
node --check assets/js/admin.js
bash -n scripts/deploy-release.sh
```

## Documentation

- [**Agent & Developer Orientation**](AGENTS.md) — class prefixing, queue contracts, security invariants, and verification gates.
- [**Developer Guide**](docs/developer-guide.md) — architecture, file structure, database schema, configuration, and production deployment.
- [**Hooks Reference**](docs/hooks.md) — active filters and actions with usage examples.
- [**Changelog**](readme.txt) — release history in WordPress `readme.txt` format.

## License

GPL v2 or later. See [license.txt](./license.txt) for details.

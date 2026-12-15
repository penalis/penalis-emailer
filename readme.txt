=== Penalis Emailer ===
Contributors: penalis
Tags: email, newsletter, writers, bulk-email, queue, markdown, admin
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 3.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Compose and send manual bulk email announcements to Penalis writers with background queue processing, drafts, CC support, and delivery history.

== Description ==

Penalis Emailer is an internal WordPress plugin built for [Penalis](https://penalis.com) to send manual announcements and editorial updates to registered writers (`penalis_writer`, `author`, and `contributor` roles). Transactional emails (registration, password reset, and editorial publication notices) are handled by **Penalis Platform**; Penalis Emailer focuses exclusively on administrator-initiated manual and bulk emails.

Key features:

* **Manual Email Composer.** Two-column WordPress admin workspace with Markdown formatting, dynamic recipient placeholders (`{USER_NAME}`, `{USER_EMAIL}`, `{USERNAME}`, `{DATE}`, `{SITE_NAME}`, `{SITE_URL}`), live HTML preview modal, and single-recipient CC support for administrators and editors.
* **Smart Writer Selection.** Supports `penalis_writer`, `author`, and `contributor` roles with AJAX search, infinite scroll, and role-based quick-select buttons (**All**, **Writers**, **Authors**, **Contributors**). Automatically excludes accounts marked as `pending` or `suspended` by Penalis Platform.
* **Background Queue Processing.** Enqueues recipients into a dedicated database table and delivers emails asynchronously in configurable batches via WP-Cron with per-email throttling and exponential retry backoff (5 minutes, 15 minutes, then permanently failed).
* **Draft Management & Auto-Save.** Drafts are auto-saved every 60 seconds while composing and stored in a dedicated table with team transparency (created by, last edited by, and sent by).
* **Queue Monitor & Real-Time Progress.** Track active jobs with live progress banners, cancel running jobs without affecting already-sent emails, and inspect WP-Cron health.
* **Email History.** View sent manual emails with recipient counts, recipient names (with overflow tooltips), CC addresses, sender attribution, and bulk delete / clear tools.
* **Centralized Settings.** Configure Default From Name, Header Logo URL, Queue & Throttling parameters (batch size, throttle delay, batch interval, max retries), and opt-in data deletion on uninstall.
* **Namespace-Isolated Architecture.** All PHP classes use the `Penalis_Emailer_` prefix so the plugin runs cleanly alongside Penalis Platform, Penalis Event, and Penalis Login.

== Installation ==

1. Upload the `penalis-emailer` plugin folder to `wp-content/plugins/penalis-emailer/`, or install the release ZIP via **Plugins → Add New → Upload Plugin**.
2. Activate **Penalis Emailer** in **Plugins**.
3. Open **Penalis Email → Settings** (`admin.php?page=penalis-emailer-settings`) to review sender branding, queue throttling, and uninstall settings.
4. Configure an SMTP plugin (e.g., FluentSMTP or WP Mail SMTP) and ensure WP-Cron or a real server cron runs reliably for background queue processing.

Activation is non-destructive: it creates or upgrades three custom tables (`penalis_email_log`, `penalis_email_queue`, `penalis_email_draft`) via `dbDelta()`.

== Frequently Asked Questions ==

= Who can access Penalis Emailer? =

Starting from v3.0.0, Penalis Emailer is strictly **Administrator-only** (`manage_options`).

= Does Penalis Emailer send automatic emails when posts are published? =

No. Automatic post-publish notification emails were removed in v3.0.0 because transactional editorial emails are now handled by **Penalis Platform**.

= Which users appear in the recipients list? =

Active users with the `penalis_writer`, `author`, or `contributor` role. Accounts with `_penalis_account_status` set to `pending` or `suspended` are automatically excluded. You can customize the eligible roles via the `penalis_eligible_roles` filter.

= Does it work with SMTP plugins? =

Yes. Penalis Emailer sends all messages through WordPress's native `wp_mail()`, making it compatible with any SMTP plugin.

= What happens if an email fails to send? =

Failed queue items are automatically retried with exponential backoff (5 minutes, then 15 minutes) up to the configured max retry attempts (default: 3), after which they are marked permanently failed. You can inspect failures in **Penalis Email → Queue Monitor**.

= What happens when I delete the plugin? =

By default, all database tables, logs, drafts, and settings are preserved so reinstalling or updating never causes accidental data loss. To remove all data on uninstall, explicitly enable **Delete all plugin data when uninstalling** under **Penalis Email → Settings**.

== Changelog ==

= 3.0.3 =
* Define PENALIS_EMAILER_BASENAME for Penalis Guard MU-plugin compatibility.
* Raise Requires PHP to 8.2, enforce WordPress Coding Standards via Composer, add CI verification workflow, and align repository documentation.

= 3.0.2 =
* Fix: Keep scheduled retries running after temporary mail failures and recover missing queue schedules.
* Fix: Serialize batch workers and claim each delivery attempt atomically. Flag interrupted deliveries for manual review to avoid unsafe resends.
* Maintenance: Deploy tagged releases to production after automated checks, with rollback if post-deploy verification fails.

= 3.0.1 =
* Removed the hardcoded `From: <no-reply@domain>` email header from the queue processor so the sender email address is managed by the active WordPress/SMTP mailer (supporting default and fallback routing in plugins such as FluentSMTP).
* Preserved custom per-email sender display names via a temporary `wp_mail_from_name` filter (respecting custom `From:` headers injected through `penalis_email_headers`).
* Removed the unused `Penalis_Emailer_Config::get_from_email()` helper and updated the Settings description and hooks documentation.

= 3.0.0 =
* **Breaking:** Removed all automatic post-publish email features (`transition_post_status` hook, auto-email template editor, Automatic Emails history tab, post-meta tracking, and related AJAX/JS handlers). Transactional publish emails are now handled by Penalis Platform.
* **Breaking:** Renamed all PHP classes, interfaces, and exceptions from `Penalis_*` to `Penalis_Emailer_*` (and `penalis_get_service()` to `penalis_emailer_get_service()`) to eliminate class name collisions with Penalis Platform.
* **Breaking:** Restricted all plugin admin menus and pages to Administrators only (`manage_options`), removing limited Editor access.
* **Breaking:** Renamed the Settings admin page slug from `penalis-email-settings` to `penalis-emailer-settings` to avoid colliding with Penalis Platform's legacy email-settings redirect.
* Added `penalis_writer` to eligible recipient roles (`['penalis_writer', 'author', 'contributor']`) and added a **Writers** quick-select button in Compose Email.
* Added automatic exclusion of `pending` and `suspended` accounts (`_penalis_account_status`) from eligible recipient queries while keeping legacy accounts compatible.
* Redesigned **Penalis Email → Settings** with **Sender & Branding** (Default From Name, Header Logo URL), **Queue & Throttling** (Batch Size, Throttle Delay, Batch Interval, Max Retry Attempts), and **Uninstall Settings**.
* Updated Dashboard statistics cards to focus on **Manual Emails Sent**, **Recipients Reached**, and **Saved Drafts**.
* Simplified Email History to display manual email logs directly without tabs.

= 2.3.3 =
* Fixed a bug where clearing Automatic Email History did not clear `_penalis_email_sent` post meta.

= 2.3.2 =
* Fixed log cleanup deletion when entries share the same `sent_at` timestamp by pruning via primary key IDs.
* Enabled automatic log pruning after saving log entries to keep storage bounded at `LOG_CLEANUP_KEEP_COUNT` (100).

= 2.3.1 =
* Applied `wp_unslash()` before `wp_kses_post()` on email body inputs to prevent unwanted backslashes around quotes.
* Updated `Penalis_Database::tables_exist()` to use `$wpdb->prepare()` and `$wpdb->esc_like()`.

= 2.3.0 =
* Added CC (Carbon Copy) support for single-recipient manual emails (selectable from administrators and editors).
* Added `cc_emails` column across queue, log, and draft tables (schema version `2.0.3`).
* Added `penalis_get_cc_users` AJAX endpoint and `CC_ELIGIBLE_ROLES` config constant.

= 2.2.0 =
* Added opt-in Uninstall Settings (preserve data by default).
* Added limited Editor read-only access to Automatic Email History.

= 2.1.0 =
* Added Active Jobs and Recently Completed Jobs widgets to Dashboard.
* Added Placeholder & Formatting Guide card to Compose Email.
* Fixed "Sent By" column showing "Unknown" for queued emails.

= 2.0.0 =
* Introduced WP-Cron background email queue system with batching, throttling, retry backoff, and Queue Monitor.
* Migrated email logs and drafts from `wp_options` to dedicated custom database tables.
* Added Draft Management with 60-second auto-save and team attribution.
* Added AJAX infinite scroll and search for the Compose recipients sidebar.

= 1.3.3 =
* Added preheader text support and improved recipient overflow tooltips.

= 1.3.2 =
* Added cross-page AJAX bulk recipient selection ("All", "Authors", "Contributors").

= 1.3.0 =
* Added Dashboard landing page and pattern-based autoloader.

= 1.2.0 =
* Added dedicated Email History page with bulk delete and clear actions.

= 1.1.0 =
* Full architecture refactor introducing service container, repository pattern, validation, and exceptions.

= 1.0.0 =
* Initial release.

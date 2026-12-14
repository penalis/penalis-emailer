<?php
/**
 * Configuration Class
 *
 * Centralized configuration constants and settings for the plugin.
 * Eliminates magic strings and numbers throughout the codebase.
 *
 * @package Penalis_Emailer
 * @since 1.1.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Penalis_Emailer_Config
 *
 * Provides centralized configuration management.
 */
class Penalis_Emailer_Config {

    // Admin Page Settings
    const PAGE_SLUG          = 'penalis-email';
    const SETTINGS_PAGE_SLUG = 'penalis-emailer-settings';
    const USERS_PER_PAGE     = 20;

    // Capability constants (Admin-only since v3.0.0)
    const CAP_ADMIN = 'manage_options';

    // Uninstall settings
    const OPTION_KEY_DELETE_DATA_ON_UNINSTALL = 'penalis_delete_data_on_uninstall';

    // Recipients list in Compose page (infinite scroll batch size)
    const RECIPIENTS_INITIAL_LOAD = 30;

    // Legacy option key (kept for v2 migration only)
    const OPTION_KEY_MANUAL_LOG = 'penalis_manual_emails_log';

    // Sender & Branding Settings
    const DEFAULT_FROM_NAME            = 'Penalis';
    const DEFAULT_LOGO_URL             = 'https://penalis.com/wp-content/uploads/2021/01/logo-penalis.png';
    const OPTION_KEY_DEFAULT_FROM_NAME = 'penalis_emailer_default_from_name';
    const OPTION_KEY_LOGO_URL          = 'penalis_emailer_logo_url';

    // User Roles
    const ELIGIBLE_ROLES    = ['penalis_writer', 'author', 'contributor'];
    const CC_ELIGIBLE_ROLES = ['administrator', 'editor'];

    // Account statuses from penalis-platform excluded from recipient lists
    const EXCLUDED_ACCOUNT_STATUSES = ['pending', 'suspended'];

    // Log Settings
    const DEFAULT_LOG_LIMIT      = 50;
    const LOG_CLEANUP_KEEP_COUNT = 100;

    // Queue Settings
    const DEFAULT_QUEUE_BATCH_SIZE      = 30;     // emails per cron batch
    const DEFAULT_QUEUE_INTERVAL        = 60;     // seconds between batches
    const DEFAULT_QUEUE_MAX_ATTEMPTS    = 3;      // max retry attempts before permanent failure
    const DEFAULT_QUEUE_THROTTLE_DELAY  = 500000; // microseconds between emails (0.5 s)
    const OPTION_KEY_QUEUE_BATCH_SIZE   = 'penalis_queue_batch_size';
    const OPTION_KEY_QUEUE_INTERVAL     = 'penalis_queue_interval';
    const OPTION_KEY_QUEUE_MAX_ATTEMPTS = 'penalis_queue_max_attempts';
    const OPTION_KEY_QUEUE_THROTTLE     = 'penalis_queue_throttle_delay';

    // WP-Cron hook name
    const CRON_HOOK = 'penalis_process_email_queue';
    const QUEUE_WATCHDOG_HOOK = 'penalis_check_email_queue_schedule';
    const QUEUE_WATCHDOG_INTERVAL = 'penalis_email_queue_every_five_minutes';

    /**
     * Get default sender display name
     *
     * @return string
     */
    public static function get_default_from_name(): string {
        $saved = trim((string) get_option(self::OPTION_KEY_DEFAULT_FROM_NAME, ''));
        return $saved !== '' ? $saved : self::DEFAULT_FROM_NAME;
    }

    /**
     * Get logo URL with filter support
     *
     * @return string Logo URL
     */
    public static function get_logo_url(): string {
        $saved = trim((string) get_option(self::OPTION_KEY_LOGO_URL, ''));
        $url   = $saved !== '' ? $saved : self::DEFAULT_LOGO_URL;
        return (string) apply_filters('penalis_logo_url', $url);
    }

    /**
     * Get eligible user roles
     *
     * @return array Array of role names
     */
    public static function get_eligible_roles(): array {
        return (array) apply_filters('penalis_eligible_roles', self::ELIGIBLE_ROLES);
    }

    /**
     * Build WP_User_Query / get_users arguments for eligible active writers.
     *
     * Excludes accounts marked as pending or suspended by penalis-platform
     * while remaining safe when penalis-platform is inactive or for legacy users
     * without the _penalis_account_status meta key.
     *
     * @param array $overrides Additional or overriding query args.
     * @return array
     */
    public static function get_eligible_user_query_args(array $overrides = []): array {
        $base = [
            'role__in'   => self::get_eligible_roles(),
            'meta_query' => [
                'relation' => 'OR',
                [
                    'key'     => '_penalis_account_status',
                    'compare' => 'NOT EXISTS',
                ],
                [
                    'key'     => '_penalis_account_status',
                    'value'   => self::EXCLUDED_ACCOUNT_STATUSES,
                    'compare' => 'NOT IN',
                ],
            ],
        ];

        return array_merge($base, $overrides);
    }

    /**
     * Format a WordPress role slug into a readable English label.
     *
     * @param string $role Role slug.
     * @return string
     */
    public static function format_role_label(string $role): string {
        $map = [
            'penalis_writer' => 'Writer',
            'author'         => 'Author',
            'contributor'    => 'Contributor',
            'editor'         => 'Editor',
            'administrator'  => 'Administrator',
        ];
        if (isset($map[$role])) {
            return $map[$role];
        }
        return ucwords(str_replace(['_', '-'], ' ', $role));
    }

    /**
     * Get users per page for admin interface
     *
     * @return int Number of users per page
     */
    public static function get_users_per_page(): int {
        return (int) apply_filters('penalis_users_per_page', self::USERS_PER_PAGE);
    }

    /**
     * Get queue batch size (emails per cron run)
     *
     * @return int
     */
    public static function get_queue_batch_size(): int {
        return max(1, (int) get_option(self::OPTION_KEY_QUEUE_BATCH_SIZE, self::DEFAULT_QUEUE_BATCH_SIZE));
    }

    /**
     * Get queue processing interval in seconds
     *
     * @return int
     */
    public static function get_queue_interval(): int {
        return max(10, (int) get_option(self::OPTION_KEY_QUEUE_INTERVAL, self::DEFAULT_QUEUE_INTERVAL));
    }

    /**
     * Get maximum retry attempts before permanent failure
     *
     * @return int
     */
    public static function get_queue_max_attempts(): int {
        return max(1, (int) get_option(self::OPTION_KEY_QUEUE_MAX_ATTEMPTS, self::DEFAULT_QUEUE_MAX_ATTEMPTS));
    }

    /**
     * Get throttle delay between individual emails within a batch (microseconds).
     *
     * @return int Microseconds
     */
    public static function get_queue_throttle_delay(): int {
        return max(0, (int) get_option(self::OPTION_KEY_QUEUE_THROTTLE, self::DEFAULT_QUEUE_THROTTLE_DELAY));
    }
}

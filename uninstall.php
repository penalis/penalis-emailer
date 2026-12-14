<?php
/**
 * Plugin Uninstall
 *
 * Runs when the plugin is deleted from the WordPress admin.
 * Data deletion only occurs when the admin has explicitly enabled it
 * via Template Settings → Uninstall Settings. This prevents accidental
 * data loss when admins uninstall the plugin to re-upload a newer version.
 *
 * This file is executed by WordPress directly — NOT via include/require.
 * WordPress verifies WP_UNINSTALL_PLUGIN is defined before running this file,
 * which ensures it can only be triggered through the proper uninstall flow.
 *
 * @package Penalis_Emailer
 * @since 2.0.0
 */

// Prevent direct access — must be called by WordPress uninstall process.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Only delete data if the admin has explicitly opted in.
// Default is false — data is preserved unless the setting is turned on.
$penalis_emailer_delete_data = (bool) get_option( 'penalis_delete_data_on_uninstall', false );

if ( ! $penalis_emailer_delete_data ) {
	// Setting is OFF — preserve all data and exit cleanly.
	// The option itself is also left intact so it survives a reinstall.
	return;
}

// ============================================================================
// Admin has opted in — proceed with full data removal.
// ============================================================================

global $wpdb;

// 1. Drop custom tables.
$penalis_emailer_tables = array(
	$wpdb->prefix . 'penalis_email_log',
	$wpdb->prefix . 'penalis_email_queue',
	$wpdb->prefix . 'penalis_email_draft',
);

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Opt-in plugin uninstall drops plugin custom tables.
foreach ( $penalis_emailer_tables as $penalis_emailer_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$penalis_emailer_table}" );
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

// 2. Delete all plugin options.
$penalis_emailer_options = array(
	// Sender & branding settings (v3.0.0+).
	'penalis_emailer_default_from_name',
	'penalis_emailer_logo_url',

	// Legacy template settings (pre-v3.0.0).
	'penalis_auto_email_body',
	'penalis_auto_email_body_modified_time',
	'penalis_auto_email_body_modified_by',

	// Legacy log (wp_options based, pre-v2.0.0).
	'penalis_manual_emails_log',

	// Queue settings.
	'penalis_queue_batch_size',
	'penalis_queue_interval',
	'penalis_queue_max_attempts',
	'penalis_queue_throttle_delay',

	// Database schema version.
	'penalis_db_schema_version',
	'penalis_migration_v2_done',

	// Uninstall setting (deleted last).
	'penalis_delete_data_on_uninstall',
);

foreach ( $penalis_emailer_options as $penalis_emailer_option ) {
	delete_option( $penalis_emailer_option );
}

// 3. Delete post meta (email-sent tracking for automatic emails).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Opt-in plugin uninstall cleanup of legacy post meta.
$wpdb->delete(
	$wpdb->postmeta,
	array( 'meta_key' => '_penalis_email_sent' ),
	array( '%s' )
);
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key

// 4. Clear scheduled cron events
wp_clear_scheduled_hook( 'penalis_process_email_queue' );

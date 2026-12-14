<?php
/**
 * Plugin Name: Penalis Emailer
 * Plugin URI: https://github.com/penalis/penalis-emailer
 * Description: Compose and send manual bulk email announcements to Penalis writers with background queue processing, drafts, and delivery history
 * Version: 3.0.2
 * Requires at least: 6.6
 * Requires PHP: 8.2
 * Author: Penalis
 * Author URI: https://penalis.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: penalis-emailer
 *
 * @package Penalis_Emailer
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
define( 'PENALIS_EMAILER_VERSION', '3.0.2' );
define( 'PENALIS_EMAILER_PATH', plugin_dir_path( __FILE__ ) );
define( 'PENALIS_EMAILER_URL', plugin_dir_url( __FILE__ ) );
define( 'PENALIS_EMAILER_BASENAME', plugin_basename( __FILE__ ) );

// Autoload classes.
spl_autoload_register(
	function ( $fqcn ) {
		// Only handle classes with Penalis_Emailer_ prefix.
		$prefix = 'Penalis_Emailer_';
		if ( 0 !== strpos( $fqcn, $prefix ) ) {
			return;
		}

		// Remove prefix and convert to lowercase with dashes.
		$class_name = substr( $fqcn, strlen( $prefix ) );
		$class_file = strtolower( str_replace( '_', '-', $class_name ) );

		// Determine file type and path based on class name patterns.
		$file_path = null;

		if ( 'Exception' === $class_name ) {
			// Special case: Base Penalis_Emailer_Exception class.
			$file_path = PENALIS_EMAILER_PATH . 'includes/exceptions/class-penalis-exception.php';
		} elseif ( preg_match( '/^(Admin|Compose|History|Settings|Ajax|Dashboard|Draft|Queue)/', $class_name ) ) {
			// Admin classes (checked before interface check because Admin_Interface matches both).
			$file_path = PENALIS_EMAILER_PATH . 'includes/admin/class-' . $class_file . '.php';
		} elseif ( '_Interface' === substr( $class_name, -10 ) ) {
			// Interfaces end with _Interface.
			$interface_file = str_replace( '-interface', '', $class_file );
			$file_path      = PENALIS_EMAILER_PATH . 'includes/interfaces/interface-' . $interface_file . '.php';
		} elseif ( '_Exception' === substr( $class_name, -10 ) ) {
			// Exceptions end with _Exception.
			$file_path = PENALIS_EMAILER_PATH . 'includes/exceptions/class-' . $class_file . '.php';
		} elseif ( '_Repository' === substr( $class_name, -11 ) ) {
			// Repositories end with _Repository.
			$file_path = PENALIS_EMAILER_PATH . 'includes/repositories/class-' . $class_file . '.php';
		} elseif ( '_Validator' === substr( $class_name, -10 ) ) {
			// Validators end with _Validator.
			$file_path = PENALIS_EMAILER_PATH . 'includes/validators/class-' . $class_file . '.php';
		} else {
			// Default to includes directory.
			$file_path = PENALIS_EMAILER_PATH . 'includes/class-' . $class_file . '.php';
		}

		// Load the file if it exists.
		if ( $file_path && file_exists( $file_path ) ) {
			require_once $file_path;
		}
	}
);

/**
 * Initialize plugin services, database schema check, and hooks.
 *
 * @return void
 */
function penalis_emailer_init() {
	// Load config first (needed for constants used in container setup).
	require_once PENALIS_EMAILER_PATH . 'includes/class-config.php';

	// Run DB install/upgrade check on every load (cheap — only acts when version changes).
	require_once PENALIS_EMAILER_PATH . 'includes/class-database.php';
	$installed_schema = get_option( Penalis_Emailer_Database::SCHEMA_VERSION_OPTION, '0' );
	if ( version_compare( $installed_schema, Penalis_Emailer_Database::SCHEMA_VERSION, '<' ) ) {
		Penalis_Emailer_Database::install();
	}

	// All other classes will be autoloaded on-demand
	// Initialize Service Container and register singletons.
	$container = Penalis_Emailer_Service_Container::class;

	// Register core services as singletons.
	$container::singleton( Penalis_Emailer_Markdown_Parser::class );
	$container::singleton( Penalis_Emailer_Email_Template::class );
	$container::singleton( Penalis_Emailer_Email_Logger::class );
	$container::singleton( Penalis_Emailer_Email_Sender::class );
	$container::singleton( Penalis_Emailer_Email_Validator::class );

	// Register repositories as singletons
	// v2.0.0: Use DB-backed repository instead of wp_options.
	$container::bind(
		Penalis_Emailer_Email_Log_Repository_Interface::class,
		function () {
			return new Penalis_Emailer_Email_Log_DB_Repository();
		},
		true
	);

	// Queue repository (new in v2.0.0).
	$container::singleton( Penalis_Emailer_Email_Queue_Repository::class );

	// Register admin pages as singletons.
	$container::singleton( Penalis_Emailer_Dashboard_Page::class );
	$container::singleton( Penalis_Emailer_Compose_Page::class );
	$container::singleton( Penalis_Emailer_History_Page::class );
	$container::singleton( Penalis_Emailer_Settings_Page::class );
	$container::singleton( Penalis_Emailer_Draft_Page::class );
	$container::singleton( Penalis_Emailer_Ajax_Handler::class );
	$container::singleton( Penalis_Emailer_Queue_Monitor_Page::class );
	$container::singleton( Penalis_Emailer_Admin_Interface::class );

	// Get instances through container (with automatic dependency injection).
	$processor = $container::get( Penalis_Emailer_Email_Queue_Processor::class );
	$admin     = $container::get( Penalis_Emailer_Admin_Interface::class );

	// Register hooks.
	add_action( Penalis_Emailer_Config::CRON_HOOK, array( $processor, 'process_batch' ) );
	add_action( Penalis_Emailer_Config::QUEUE_WATCHDOG_HOOK, array( $processor, 'check_queue_schedule' ) );
	// phpcs:disable WordPress.WP.CronInterval.CronSchedulesInterval -- Intentional 5-minute watchdog to recover stalled email queue schedules.
	add_filter(
		'cron_schedules',
		function ( array $schedules ): array {
			$schedules[ Penalis_Emailer_Config::QUEUE_WATCHDOG_INTERVAL ] = array(
				'interval' => 5 * MINUTE_IN_SECONDS,
				'display'  => __( 'Every five minutes (Penalis Emailer)', 'penalis-emailer' ),
			);
			return $schedules;
		}
	);
	// phpcs:enable WordPress.WP.CronInterval.CronSchedulesInterval
	if ( ! wp_next_scheduled( Penalis_Emailer_Config::QUEUE_WATCHDOG_HOOK ) ) {
		wp_schedule_event( time() + 5, Penalis_Emailer_Config::QUEUE_WATCHDOG_INTERVAL, Penalis_Emailer_Config::QUEUE_WATCHDOG_HOOK );
	}
	$admin->register_hooks();
}
add_action( 'plugins_loaded', 'penalis_emailer_init' );

/**
 * Get service instance from container
 *
 * Helper function to retrieve services from the container.
 *
 * @param string $class_name Class name to retrieve.
 * @return object Instance of the requested class
 */
function penalis_emailer_get_service( string $class_name ) {
	return Penalis_Emailer_Service_Container::get( $class_name );
}

// ============================================================================
// Activation / Deactivation / Uninstall
// ============================================================================

/**
 * Plugin activation: create/upgrade DB tables and run migrations.
 */
function penalis_emailer_activate(): void {
	require_once PENALIS_EMAILER_PATH . 'includes/class-config.php';
	require_once PENALIS_EMAILER_PATH . 'includes/class-database.php';
	Penalis_Emailer_Database::install();
}
register_activation_hook( __FILE__, 'penalis_emailer_activate' );

/**
 * Plugin deactivation: clear scheduled cron events.
 */
function penalis_emailer_deactivate(): void {
	$timestamp = wp_next_scheduled( Penalis_Emailer_Config::CRON_HOOK );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, Penalis_Emailer_Config::CRON_HOOK );
	}
	wp_clear_scheduled_hook( Penalis_Emailer_Config::CRON_HOOK );
	wp_clear_scheduled_hook( Penalis_Emailer_Config::QUEUE_WATCHDOG_HOOK );
}
register_deactivation_hook( __FILE__, 'penalis_emailer_deactivate' );

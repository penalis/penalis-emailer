<?php
/**
 * Main Admin Interface Class
 *
 * Coordinates all admin pages and functionality.
 * Acts as the main entry point for the admin interface.
 *
 * @package Penalis_Emailer
 * @since 1.1.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Penalis_Emailer_Admin_Interface
 *
 * Main coordinator for admin interface.
 */
class Penalis_Emailer_Admin_Interface {

	/**
	 * Dashboard page instance
	 *
	 * @var Penalis_Emailer_Dashboard_Page
	 */
	private $dashboard_page;

	/**
	 * Compose page instance
	 *
	 * @var Penalis_Emailer_Compose_Page
	 */
	private $compose_page;

	/**
	 * History page instance
	 *
	 * @var Penalis_Emailer_History_Page
	 */
	private $history_page;

	/**
	 * Settings page instance
	 *
	 * @var Penalis_Emailer_Settings_Page
	 */
	private $settings_page;

	/**
	 * Draft page instance
	 *
	 * @var Penalis_Emailer_Draft_Page
	 */
	private $draft_page;

	/**
	 * AJAX handler instance
	 *
	 * @var Penalis_Emailer_Ajax_Handler
	 */
	private $ajax_handler;

	/**
	 * Queue monitor page instance
	 *
	 * @var Penalis_Emailer_Queue_Monitor_Page
	 */
	private $queue_monitor_page;

	/**
	 * Constructor
	 *
	 * @param Penalis_Emailer_Dashboard_Page     $dashboard_page     Dashboard page instance.
	 * @param Penalis_Emailer_Compose_Page       $compose_page       Compose page instance.
	 * @param Penalis_Emailer_History_Page       $history_page       History page instance.
	 * @param Penalis_Emailer_Settings_Page      $settings_page      Settings page instance.
	 * @param Penalis_Emailer_Draft_Page         $draft_page         Draft page instance.
	 * @param Penalis_Emailer_Ajax_Handler       $ajax_handler       AJAX handler instance.
	 * @param Penalis_Emailer_Queue_Monitor_Page $queue_monitor_page Queue monitor page instance.
	 */
	public function __construct(
		Penalis_Emailer_Dashboard_Page $dashboard_page,
		Penalis_Emailer_Compose_Page $compose_page,
		Penalis_Emailer_History_Page $history_page,
		Penalis_Emailer_Settings_Page $settings_page,
		Penalis_Emailer_Draft_Page $draft_page,
		Penalis_Emailer_Ajax_Handler $ajax_handler,
		Penalis_Emailer_Queue_Monitor_Page $queue_monitor_page
	) {
		$this->dashboard_page     = $dashboard_page;
		$this->compose_page       = $compose_page;
		$this->history_page       = $history_page;
		$this->settings_page      = $settings_page;
		$this->draft_page         = $draft_page;
		$this->ajax_handler       = $ajax_handler;
		$this->queue_monitor_page = $queue_monitor_page;
	}

	/**
	 * Register WordPress hooks
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		// Admin menu.
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );

		// Admin assets.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		// Form submissions.
		add_action( 'admin_post_penalis_send_email', array( $this->compose_page, 'handle_submission' ) );
		add_action( 'admin_post_penalis_send_draft', array( $this->draft_page, 'handle_send_draft' ) );
		add_action( 'admin_post_penalis_save_general_settings', array( $this->settings_page, 'handle_save_general_settings' ) );
		add_action( 'admin_post_penalis_save_uninstall_settings', array( $this->settings_page, 'handle_save_uninstall_settings' ) );

		// Admin notices - single handler for all pages.
		add_action( 'admin_notices', array( $this, 'show_admin_notices' ) );

		// AJAX handlers.
		$this->ajax_handler->register_hooks();
	}

	/**
	 * Add admin menu pages (Admin-only since v3.0.0)
	 *
	 * @return void
	 */
	public function add_admin_menu(): void {
		add_menu_page(
			__( 'Penalis Email', 'penalis-emailer' ),
			__( 'Penalis Email', 'penalis-emailer' ),
			Penalis_Emailer_Config::CAP_ADMIN,
			Penalis_Emailer_Config::PAGE_SLUG,
			array( $this, 'render_main_page' ),
			'dashicons-email',
			30
		);

		// Dashboard submenu (same slug as main page — replaces the auto-duplicate).
		add_submenu_page(
			Penalis_Emailer_Config::PAGE_SLUG,
			__( 'Dashboard', 'penalis-emailer' ),
			__( 'Dashboard', 'penalis-emailer' ),
			Penalis_Emailer_Config::CAP_ADMIN,
			Penalis_Emailer_Config::PAGE_SLUG,
			array( $this, 'render_main_page' )
		);

		// Compose Email submenu.
		add_submenu_page(
			Penalis_Emailer_Config::PAGE_SLUG,
			__( 'Compose Email', 'penalis-emailer' ),
			__( 'Compose Email', 'penalis-emailer' ),
			Penalis_Emailer_Config::CAP_ADMIN,
			'penalis-email-compose',
			array( $this->compose_page, 'render' )
		);

		// Draft Management submenu.
		add_submenu_page(
			Penalis_Emailer_Config::PAGE_SLUG,
			__( 'Draft Management', 'penalis-emailer' ),
			__( 'Drafts', 'penalis-emailer' ),
			Penalis_Emailer_Config::CAP_ADMIN,
			'penalis-email-drafts',
			array( $this->draft_page, 'render' )
		);

		// Email History submenu.
		add_submenu_page(
			Penalis_Emailer_Config::PAGE_SLUG,
			__( 'Email History', 'penalis-emailer' ),
			__( 'Email History', 'penalis-emailer' ),
			Penalis_Emailer_Config::CAP_ADMIN,
			'penalis-email-history',
			array( $this, 'render_history_page' )
		);

		// Settings submenu.
		add_submenu_page(
			Penalis_Emailer_Config::PAGE_SLUG,
			__( 'Penalis Email Settings', 'penalis-emailer' ),
			__( 'Settings', 'penalis-emailer' ),
			Penalis_Emailer_Config::CAP_ADMIN,
			Penalis_Emailer_Config::SETTINGS_PAGE_SLUG,
			array( $this->settings_page, 'render' )
		);

		// Queue Monitor submenu.
		add_submenu_page(
			Penalis_Emailer_Config::PAGE_SLUG,
			__( 'Queue Monitor', 'penalis-emailer' ),
			__( 'Queue Monitor', 'penalis-emailer' ),
			Penalis_Emailer_Config::CAP_ADMIN,
			'penalis-email-queue',
			array( $this->queue_monitor_page, 'render' )
		);
	}

	/**
	 * Render main page (Dashboard for admins, Access Denied for editors)
	 *
	 * @return void
	 */
	public function render_main_page(): void {
		if ( ! current_user_can( Penalis_Emailer_Config::CAP_ADMIN ) ) {
			$this->dashboard_page->render_no_access_page();
			return;
		}

		// Check if tab parameter exists.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET tab routing parameter.
		$tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : '';

		// Route to appropriate page.
		switch ( $tab ) {
			case 'settings':
				$this->settings_page->render();
				break;
			default:
				$this->dashboard_page->render();
				break;
		}
	}

	/**
	 * Render history page with tabs
	 *
	 * @return void
	 */
	public function render_history_page(): void {
		// Delegate to history page - it handles everything.
		$this->history_page->render();
	}

	/**
	 * Show admin notices from URL parameters
	 *
	 * @return void
	 */
	public function show_admin_notices(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only GET parameters for admin redirect notices.
		// Only show on our plugin pages.
		if ( ! isset( $_GET['page'] ) ) {
			return;
		}

		$our_pages = array(
			Penalis_Emailer_Config::PAGE_SLUG,
			'penalis-email-compose',
			'penalis-email-drafts',
			'penalis-email-history',
			Penalis_Emailer_Config::SETTINGS_PAGE_SLUG,
			'penalis-email-queue',
		);

		$current_page = sanitize_key( wp_unslash( $_GET['page'] ) );
		if ( ! in_array( $current_page, $our_pages, true ) ) {
			return;
		}

		// Check for notice parameters.
		if ( ! isset( $_GET['penalis_notice'] ) || ! isset( $_GET['penalis_type'] ) ) {
			return;
		}

		$message = sanitize_text_field( wp_unslash( $_GET['penalis_notice'] ) );
		$type    = sanitize_text_field( wp_unslash( $_GET['penalis_type'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$allowed_types = array( 'success', 'error', 'warning', 'info' );
		$type          = in_array( $type, $allowed_types, true ) ? $type : 'info';

		?>
		<div class="notice notice-<?php echo esc_attr( $type ); ?> is-dismissible">
			<p><?php echo esc_html( $message ); ?></p>
		</div>
		<?php
	}

	/**
	 * Enqueue admin assets
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_admin_assets( string $hook ): void {
		// Only load on our admin pages.
		$our_pages = array(
			'toplevel_page_' . Penalis_Emailer_Config::PAGE_SLUG,
			'penalis-email_page_penalis-email-compose',
			'penalis-email_page_penalis-email-drafts',
			'penalis-email_page_penalis-email-history',
			'penalis-email_page_' . Penalis_Emailer_Config::SETTINGS_PAGE_SLUG,
			'penalis-email_page_penalis-email-queue',
		);

		if ( ! in_array( $hook, $our_pages, true ) ) {
			return;
		}

		// Enqueue assets from base page class.
		$this->compose_page->enqueue_assets();
	}
}

<?php
/**
 * Base Admin Page Class
 *
 * Abstract base class for all admin pages in the plugin.
 * Provides common functionality like asset enqueuing, notices, and redirects.
 *
 * @package Penalis_Emailer
 * @since 1.1.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abstract Class Penalis_Emailer_Admin_Page
 *
 * Base class for admin pages with common functionality.
 */
abstract class Penalis_Emailer_Admin_Page {

	/**
	 * Page slug
	 *
	 * @var string
	 */
	protected $page_slug;

	/**
	 * Check if current user can access this page (admin only by default)
	 *
	 * @return bool
	 */
	protected function can_access(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Render a "no access" page for users without sufficient permissions.
	 *
	 * Displays a styled notice inside the normal WP admin chrome so the
	 * user understands the page exists but is restricted to administrators.
	 *
	 * @return void
	 */
	public function render_no_access_page(): void {
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Penalis Email', 'penalis-emailer' ); ?></h1>
			<div class="notice notice-error" style="margin-top: 20px;">
				<p>
					<strong><?php echo esc_html__( 'Access Denied', 'penalis-emailer' ); ?></strong><br>
					<?php echo esc_html__( 'You do not have permission to access this page. Please contact your site administrator.', 'penalis-emailer' ); ?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Verify security (nonce and capability)
	 *
	 * @param string $nonce_action Nonce action name.
	 * @param string $nonce_field  Nonce field name.
	 * @return bool
	 */
	protected function verify_security( string $nonce_action, string $nonce_field = 'nonce' ): bool {
		if ( ! isset( $_POST[ $nonce_field ] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce_field ] ) ), $nonce_action ) ) {
			return false;
		}

		return $this->can_access();
	}

	/**
	 * Display admin notice
	 *
	 * @param string $type    Notice type (success, error, warning, info).
	 * @param string $message Notice message.
	 * @return void
	 */
	protected function display_notice( string $type, string $message ): void {
		$allowed_types = array( 'success', 'error', 'warning', 'info' );
		$type          = in_array( $type, $allowed_types, true ) ? $type : 'info';

		?>
		<div class="notice notice-<?php echo esc_attr( $type ); ?> is-dismissible">
			<p><?php echo esc_html( $message ); ?></p>
		</div>
		<?php
	}

	/**
	 * Redirect with notice parameters
	 *
	 * @param string $page    Page slug to redirect to.
	 * @param string $type    Notice type.
	 * @param string $message Notice message.
	 * @return void
	 */
	protected function redirect_with_notice( string $page, string $type, string $message ): void {
		$redirect_url = add_query_arg(
			array(
				'page'           => $page,
				'penalis_notice' => rawurlencode( $message ),
				'penalis_type'   => $type,
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Show admin notices from URL parameters
	 *
	 * @return void
	 */
	public function show_admin_notices(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only GET parameters for admin redirect notices.
		if ( ! isset( $_GET['penalis_notice'] ) || ! isset( $_GET['penalis_type'] ) ) {
			return;
		}

		$message = sanitize_text_field( wp_unslash( $_GET['penalis_notice'] ) );
		$type    = sanitize_text_field( wp_unslash( $_GET['penalis_type'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$this->display_notice( $type, $message );
	}

	/**
	 * Enqueue admin assets (CSS and JavaScript)
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		// Enqueue CSS.
		wp_enqueue_style(
			'penalis-admin',
			PENALIS_EMAILER_URL . 'assets/css/admin.css',
			array(),
			PENALIS_EMAILER_VERSION
		);

		// Enqueue JavaScript.
		wp_enqueue_script(
			'penalis-admin',
			PENALIS_EMAILER_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			PENALIS_EMAILER_VERSION,
			true
		);

		// Localize script with data.
		wp_localize_script( 'penalis-admin', 'penalisAdmin', $this->get_localized_data() );
	}

	/**
	 * Get localized data for JavaScript
	 *
	 * @return array
	 */
	protected function get_localized_data(): array {
		return array(
			'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
			'siteUrl'         => home_url(),
			'siteName'        => get_bloginfo( 'name' ),
			'currentDate'     => date_i18n( get_option( 'date_format' ) ),
			'composeUrl'      => admin_url( 'admin.php?page=penalis-email-compose' ),
			'draftsUrl'       => admin_url( 'admin.php?page=penalis-email-drafts' ),
			'autosaveEnabled' => true, // Enable auto-save by default.
			'nonces'          => array(
				'preview'          => wp_create_nonce( 'penalis_preview_email' ),
				'getAllUserIds'    => wp_create_nonce( 'penalis_get_all_user_ids' ),
				'getUsersByRole'   => wp_create_nonce( 'penalis_get_users_by_role' ),
				'loadRecipients'   => wp_create_nonce( 'penalis_load_recipients' ),
				'bulkDeleteLogs'   => wp_create_nonce( 'penalis_bulk_delete_logs' ),
				'clearAllLogs'     => wp_create_nonce( 'penalis_clear_all_logs' ),
				'deleteDraft'      => wp_create_nonce( 'penalis_delete_draft' ),
				'bulkDeleteDrafts' => wp_create_nonce( 'penalis_bulk_delete_drafts' ),
				'sendDraftAjax'    => wp_create_nonce( 'penalis_send_draft_ajax' ),
				'autosaveDraft'    => wp_create_nonce( 'penalis_autosave_draft' ),
				'getQueueStatus'   => wp_create_nonce( 'penalis_get_queue_status' ),
				'getCcUsers'       => wp_create_nonce( 'penalis_get_cc_users' ),
			),
			'i18n'            => array(
				'selectRecipients'         => __( 'Please select at least one recipient.', 'penalis-emailer' ),
				'confirmSend'              => __( 'Are you sure you want to send this email?', 'penalis-emailer' ),
				'subject'                  => __( 'Subject', 'penalis-emailer' ),
				'recipients'               => __( 'Recipients', 'penalis-emailer' ),
				'users'                    => __( 'users', 'penalis-emailer' ),
				'enterBodyFirst'           => __( 'Please enter email body first.', 'penalis-emailer' ),
				'previewFailed'            => __( 'Failed to generate preview.', 'penalis-emailer' ),
				'confirmTestEmail'         => __( 'Send a test email to your admin email address?', 'penalis-emailer' ),
				'sending'                  => __( 'Sending...', 'penalis-emailer' ),
				'sendTestEmail'            => __( 'Send Test Email', 'penalis-emailer' ),
				'testEmailSent'            => __( 'Test email sent successfully! Check your inbox.', 'penalis-emailer' ),
				'testEmailFailed'          => __( 'Failed to send test email:', 'penalis-emailer' ),
				// User selection i18n.
				'selectingAllUsers'        => __( 'Selecting all users...', 'penalis-emailer' ),
				'selectingByRole'          => __( 'Selecting users...', 'penalis-emailer' ),
				'failedToLoadUsers'        => __( 'Failed to load all users. Please try again.', 'penalis-emailer' ),
				// Delete history i18n.
				'selectLogs'               => __( 'Please select at least one email log to delete.', 'penalis-emailer' ),
				/* translators: %d: number of selected email logs. */
				'confirmBulkDelete'        => __( 'Are you sure you want to delete %d email logs?', 'penalis-emailer' ),
				/* translators: %s: active email history tab label or filter. */
				'confirmClearAll'          => __( 'Are you sure you want to clear all %s email history? This action cannot be undone.', 'penalis-emailer' ),
				'confirmClearAllFinal'     => __( 'This will permanently delete all emails in this tab. Are you absolutely sure?', 'penalis-emailer' ),
				// Draft i18n.
				'selectDraft'              => __( 'Please select a draft to load.', 'penalis-emailer' ),
				'confirmClearDraft'        => __( 'Are you sure you want to clear this draft? Unsaved changes will be lost.', 'penalis-emailer' ),
				// Draft management i18n.
				'selectDrafts'             => __( 'Please select at least one draft to delete.', 'penalis-emailer' ),
				/* translators: %d: number of selected drafts. */
				'confirmBulkDeleteDrafts'  => __( 'Are you sure you want to delete %d draft(s)?', 'penalis-emailer' ),
				'confirmDeleteSingleDraft' => __( 'Are you sure you want to delete this draft?', 'penalis-emailer' ),
				'confirmSendDraft'         => __( 'Are you sure you want to send this draft? This will send emails to all selected recipients.', 'penalis-emailer' ),
				'sendingDraft'             => __( 'Sending...', 'penalis-emailer' ),
				// Auto-save i18n.
				'autoSaving'               => __( 'Auto-saving...', 'penalis-emailer' ),
				'autoSaved'                => __( 'Auto-saved at', 'penalis-emailer' ),
				'autoSaveFailed'           => __( 'Auto-save failed', 'penalis-emailer' ),
				// Queue i18n (v2.0.0).
				'emailsQueued'             => __( 'emails queued and will be sent in the background.', 'penalis-emailer' ),
				'queueProcessing'          => __( 'Sending in progress...', 'penalis-emailer' ),
				'queueCompleted'           => __( 'All emails sent successfully.', 'penalis-emailer' ),
				'queueCheckStatus'         => __( 'Check Status', 'penalis-emailer' ),
				// Recipients infinite scroll i18n.
				'loadingRecipients'        => __( 'Loading...', 'penalis-emailer' ),
				'noMoreRecipients'         => __( 'All users loaded.', 'penalis-emailer' ),
				'searchNoResults'          => __( 'No users found.', 'penalis-emailer' ),
				// CC field i18n.
				'ccNoResults'              => __( 'No matching admins or editors found.', 'penalis-emailer' ),
				'ccAllSelected'            => __( 'All eligible users already selected.', 'penalis-emailer' ),
			),
		);
	}

	/**
	 * Render the page (must be implemented by child classes)
	 *
	 * @return void
	 */
	abstract public function render(): void;
}

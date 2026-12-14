<?php
/**
 * Compose Email Page Class
 *
 * Handles the compose email tab in the admin interface.
 * Provides UI for manual email composition and sending.
 *
 * @package Penalis_Emailer
 * @since 1.1.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Penalis_Emailer_Compose_Page
 *
 * Manages the compose email interface.
 */
class Penalis_Emailer_Compose_Page extends Penalis_Emailer_Admin_Page {

	/**
	 * Email sender instance
	 *
	 * @var Penalis_Emailer_Email_Sender
	 */
	private $email_sender;

	/**
	 * Email validator instance
	 *
	 * @var Penalis_Emailer_Email_Validator
	 */
	private $validator;

	/**
	 * Email logger instance
	 *
	 * @var Penalis_Emailer_Email_Logger
	 */
	private $logger;

	/**
	 * Constructor
	 *
	 * @param Penalis_Emailer_Email_Sender    $email_sender Email sender instance.
	 * @param Penalis_Emailer_Email_Validator $validator    Email validator instance.
	 * @param Penalis_Emailer_Email_Logger    $logger       Email logger instance.
	 */
	public function __construct(
		Penalis_Emailer_Email_Sender $email_sender,
		Penalis_Emailer_Email_Validator $validator,
		Penalis_Emailer_Email_Logger $logger
	) {
		$this->email_sender = $email_sender;
		$this->validator    = $validator;
		$this->logger       = $logger;
		$this->page_slug    = 'penalis-email-compose';
	}

	/**
	 * Render compose email page
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! $this->can_access() ) {
			$this->render_no_access_page();
			return;
		}

		// Check if loading a draft.
		$draft_data = null;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET draft_id parameter for loading saved draft into composer.
		if ( isset( $_GET['draft_id'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$draft_id   = sanitize_text_field( wp_unslash( $_GET['draft_id'] ) );
			$draft_data = $this->logger->find_draft_by_id( $draft_id );
		}

		// v2.0.0: Only load the first batch — remaining users are loaded
		// via AJAX infinite scroll in the recipients sidebar.
		$batch_size  = Penalis_Emailer_Config::RECIPIENTS_INITIAL_LOAD;
		$users       = $this->get_eligible_users_batch( 0, $batch_size );
		$total_users = $this->get_total_users();
		$has_more    = $total_users > $batch_size;

		// Get all drafts for dropdown.
		$drafts = $this->logger->get_drafts( 50 );

		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Compose Email', 'penalis-emailer' ); ?></h1>

			<p class="description">
				<?php echo esc_html__( 'Manually send emails to authors and contributors to provide information or notifications.', 'penalis-emailer' ); ?>
			</p>
			
			<?php
			$this->render_form( $users, $total_users, $has_more, $drafts, $draft_data );
			$this->render_preview_modal();
			?>
		</div>
		<?php
	}

	/**
	 * Handle form submission
	 *
	 * @return void
	 */
	public function handle_submission(): void {
		// Verify security.
		if ( ! $this->verify_security( 'penalis_send_email', 'penalis_email_nonce' ) ) {
			wp_die( esc_html__( 'Security verification failed.', 'penalis-emailer' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified via $this->verify_security() above; array fields are sanitized individually inside sanitize_inputs().
		// Check if this is a save draft action.
		if ( isset( $_POST['action_type'] ) && 'save_draft' === sanitize_key( wp_unslash( $_POST['action_type'] ) ) ) {
			$this->handle_save_draft();
			return;
		}

		// Otherwise, handle normal send email.
		// Sanitize inputs.
		$sanitized = $this->sanitize_inputs( $_POST );

		// Validate using validator class.
		if ( ! $this->validator->validate_manual_email( $sanitized ) ) {
			$error_message = $this->validator->get_first_error();
			$this->redirect_with_notice( $this->page_slug, 'error', $error_message );
			return;
		}

		// Check if sending from draft.
		$draft_id = isset( $_POST['draft_id'] ) ? sanitize_text_field( wp_unslash( $_POST['draft_id'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		// Send emails.
		$results = $this->email_sender->send_manual_email(
			$sanitized['subject'],
			$sanitized['user_ids'],
			$sanitized['body'],
			$sanitized['from_name'],
			$sanitized['cc_emails']
		);

		// If sent from draft, delete the draft (log already created by send_manual_email).
		if ( ! empty( $draft_id ) ) {
			$this->logger->delete_draft( $draft_id );
		}

		// Prepare notice message.
		$this->handle_send_results( $results );
	}

	/**
	 * Handle save draft action
	 *
	 * @return void
	 */
	private function handle_save_draft(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Called only after $this->verify_security() in handle_submission(); fields are sanitized in sanitize_inputs().
		// Sanitize inputs.
		$sanitized = $this->sanitize_inputs( $_POST );

		// Validate draft (more lenient).
		if ( ! $this->validator->validate_draft( $sanitized ) ) {
			$error_message = $this->validator->get_first_error();
			$this->redirect_with_notice( $this->page_slug, 'error', $error_message );
			return;
		}

		// Check if updating existing draft.
		$draft_id = isset( $_POST['draft_id'] ) ? sanitize_text_field( wp_unslash( $_POST['draft_id'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		// Prepare draft data.
		$draft_data = array(
			'type'            => 'manual',
			'from_name'       => $sanitized['from_name'],
			'subject'         => $sanitized['subject'],
			'body'            => $sanitized['body'],
			'recipient_count' => count( $sanitized['user_ids'] ),
			'recipients'      => $sanitized['user_ids'],
			'cc_emails'       => $sanitized['cc_emails'],
		);

		// Save or update draft.
		if ( ! empty( $draft_id ) ) {
			// Update existing draft.
			$success = $this->logger->update_draft( $draft_id, $draft_data );
			$message = $success
				? __( 'Draft updated successfully.', 'penalis-emailer' )
				: __( 'Failed to update draft.', 'penalis-emailer' );
		} else {
			// Save new draft.
			$success = $this->logger->save_draft( $draft_data );
			$message = $success
				? __( 'Draft saved successfully.', 'penalis-emailer' )
				: __( 'Failed to save draft.', 'penalis-emailer' );
		}

		$type = $success ? 'success' : 'error';
		$this->redirect_with_notice( $this->page_slug, $type, $message );
	}

	/**
	 * Sanitize form inputs
	 *
	 * @param array $post_data Raw POST data.
	 * @return array Sanitized data
	 */
	private function sanitize_inputs( array $post_data ): array {
		// Parse CC user IDs and resolve to email addresses.
		$cc_emails_json = '';
		if ( isset( $post_data['cc_user_ids'] ) && is_array( $post_data['cc_user_ids'] ) ) {
			$cc_eligible_roles = Penalis_Emailer_Config::CC_ELIGIBLE_ROLES;
			$cc_email_list     = array();

			foreach ( $post_data['cc_user_ids'] as $cc_uid ) {
				$cc_user = get_userdata( (int) $cc_uid );
				if ( ! $cc_user || ! is_email( $cc_user->user_email ) ) {
					continue;
				}
				// Confirm user has a CC-eligible role.
				$user_roles = (array) $cc_user->roles;
				if ( ! array_intersect( $user_roles, $cc_eligible_roles ) ) {
					continue;
				}
				$cc_email_list[] = $cc_user->user_email;
			}

			if ( ! empty( $cc_email_list ) ) {
				$cc_emails_json = wp_json_encode( array_values( array_unique( $cc_email_list ) ) );
			}
		}

		return array(
			'from_name' => sanitize_text_field( $post_data['from_name'] ?? Penalis_Emailer_Config::get_default_from_name() ),
			'subject'   => sanitize_text_field( $post_data['subject'] ?? '' ),
			'body'      => wp_kses_post( wp_unslash( $post_data['body'] ?? '' ) ),
			'user_ids'  => isset( $post_data['user_ids'] ) && is_array( $post_data['user_ids'] )
				? array_map( 'intval', $post_data['user_ids'] )
				: array(),
			'cc_emails' => $cc_emails_json,
		);
	}



	/**
	 * Handle send results and redirect with appropriate notice
	 *
	 * Since v2.0.0, send_manual_email() is asynchronous — it enqueues
	 * recipients and returns immediately. The notice reflects this.
	 *
	 * @param array $results Send results from email sender.
	 * @return void
	 */
	private function handle_send_results( array $results ): void {
		$invalid_count = count( $results['failed'] );

		// Async path (v2.0.0+).
		if ( ! empty( $results['queued'] ) ) {
			if ( $results['success'] > 0 && 0 === $invalid_count ) {
				$message = sprintf(
					/* translators: %d: number of queued emails. */
					__( '%d email(s) have been queued and will be sent in the background.', 'penalis-emailer' ),
					$results['success']
				);
				$this->redirect_with_job( $this->page_slug, 'success', $message, $results['job_id'] );
			} elseif ( $results['success'] > 0 && $invalid_count > 0 ) {
				$message = sprintf(
					/* translators: 1: number of queued emails, 2: number of skipped recipients. */
					__( '%1$d email(s) queued. %2$d recipient(s) were skipped (invalid user or email).', 'penalis-emailer' ),
					$results['success'],
					$invalid_count
				);
				$this->redirect_with_job( $this->page_slug, 'warning', $message, $results['job_id'] );
			} else {
				$message = __( 'No valid recipients found. Please check your recipient list.', 'penalis-emailer' );
				$this->redirect_with_notice( $this->page_slug, 'error', $message );
			}
			return;
		}

		// Fallback: synchronous path (should not be reached in v2.0.0).
		if ( $results['success'] > 0 && empty( $results['failed'] ) ) {
			$message = sprintf(
				/* translators: %d: number of sent emails. */
				__( 'Successfully sent %d email(s).', 'penalis-emailer' ),
				$results['success']
			);
			$this->redirect_with_notice( $this->page_slug, 'success', $message );
		} elseif ( $results['success'] > 0 && ! empty( $results['failed'] ) ) {
			$message = sprintf(
				/* translators: 1: count of sent emails, 2: count of failed emails. */
				__( 'Sent %1$d email(s) successfully, but %2$d failed.', 'penalis-emailer' ),
				$results['success'],
				count( $results['failed'] )
			);
			$this->redirect_with_notice( $this->page_slug, 'warning', $message );
		} else {
			$message = __( 'Failed to send emails. Please check your configuration.', 'penalis-emailer' );
			$this->redirect_with_notice( $this->page_slug, 'error', $message );
		}
	}

	/**
	 * Redirect with notice and job_id for progress tracking
	 *
	 * @param string $page   Page slug.
	 * @param string $type   Notice type.
	 * @param string $message Notice message.
	 * @param string $job_id  Queue job ID.
	 * @return void
	 */
	private function redirect_with_job( string $page, string $type, string $message, string $job_id ): void {
		$redirect_url = add_query_arg(
			array(
				'page'           => $page,
				'penalis_notice' => rawurlencode( $message ),
				'penalis_type'   => $type,
				'penalis_job_id' => rawurlencode( $job_id ),
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Get total number of eligible users.
	 *
	 * @return int
	 */
	private function get_total_users(): int {
		$query = new WP_User_Query(
			Penalis_Emailer_Config::get_eligible_user_query_args(
				array(
					'count_total' => true,
					'number'      => 0,
				)
			)
		);
		return (int) $query->get_total();
	}

	/**
	 * Render the compose form
	 *
	 * @param array      $users       Initial batch of WP_User objects.
	 * @param int        $total_users Total number of eligible users.
	 * @param bool       $has_more    Whether more users exist beyond initial batch.
	 * @param array      $drafts      Array of draft entries.
	 * @param array|null $draft_data  Draft data if loading a draft.
	 * @return void
	 */
	private function render_form(
		array $users,
		int $total_users,
		bool $has_more,
		array $drafts = array(),
		?array $draft_data = null
	): void {
		// Extract draft data if available.
		$from_name           = $draft_data['from_name'] ?? Penalis_Emailer_Config::get_default_from_name();
		$subject             = $draft_data['subject'] ?? '';
		$body                = $draft_data['body'] ?? '';
		$selected_recipients = $draft_data['recipients'] ?? array();
		$draft_id            = $draft_data['id'] ?? '';
		// cc_emails from draft is an array (decoded by repository); keep as-is for the view.
		$draft_cc_emails = $draft_data['cc_emails'] ?? array();
		if ( ! is_array( $draft_cc_emails ) ) {
			$draft_cc_emails = array();
		}

		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="penalis-email-form">
			<?php wp_nonce_field( 'penalis_send_email', 'penalis_email_nonce' ); ?>
			<input type="hidden" name="action" value="penalis_send_email">
			<input type="hidden" name="action_type" id="action-type" value="send">
			<input type="hidden" name="draft_id" id="draft-id" value="<?php echo esc_attr( $draft_id ); ?>">
			
			<!-- 2-Column Layout -->
			<div class="penalis-compose-layout">
				<!-- Main Content (Left) -->
				<div class="penalis-main-content">
					
					<!-- Draft Management Section -->
					<?php if ( ! empty( $drafts ) || $draft_data ) : ?>
					<div class="penalis-form-card penalis-draft-card">
						<h3>
							<span class="dashicons dashicons-media-document"></span>
							<?php echo esc_html__( 'Draft Management', 'penalis-emailer' ); ?>
						</h3>
						
						<div class="penalis-draft-controls">
							<?php if ( ! empty( $drafts ) ) : ?>
							<div class="penalis-draft-select-group">
								<select id="load-draft-select" class="regular-text">
									<option value=""><?php echo esc_html__( '-- Select a draft --', 'penalis-emailer' ); ?></option>
									<?php foreach ( $drafts as $draft ) : ?>
										<option value="<?php echo esc_attr( $draft['id'] ); ?>" <?php selected( $draft_id, $draft['id'] ); ?>>
											<?php
											$draft_subject = ! empty( $draft['subject'] ) ? $draft['subject'] : __( '(No subject)', 'penalis-emailer' );
											echo esc_html( $draft_subject );
											?>
										</option>
									<?php endforeach; ?>
								</select>
								<button type="button" id="load-draft-btn" class="button">
									<?php echo esc_html__( 'Load', 'penalis-emailer' ); ?>
								</button>
							</div>
							<?php endif; ?>
							
							<?php if ( $draft_data ) : ?>
							<div class="penalis-draft-loaded">
								<span class="penalis-draft-status">
									<span class="dashicons dashicons-yes-alt"></span>
									<strong><?php echo esc_html__( 'Draft Loaded', 'penalis-emailer' ); ?></strong>
								</span>
								<button type="button" id="clear-draft-btn" class="button">
									<?php echo esc_html__( 'Clear', 'penalis-emailer' ); ?>
								</button>
							</div>
							<?php endif; ?>
						</div>
					</div>
					<?php endif; ?>
					
					<!-- Email Details Card -->
					<?php $this->render_email_details_card( $from_name, $subject, $draft_cc_emails ); ?>
					
					<!-- Email Content Card -->
					<?php $this->render_email_content_card( $body ); ?>
				</div>
				
				<!-- Sidebar (Right) - Actions & Recipients -->
				<div class="penalis-sidebar">
					<!-- Action Buttons (Invisible Card) -->
					<div class="penalis-actions-wrapper">
						<div class="penalis-actions-row">
							<button type="button" id="preview-email-btn" class="button button-secondary">
								<?php echo esc_html__( 'Preview', 'penalis-emailer' ); ?>
							</button>
							
							<button type="button" id="save-draft-btn" class="button button-secondary">
								<?php echo esc_html__( 'Save Draft', 'penalis-emailer' ); ?>
							</button>
						</div>
						
						<button type="submit" class="button button-primary penalis-btn-send-full">
							<?php echo esc_html__( 'Send to', 'penalis-emailer' ); ?>
							<strong id="main-selected-count">0</strong>
							<?php echo esc_html__( 'users', 'penalis-emailer' ); ?>
						</button>
					</div>
					
					<!-- Recipients Card -->
					<?php $this->render_recipients_card( $users, $total_users, $has_more, $selected_recipients ); ?>
				</div>
			</div>
		</form>
		<?php
	}

	/**
	 * Render email details card
	 *
	 * @param string $from_name   Default from name.
	 * @param string $subject     Default subject.
	 * @param array  $cc_emails   Array of pre-selected CC email addresses (from draft).
	 * @return void
	 */
	private function render_email_details_card( string $from_name = '', string $subject = '', array $cc_emails = array() ): void {
		if ( empty( $from_name ) ) {
			$from_name = Penalis_Emailer_Config::get_default_from_name();
		}

		require PENALIS_EMAILER_PATH . 'includes/admin/views/email-details-card.php';
	}

	/**
	 * Render email content card
	 *
	 * @param string $body Default body content.
	 * @return void
	 */
	private function render_email_content_card( string $body = '' ): void {
		require PENALIS_EMAILER_PATH . 'includes/admin/views/email-content-card.php';
	}

	/**
	 * Render recipients card
	 *
	 * @param array $users               Initial batch of WP_User objects.
	 * @param int   $total_users         Total number of eligible users.
	 * @param bool  $has_more            Whether more users exist beyond initial batch.
	 * @param array $selected_recipients Array of selected user IDs.
	 * @return void
	 */
	private function render_recipients_card(
		array $users,
		int $total_users,
		bool $has_more,
		array $selected_recipients = array()
	): void {
		require PENALIS_EMAILER_PATH . 'includes/admin/views/recipients-card.php';
	}

	/**
	 * Get a batch of eligible users by offset.
	 *
	 * Used for both the initial page render and AJAX load-more requests.
	 *
	 * @param int $offset Zero-based offset.
	 * @param int $number Number of users to fetch.
	 * @return array Array of WP_User objects
	 */
	public function get_eligible_users_batch( int $offset, int $number ): array {
		return get_users(
			Penalis_Emailer_Config::get_eligible_user_query_args(
				array(
					'number'  => $number,
					'offset'  => $offset,
					'orderby' => 'display_name',
					'order'   => 'ASC',
				)
			)
		);
	}

	/**
	 * Search eligible users by name or email.
	 *
	 * Used by the AJAX search endpoint.
	 *
	 * @param string $query  Search term.
	 * @param int    $number Max results to return.
	 * @return array Array of WP_User objects
	 */
	public function search_eligible_users( string $query, int $number = 50 ): array {
		return get_users(
			Penalis_Emailer_Config::get_eligible_user_query_args(
				array(
					'search'         => '*' . $query . '*',
					'search_columns' => array( 'display_name', 'user_email', 'user_login' ),
					'number'         => $number,
					'orderby'        => 'display_name',
					'order'          => 'ASC',
				)
			)
		);
	}

	/**
	 * Render preview modal
	 *
	 * @return void
	 */
	private function render_preview_modal(): void {
		require PENALIS_EMAILER_PATH . 'includes/admin/views/preview-modal.php';
	}
}

<?php
/**
 * AJAX Handler Class
 *
 * Handles all AJAX requests for the admin interface.
 * Centralizes AJAX logic for better organization and testability.
 *
 * @package Penalis_Emailer
 * @since 1.1.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Penalis_Emailer_Ajax_Handler
 *
 * Manages AJAX endpoints for admin functionality.
 */
class Penalis_Emailer_Ajax_Handler {

	/**
	 * Email template instance
	 *
	 * @var Penalis_Emailer_Email_Template
	 */
	private $email_template;

	/**
	 * Email logger instance
	 *
	 * @var Penalis_Emailer_Email_Logger
	 */
	private $email_logger;

	/**
	 * Queue repository instance
	 *
	 * @var Penalis_Emailer_Email_Queue_Repository
	 */
	private $queue;

	/**
	 * Compose page instance (used for recipient queries)
	 *
	 * @var Penalis_Emailer_Compose_Page
	 */
	private $compose_page;

	/**
	 * Constructor
	 *
	 * @param Penalis_Emailer_Email_Template         $email_template Email template instance.
	 * @param Penalis_Emailer_Email_Logger           $email_logger   Email logger instance.
	 * @param Penalis_Emailer_Email_Queue_Repository $queue          Queue repository instance.
	 * @param Penalis_Emailer_Compose_Page           $compose_page   Compose page instance.
	 */
	public function __construct(
		Penalis_Emailer_Email_Template $email_template,
		Penalis_Emailer_Email_Logger $email_logger,
		Penalis_Emailer_Email_Queue_Repository $queue,
		Penalis_Emailer_Compose_Page $compose_page
	) {
		$this->email_template = $email_template;
		$this->email_logger   = $email_logger;
		$this->queue          = $queue;
		$this->compose_page   = $compose_page;
	}

	/**
	 * Register AJAX hooks
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'wp_ajax_penalis_preview_email', array( $this, 'preview_email' ) );

		// User selection.
		add_action( 'wp_ajax_penalis_get_all_user_ids', array( $this, 'get_all_user_ids' ) );
		add_action( 'wp_ajax_penalis_get_users_by_role', array( $this, 'get_users_by_role' ) );
		add_action( 'wp_ajax_penalis_load_recipients', array( $this, 'load_recipients' ) );

		// CC user list.
		add_action( 'wp_ajax_penalis_get_cc_users', array( $this, 'get_cc_users' ) );

		// Delete actions.
		add_action( 'wp_ajax_penalis_bulk_delete_logs', array( $this, 'bulk_delete_logs' ) );
		add_action( 'wp_ajax_penalis_clear_all_logs', array( $this, 'clear_all_logs' ) );

		// Draft actions.
		add_action( 'wp_ajax_penalis_delete_draft', array( $this, 'delete_draft' ) );
		add_action( 'wp_ajax_penalis_bulk_delete_drafts', array( $this, 'bulk_delete_drafts' ) );
		add_action( 'wp_ajax_penalis_send_draft_ajax', array( $this, 'send_draft_ajax' ) );
		add_action( 'wp_ajax_penalis_autosave_draft', array( $this, 'autosave_draft' ) );

		// Queue status (v2.0.0).
		add_action( 'wp_ajax_penalis_get_queue_status', array( $this, 'get_queue_status' ) );
		add_action( 'wp_ajax_penalis_cancel_job', array( $this, 'cancel_job' ) );
	}

	/**
	 * AJAX handler for manual email preview
	 *
	 * @return void
	 */
	public function preview_email(): void {
		// Check nonce.
		check_ajax_referer( 'penalis_preview_email', 'nonce' );

		// Check capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'penalis-emailer' ) ) );
		}

		$body = isset( $_POST['body'] ) ? wp_kses_post( wp_unslash( $_POST['body'] ) ) : '';

		if ( empty( $body ) ) {
			wp_send_json_error( array( 'message' => __( 'Body is required', 'penalis-emailer' ) ) );
		}

		// Generate preview with sample user data.
		$sample_user_data = array(
			'display_name' => 'John Doe',
			'user_email'   => 'john@example.com',
			'user_login'   => 'johndoe',
		);

		$preview_html = $this->email_template->render_flexible_email( $body, $sample_user_data );

		wp_send_json_success( array( 'html' => $preview_html ) );
	}

	/**
	 * AJAX handler for getting all eligible user IDs
	 *
	 * @return void
	 */
	public function get_all_user_ids(): void {
		// Check nonce.
		check_ajax_referer( 'penalis_get_all_user_ids', 'nonce' );

		// Check capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'penalis-emailer' ) ) );
		}

		// Get all eligible active users.
		$args = Penalis_Emailer_Config::get_eligible_user_query_args(
			array(
				'fields'  => 'ID',
				'orderby' => 'display_name',
				'order'   => 'ASC',
			)
		);

		$user_ids = get_users( $args );

		wp_send_json_success(
			array(
				'user_ids' => $user_ids,
				'total'    => count( $user_ids ),
			)
		);
	}

	/**
	 * AJAX handler for getting user IDs by role
	 *
	 * @return void
	 */
	public function get_users_by_role(): void {
		// Check nonce.
		check_ajax_referer( 'penalis_get_users_by_role', 'nonce' );

		// Check capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'penalis-emailer' ) ) );
		}

		// Get and validate role.
		$role = isset( $_POST['role'] ) ? sanitize_text_field( wp_unslash( $_POST['role'] ) ) : '';

		$eligible_roles = Penalis_Emailer_Config::get_eligible_roles();
		if ( empty( $role ) || ! in_array( $role, $eligible_roles, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid role', 'penalis-emailer' ) ) );
		}

		// Get active users by role.
		$args = Penalis_Emailer_Config::get_eligible_user_query_args(
			array(
				'role__in' => array( $role ),
				'fields'   => 'ID',
				'orderby'  => 'display_name',
				'order'    => 'ASC',
			)
		);

		$user_ids = get_users( $args );

		wp_send_json_success(
			array(
				'user_ids' => $user_ids,
				'total'    => count( $user_ids ),
				'role'     => $role,
			)
		);
	}

	/**
	 * AJAX handler for bulk delete
	 *
	 * @return void
	 */
	public function bulk_delete_logs(): void {
		// Check nonce.
		check_ajax_referer( 'penalis_bulk_delete_logs', 'nonce' );

		// Check capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'penalis-emailer' ) ) );
		}

		$log_ids = isset( $_POST['log_ids'] ) && is_array( $_POST['log_ids'] )
			? array_map( 'sanitize_text_field', wp_unslash( $_POST['log_ids'] ) )
			: array();

		if ( empty( $log_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No logs selected', 'penalis-emailer' ) ) );
		}

		// Get repository.
		$repository = $this->email_logger->get_repository();

		$deleted_count = $repository->delete_multiple( $log_ids );

		wp_send_json_success(
			array(
				/* translators: %d: number of deleted email log entries. */
				'message'       => sprintf( __( '%d log entries deleted successfully', 'penalis-emailer' ), $deleted_count ),
				'deleted_count' => $deleted_count,
			)
		);
	}

	/**
	 * AJAX handler for clear all logs
	 *
	 * @return void
	 */
	public function clear_all_logs(): void {
		// Check nonce.
		check_ajax_referer( 'penalis_clear_all_logs', 'nonce' );

		// Check capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'penalis-emailer' ) ) );
		}

		$type = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : 'manual';

		// Validate type.
		if ( ! in_array( $type, array( 'all', 'manual' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid type', 'penalis-emailer' ) ) );
		}

		// Get repository.
		$repository = $this->email_logger->get_repository();

		$deleted_count = $repository->delete_by_type( $type );

		wp_send_json_success(
			array(
				/* translators: %d: number of deleted email log entries. */
				'message'       => sprintf( __( '%d log entries deleted successfully', 'penalis-emailer' ), $deleted_count ),
				'deleted_count' => $deleted_count,
			)
		);
	}

	/**
	 * AJAX handler for delete draft
	 *
	 * @return void
	 */
	public function delete_draft(): void {
		// Check nonce.
		check_ajax_referer( 'penalis_delete_draft', 'nonce' );

		// Check capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'penalis-emailer' ) ) );
		}

		$draft_id = isset( $_POST['draft_id'] ) ? sanitize_text_field( wp_unslash( $_POST['draft_id'] ) ) : '';

		if ( empty( $draft_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Draft ID is required', 'penalis-emailer' ) ) );
		}

		// Delete draft.
		$success = $this->email_logger->delete_draft( $draft_id );

		if ( $success ) {
			wp_send_json_success(
				array(
					'message' => __( 'Draft deleted successfully', 'penalis-emailer' ),
				)
			);
		} else {
			wp_send_json_error(
				array(
					'message' => __( 'Failed to delete draft', 'penalis-emailer' ),
				)
			);
		}
	}

	/**
	 * AJAX handler for bulk delete drafts
	 *
	 * @return void
	 */
	public function bulk_delete_drafts(): void {
		// Check nonce.
		check_ajax_referer( 'penalis_bulk_delete_drafts', 'nonce' );

		// Check capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'penalis-emailer' ) ) );
		}

		$draft_ids = isset( $_POST['draft_ids'] ) && is_array( $_POST['draft_ids'] )
			? array_map( 'sanitize_text_field', wp_unslash( $_POST['draft_ids'] ) )
			: array();

		if ( empty( $draft_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No drafts selected', 'penalis-emailer' ) ) );
		}

		// Delete each draft.
		$deleted_count = 0;
		foreach ( $draft_ids as $draft_id ) {
			if ( $this->email_logger->delete_draft( $draft_id ) ) {
				++$deleted_count;
			}
		}

		wp_send_json_success(
			array(
				/* translators: %d: number of deleted drafts. */
				'message'       => sprintf( __( '%d draft(s) deleted successfully', 'penalis-emailer' ), $deleted_count ),
				'deleted_count' => $deleted_count,
			)
		);
	}

	/**
	 * AJAX handler for sending a draft via AJAX.
	 *
	 * @return void
	 */
	public function send_draft_ajax(): void {
		// Check nonce.
		check_ajax_referer( 'penalis_send_draft_ajax', 'nonce' );

		// Check capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'penalis-emailer' ) ) );
		}

		$draft_id = isset( $_POST['draft_id'] ) ? sanitize_text_field( wp_unslash( $_POST['draft_id'] ) ) : '';

		if ( empty( $draft_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Draft ID is required', 'penalis-emailer' ) ) );
		}

		// Get draft.
		$draft = $this->email_logger->find_draft_by_id( $draft_id );

		if ( ! $draft ) {
			wp_send_json_error( array( 'message' => __( 'Draft not found', 'penalis-emailer' ) ) );
		}

		// Validate for sending (strict validation).
		$validator = new Penalis_Emailer_Email_Validator();
		if ( ! $validator->validate_manual_email( $draft ) ) {
			$error_message = $validator->get_first_error();
			wp_send_json_error( array( 'message' => $error_message ) );
		}

		// Get email sender.
		$email_sender = Penalis_Emailer_Service_Container::get( Penalis_Emailer_Email_Sender::class );

		// Resolve cc_emails from draft (array of emails, already decoded by repository).
		$draft_cc       = $draft['cc_emails'] ?? array();
		$cc_emails_json = ! empty( $draft_cc ) && is_array( $draft_cc )
			? wp_json_encode( array_values( $draft_cc ) )
			: '';

		// Send emails.
		$results = $email_sender->send_manual_email(
			$draft['subject'],
			$draft['recipients'],
			$draft['body'],
			$draft['from_name'],
			$cc_emails_json
		);

		// Delete draft after sending (log already created by send_manual_email).
		if ( $results['success'] > 0 ) {
			$this->email_logger->delete_draft( $draft_id );
		}

		// Return results.
		if ( ! empty( $results['queued'] ) ) {
			// Async path (v2.0.0+).
			if ( $results['success'] > 0 ) {
				$invalid_count = count( $results['failed'] );
				if ( $invalid_count > 0 ) {
					wp_send_json_success(
						array(
							'message' => sprintf(
								/* translators: 1: number of queued emails, 2: number of skipped recipients. */
								__( '%1$d email(s) queued from draft. %2$d recipient(s) skipped (invalid).', 'penalis-emailer' ),
								$results['success'],
								$invalid_count
							),
							'queued'  => true,
							'job_id'  => $results['job_id'],
						)
					);
				} else {
					wp_send_json_success(
						array(
							'message' => sprintf(
								/* translators: %d: number of queued emails from draft. */
								__( '%d email(s) from draft have been queued and will be sent in the background.', 'penalis-emailer' ),
								$results['success']
							),
							'queued'  => true,
							'job_id'  => $results['job_id'],
						)
					);
				}
			} else {
				wp_send_json_error(
					array(
						'message' => __( 'No valid recipients found in draft.', 'penalis-emailer' ),
					)
				);
			}
			return;
		}

		// Fallback: synchronous path.
		if ( $results['success'] > 0 && empty( $results['failed'] ) ) {
			wp_send_json_success(
				array(
					'message' => sprintf(
						/* translators: %d: number of sent emails from draft. */
						__( 'Successfully sent %d email(s) from draft.', 'penalis-emailer' ),
						$results['success']
					),
				)
			);
		} elseif ( $results['success'] > 0 && ! empty( $results['failed'] ) ) {
			wp_send_json_success(
				array(
					'message' => sprintf(
						/* translators: 1: number of sent emails, 2: number of failed emails. */
						__( 'Sent %1$d email(s) successfully, but %2$d failed.', 'penalis-emailer' ),
						$results['success'],
						count( $results['failed'] )
					),
				)
			);
		} else {
			wp_send_json_error(
				array(
					'message' => __( 'Failed to send emails. Please check your configuration.', 'penalis-emailer' ),
				)
			);
		}
	}

	/**
	 * AJAX handler for auto-save draft
	 *
	 * @return void
	 */
	public function autosave_draft(): void {
		// Check nonce.
		check_ajax_referer( 'penalis_autosave_draft', 'nonce' );

		// Check capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'penalis-emailer' ) ) );
		}

		// Get draft data.
		$draft_id  = isset( $_POST['draft_id'] ) ? sanitize_text_field( wp_unslash( $_POST['draft_id'] ) ) : '';
		$from_name = isset( $_POST['from_name'] ) ? sanitize_text_field( wp_unslash( $_POST['from_name'] ) ) : '';
		$subject   = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
		$body      = isset( $_POST['body'] ) ? wp_kses_post( wp_unslash( $_POST['body'] ) ) : '';
		$user_ids  = isset( $_POST['user_ids'] ) && is_array( $_POST['user_ids'] )
			? array_map( 'intval', wp_unslash( $_POST['user_ids'] ) )
			: array();

		// Resolve CC user IDs to email addresses.
		$cc_emails_json = '';
		if ( isset( $_POST['cc_user_ids'] ) && is_array( $_POST['cc_user_ids'] ) ) {
			$cc_eligible_roles = Penalis_Emailer_Config::CC_ELIGIBLE_ROLES;
			$cc_email_list     = array();
			$cc_user_ids       = array_map( 'intval', wp_unslash( $_POST['cc_user_ids'] ) );

			foreach ( $cc_user_ids as $cc_uid ) {
				$cc_user = get_userdata( (int) $cc_uid );
				if ( ! $cc_user || ! is_email( $cc_user->user_email ) ) {
					continue;
				}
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

		// Prepare draft data.
		$draft_data = array(
			'type'            => 'manual',
			'from_name'       => $from_name,
			'subject'         => $subject,
			'body'            => $body,
			'recipient_count' => count( $user_ids ),
			'recipients'      => $user_ids,
			'cc_emails'       => $cc_emails_json,
		);

		// Check if updating existing draft or creating new.
		if ( ! empty( $draft_id ) ) {
			// Update existing draft.
			$success = $this->email_logger->update_draft( $draft_id, $draft_data );

			if ( $success ) {
				wp_send_json_success(
					array(
						'message'   => __( 'Draft auto-saved', 'penalis-emailer' ),
						'draft_id'  => $draft_id,
						'timestamp' => time(),
					)
				);
			} else {
				wp_send_json_error(
					array(
						'message' => __( 'Failed to auto-save draft', 'penalis-emailer' ),
					)
				);
			}
		} else {
			// Create new draft.
			$success = $this->email_logger->save_draft( $draft_data );

			if ( $success ) {
				// Get the newly created draft to return its ID.
				$drafts       = $this->email_logger->get_drafts( 1 );
				$new_draft_id = ! empty( $drafts ) ? $drafts[0]['id'] : '';

				wp_send_json_success(
					array(
						'message'   => __( 'Draft auto-saved', 'penalis-emailer' ),
						'draft_id'  => $new_draft_id,
						'timestamp' => time(),
					)
				);
			} else {
				wp_send_json_error(
					array(
						'message' => __( 'Failed to auto-save draft', 'penalis-emailer' ),
					)
				);
			}
		}
	}

	/**
	 * AJAX handler for loading recipients (infinite scroll + search).
	 *
	 * Accepts:
	 *   offset  (int)    — zero-based offset for load-more
	 *   search  (string) — search term (triggers search mode, ignores offset)
	 *
	 * Returns an array of user HTML items ready to be appended to the list,
	 * plus a `has_more` flag so JS knows whether to keep the scroll observer.
	 *
	 * @return void
	 */
	public function load_recipients(): void {
		check_ajax_referer( 'penalis_load_recipients', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'penalis-emailer' ) ) );
		}

		$batch_size = Penalis_Emailer_Config::RECIPIENTS_INITIAL_LOAD;
		$search     = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$offset     = isset( $_POST['offset'] ) ? max( 0, (int) $_POST['offset'] ) : 0;

		if ( '' !== $search ) {
			// Search mode — return matching users, no offset.
			$users    = $this->compose_page->search_eligible_users( $search, 50 );
			$has_more = false; // Search always returns full result set (capped at 50).
		} else {
			// Load-more mode — return next batch by offset.
			$users    = $this->compose_page->get_eligible_users_batch( $offset, $batch_size );
			$total    = $this->get_total_eligible_users();
			$has_more = ( $offset + $batch_size ) < $total;
		}

		// Build HTML for each user item — same markup as recipients-card.php.
		$items_html = '';
		foreach ( $users as $user ) {
			$user_roles  = implode( ', ', array_map( array( Penalis_Emailer_Config::class, 'format_role_label' ), $user->roles ) );
			$items_html .= sprintf(
				'<label class="penalis-user-item" data-name="%s" data-email="%s" data-role="%s">'
				. '<input type="checkbox" name="user_ids[]" value="%d" class="user-checkbox">'
				. '<div class="penalis-user-info">'
				. '<div class="penalis-user-name">%s</div>'
				. '<div class="penalis-user-meta">'
				. '<span class="penalis-user-email">%s</span>'
				. '<span class="penalis-user-role">%s</span>'
				. '</div></div></label>',
				esc_attr( strtolower( $user->display_name ) ),
				esc_attr( strtolower( $user->user_email ) ),
				esc_attr( implode( ',', $user->roles ) ),
				$user->ID,
				esc_html( $user->display_name ),
				esc_html( $user->user_email ),
				esc_html( $user_roles )
			);
		}

		wp_send_json_success(
			array(
				'html'     => $items_html,
				'has_more' => $has_more,
				'count'    => count( $users ),
			)
		);
	}

	/**
	 * Get total count of eligible users.
	 *
	 * @return int
	 */
	private function get_total_eligible_users(): int {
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
	 * AJAX handler for queue job status polling (v2.0.0)
	 *
	 * Returns progress data for a specific job_id so the frontend
	 * can display a live progress indicator.
	 *
	 * @return void
	 */
	public function get_queue_status(): void {
		check_ajax_referer( 'penalis_get_queue_status', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'penalis-emailer' ) ) );
		}

		$job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';

		if ( empty( $job_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Job ID is required', 'penalis-emailer' ) ) );
		}

		$summary = $this->queue->get_job_summary( $job_id );

		wp_send_json_success( $summary );
	}

	/**
	 * AJAX handler for cancelling a queue job (v2.0.0)
	 *
	 * Deletes all pending/failed items for the given job_id.
	 * Already-sent items are left intact.
	 *
	 * @return void
	 */
	public function cancel_job(): void {
		check_ajax_referer( 'penalis_cancel_job', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'penalis-emailer' ) ) );
		}

		$job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';

		if ( empty( $job_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Job ID is required', 'penalis-emailer' ) ) );
		}

		// Only delete items that have NOT been sent yet.
		global $wpdb;
		$table = Penalis_Emailer_Database::get_queue_table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom queue table cancel-job delete.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table}
                 WHERE job_id = %s
                   AND status IN ('pending', 'processing', 'failed')",
				$job_id
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: %d: number of removed pending queue items. */
					__( 'Job cancelled. %d pending item(s) removed.', 'penalis-emailer' ),
					(int) $deleted
				),
				'deleted' => (int) $deleted,
			)
		);
	}

	/**
	 * AJAX handler for fetching CC-eligible users (administrators and editors).
	 *
	 * Returns a list of users that can be selected as CC recipients.
	 * Requires manage_options capability.
	 *
	 * @return void
	 */
	public function get_cc_users(): void {
		check_ajax_referer( 'penalis_get_cc_users', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'penalis-emailer' ) ) );
		}

		$users = get_users(
			array(
				'role__in' => Penalis_Emailer_Config::CC_ELIGIBLE_ROLES,
				'orderby'  => 'display_name',
				'order'    => 'ASC',
				'fields'   => array( 'ID', 'display_name', 'user_email' ),
			)
		);

		$result = array();
		foreach ( $users as $user ) {
			$result[] = array(
				'id'    => (int) $user->ID,
				'name'  => $user->display_name,
				'email' => $user->user_email,
			);
		}

		wp_send_json_success( array( 'users' => $result ) );
	}
}

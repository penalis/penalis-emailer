<?php
/**
 * Email Logger Class
 *
 * Handles logging of email delivery for both automatic and manual emails.
 * Uses WordPress post meta for automatic emails and options API for manual emails.
 *
 * @package Penalis_Emailer
 * @since 1.0.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Penalis_Emailer_Email_Logger
 *
 * Tracks email delivery using repository pattern for data access.
 */
class Penalis_Emailer_Email_Logger implements Penalis_Emailer_Email_Logger_Interface {

	/**
	 * Manual email log repository
	 *
	 * @var Penalis_Emailer_Email_Log_Repository_Interface
	 */
	private $manual_log_repository;

	/**
	 * Constructor
	 *
	 * @param Penalis_Emailer_Email_Log_Repository_Interface $manual_log_repository Manual email repository.
	 */
	public function __construct(
		Penalis_Emailer_Email_Log_Repository_Interface $manual_log_repository
	) {
		$this->manual_log_repository = $manual_log_repository;
	}

	/**
	 * Get the manual log repository instance
	 *
	 * @return Penalis_Emailer_Email_Log_Repository_Interface
	 */
	public function get_repository(): Penalis_Emailer_Email_Log_Repository_Interface {
		return $this->manual_log_repository;
	}

	/**
	 * Log manual email send
	 *
	 * Appends log entry to repository with enhanced details.
	 * Receives sanitized data as parameters - NO direct $_POST access.
	 *
	 * @param array  $recipients Array of user IDs who received the email.
	 * @param string $subject    The email subject (already sanitized).
	 * @param string $body       The email body content (for preview).
	 * @param string $job_id     Queue job ID (v2.0.0+, empty for legacy).
	 * @param int    $sent_by    WP user ID of the sender. When 0 (default), falls
	 *                           back to wp_get_current_user(). Pass an explicit ID
	 *                           when logging from a cron/background context where
	 *                           the current user is not available.
	 * @param string $cc_emails  JSON-encoded array of CC email addresses (empty = no CC).
	 * @return void
	 */
	public function log_manual_email( array $recipients, string $subject, string $body = '', string $job_id = '', int $sent_by = 0, string $cc_emails = '' ): void {
		// Use the provided sender ID, or fall back to the current logged-in user.
		// The fallback handles legacy/direct calls that don't pass $sent_by.
		if ( 0 === $sent_by ) {
			$sent_by = get_current_user_id();
		}

		// Generate unique log ID.
		$log_id = 'manual_' . time() . '_' . wp_generate_password( 8, false );

		// Create body preview (first 100 characters).
		$body_preview = mb_substr( wp_strip_all_tags( $body ), 0, 100 );
		if ( mb_strlen( wp_strip_all_tags( $body ) ) > 100 ) {
			$body_preview .= '...';
		}

		$log_entry = array(
			'id'              => $log_id,
			'type'            => 'manual',
			'subject'         => $subject,
			'body_preview'    => $body_preview,
			'job_id'          => $job_id,
			'recipient_count' => count( $recipients ),
			'recipients'      => $recipients,
			'sent_at'         => time(),
			'sent_by'         => $sent_by,
			'status'          => 'sent',
			'cc_emails'       => $cc_emails,
		);

		$this->manual_log_repository->save( $log_entry );

		// Prune old entries so storage stays bounded.
		// This is what makes the UI claim "automatically archived" truthful.
		$this->cleanup_old_logs( Penalis_Emailer_Config::LOG_CLEANUP_KEEP_COUNT );
	}

	/**
	 * Get manual email log entries
	 *
	 * @param int $limit Optional limit for number of entries.
	 * @return array Array of log entries with enhanced details
	 */
	public function get_manual_email_log( int $limit = 0 ): array {
		$logs = $this->manual_log_repository->get_all( $limit );

		// Filter out drafts - only show sent emails.
		$logs = array_filter(
			$logs,
			function ( $log ) {
				return ! isset( $log['status'] ) || 'draft' !== $log['status'];
			}
		);

		// Re-index array after filtering.
		return array_values( $logs );
	}

	/**
	 * Get manual email log entries
	 *
	 * @param int    $limit Optional limit for number of entries.
	 * @param string $type  Kept for backward compatibility; defaults to 'manual'.
	 * @return array Array of log entries sorted by sent_at descending
	 */
	public function get_all_email_log( int $limit = 0, string $type = 'manual' ): array {
		$all_logs = $this->manual_log_repository->get_all( 0 );

		// Filter out drafts and legacy automatic entries - only show sent manual emails.
		$all_logs = array_filter(
			$all_logs,
			function ( $log ) {
				if ( isset( $log['status'] ) && 'draft' === $log['status'] ) {
					return false;
				}
				return ! isset( $log['type'] ) || 'manual' === $log['type'];
			}
		);

		// Re-index array after filtering.
		$all_logs = array_values( $all_logs );

		// Apply limit if specified.
		if ( $limit > 0 ) {
			$all_logs = array_slice( $all_logs, 0, $limit );
		}

		return $all_logs;
	}

	/**
	 * Get log entry by ID
	 *
	 * @param string $log_id Log entry ID.
	 * @return array|null Log entry or null if not found
	 */
	public function get_log_entry( string $log_id ): ?array {
		return $this->manual_log_repository->find_by_id( $log_id );
	}

	/**
	 * Delete old log entries (keep last N entries)
	 *
	 * @param int $keep_count Number of entries to keep.
	 * @return int Number of entries deleted
	 */
	public function cleanup_old_logs( int $keep_count = 100 ): int {
		return $this->manual_log_repository->cleanup( $keep_count );
	}

	/**
	 * Log email send activity (interface method)
	 *
	 * @param string $recipient_email Recipient email address.
	 * @param string $subject         Email subject.
	 * @param string $status          Send status (success/failed).
	 * @param string $type            Email type (manual/auto).
	 * @param string $error_message   Error message if failed.
	 * @return bool True if logged successfully, false otherwise
	 */
	public function log_email(
		string $recipient_email,
		string $subject,
		string $status,
		string $type = 'manual',
		string $error_message = ''
	): bool {
		if ( 'manual' === $type ) {
			// For manual emails, log with recipient info.
			$this->log_manual_email( array( $recipient_email ), $subject, '' );
			return true;
		}

		// For auto emails, we don't have a post_id here, so just return true.
		return true;
	}

	/**
	 * Get email logs (interface method)
	 *
	 * @param int $limit Maximum number of logs to retrieve (0 = all).
	 * @return array Array of log entries
	 */
	public function get_logs( int $limit = 0 ): array {
		return $this->get_manual_email_log( $limit );
	}

	/**
	 * Get total log count (interface method)
	 *
	 * @return int Total number of logs
	 */
	public function get_log_count(): int {
		return $this->manual_log_repository->count();
	}

	/**
	 * Save a draft
	 *
	 * @param array $draft_data Draft data.
	 * @return bool True on success, false on failure
	 */
	public function save_draft( array $draft_data ): bool {
		// Add created_by if not set.
		if ( ! isset( $draft_data['created_by'] ) ) {
			$current_user             = wp_get_current_user();
			$draft_data['created_by'] = $current_user->ID;
		}

		return $this->manual_log_repository->save_draft( $draft_data );
	}

	/**
	 * Get all drafts
	 *
	 * @param int $limit Optional limit for number of entries.
	 * @return array Array of draft entries
	 */
	public function get_drafts( int $limit = 0 ): array {
		return $this->manual_log_repository->get_drafts( $limit );
	}

	/**
	 * Find a draft by ID
	 *
	 * @param string $id Draft entry ID.
	 * @return array|null Draft entry or null if not found
	 */
	public function find_draft_by_id( string $id ): ?array {
		return $this->manual_log_repository->find_draft_by_id( $id );
	}

	/**
	 * Update a draft
	 *
	 * @param string $id         Draft entry ID.
	 * @param array  $draft_data Updated draft data.
	 * @return bool True on success, false on failure
	 */
	public function update_draft( string $id, array $draft_data ): bool {
		return $this->manual_log_repository->update_draft( $id, $draft_data );
	}

	/**
	 * Delete a draft
	 *
	 * @param string $id Draft entry ID.
	 * @return bool True on success, false on failure
	 */
	public function delete_draft( string $id ): bool {
		return $this->manual_log_repository->delete_draft( $id );
	}

	/**
	 * Convert draft to sent status
	 *
	 * @param string $id      Draft entry ID.
	 * @param int    $sent_at Timestamp when sent.
	 * @return bool True on success, false on failure
	 */
	public function convert_draft_to_sent( string $id, int $sent_at ): bool {
		return $this->manual_log_repository->convert_draft_to_sent( $id, $sent_at );
	}
}

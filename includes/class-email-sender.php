<?php
/**
 * Email Sender Class
 *
 * Handles manual bulk email enqueuing for asynchronous processing via WP-Cron.
 *
 * @package Penalis_Emailer
 * @since 1.0.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Penalis_Emailer_Email_Sender
 *
 * Enqueues manual emails into the email queue for background delivery.
 */
class Penalis_Emailer_Email_Sender implements Penalis_Emailer_Email_Sender_Interface {

	/**
	 * Email queue repository
	 *
	 * @var Penalis_Emailer_Email_Queue_Repository
	 */
	private $queue;

	/**
	 * Queue processor (used to schedule the first cron run)
	 *
	 * @var Penalis_Emailer_Email_Queue_Processor
	 */
	private $processor;

	/**
	 * Constructor
	 *
	 * @param Penalis_Emailer_Email_Queue_Repository $queue     Queue repository.
	 * @param Penalis_Emailer_Email_Queue_Processor  $processor Queue processor.
	 */
	public function __construct(
		Penalis_Emailer_Email_Queue_Repository $queue,
		Penalis_Emailer_Email_Queue_Processor $processor
	) {
		$this->queue     = $queue;
		$this->processor = $processor;
	}

	/**
	 * Enqueue manual email to selected users for async processing via WP-Cron.
	 *
	 * Returns immediately after inserting all valid recipients into the queue table.
	 * Actual sending happens in the background via Penalis_Emailer_Email_Queue_Processor::process_batch().
	 *
	 * Note on CC: cc_emails is only applied when exactly 1 recipient is selected.
	 * For bulk sends (2+ recipients), CC is intentionally ignored.
	 *
	 * @param string $subject   Email subject.
	 * @param array  $user_ids  Array of user IDs to send to.
	 * @param string $message   Email body (markdown/HTML).
	 * @param string $from_name Sender display name.
	 * @param string $cc_emails JSON-encoded array of CC email addresses (empty = no CC).
	 * @return array
	 */
	public function send_manual_email( string $subject, array $user_ids, string $message = '', string $from_name = '', string $cc_emails = '' ): array {
		if ( '' === $from_name ) {
			$from_name = Penalis_Emailer_Config::get_default_from_name();
		}

		// Apply recipients filter.
		$user_ids = apply_filters( 'penalis_email_recipients', $user_ids );

		$results = array(
			'success' => 0,
			'failed'  => array(),
			'errors'  => array(),
			'job_id'  => '',
			'queued'  => true,
		);

		if ( empty( $user_ids ) ) {
			return $results;
		}

		// Validate each user_id before enqueuing — skip invalid ones.
		$valid_ids   = array();
		$invalid_ids = array();

		foreach ( $user_ids as $user_id ) {
			$user = get_userdata( (int) $user_id );
			if ( $user && is_email( $user->user_email ) ) {
				$valid_ids[] = (int) $user_id;
			} else {
				$invalid_ids[]                 = $user_id;
				$results['errors'][ $user_id ] = 'User not found or invalid email';
			}
		}

		$results['failed'] = $invalid_ids;

		if ( empty( $valid_ids ) ) {
			return $results;
		}

		// Generate a unique job ID for this batch.
		$job_id            = 'job_' . time() . '_' . wp_generate_password( 8, false );
		$results['job_id'] = $job_id;

		// Capture the current user ID while still in the HTTP request context.
		$sent_by = get_current_user_id();

		// CC is only meaningful for single-recipient sends.
		$effective_cc = ( count( $valid_ids ) === 1 ) ? $cc_emails : '';

		// Bulk-insert all valid recipients into the queue.
		$enqueued           = $this->queue->bulk_enqueue( $job_id, $valid_ids, $subject, $message, $from_name, $sent_by, $effective_cc );
		$results['success'] = $enqueued;

		if ( $enqueued > 0 ) {
			// Schedule the first cron run (fires in ~5 seconds).
			$this->processor->schedule_next_run();

			do_action(
				'penalis_email_queued',
				array(
					'job_id'          => $job_id,
					'subject'         => $subject,
					'recipient_count' => $enqueued,
				)
			);
		}

		return $results;
	}
}

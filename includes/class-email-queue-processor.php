<?php
/**
 * Email Queue Processor
 *
 * Processes the email sending queue in batches via WP-Cron.
 * Each cron run picks up a configurable number of pending items,
 * sends them, and schedules the next run if more items remain.
 *
 * @package Penalis_Emailer
 * @since 2.0.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Penalis_Emailer_Email_Queue_Processor
 *
 * Handles background processing of the email queue.
 */
class Penalis_Emailer_Email_Queue_Processor {

	/**
	 * Queue repository
	 *
	 * @var Penalis_Emailer_Email_Queue_Repository
	 */
	private $queue;

	/**
	 * Email template
	 *
	 * @var Penalis_Emailer_Email_Template
	 */
	private $template;

	/**
	 * Email logger
	 *
	 * @var Penalis_Emailer_Email_Logger
	 */
	private $logger;

	/**
	 * Constructor
	 *
	 * @param Penalis_Emailer_Email_Queue_Repository $queue    Queue repository.
	 * @param Penalis_Emailer_Email_Template         $template Email template.
	 * @param Penalis_Emailer_Email_Logger           $logger   Email logger.
	 */
	public function __construct(
		Penalis_Emailer_Email_Queue_Repository $queue,
		Penalis_Emailer_Email_Template $template,
		Penalis_Emailer_Email_Logger $logger
	) {
		$this->queue    = $queue;
		$this->template = $template;
		$this->logger   = $logger;
	}

	// =========================================================================
	// PUBLIC API
	// =========================================================================

	/**
	 * Process one batch of pending queue items.
	 *
	 * Called by WP-Cron via the penalis_process_email_queue hook.
	 * After processing, schedules the next run if more items remain.
	 *
	 * @return array {
	 *     @type int $processed Total items attempted
	 *     @type int $sent      Successfully sent
	 *     @type int $failed    Failed (will retry)
	 * }
	 */
	public function process_batch(): array {
		global $wpdb;

		$stats = array(
			'processed' => 0,
			'sent'      => 0,
			'failed'    => 0,
		);
		$lock  = 'penalis_emailer_' . md5( Penalis_Emailer_Database::get_queue_table() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Non-blocking MySQL advisory lock for queue worker concurrency.
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return $stats;
		}

		try {
			return $this->send_batch( $stats );
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases MySQL advisory lock acquired above.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
			$this->schedule_queue( Penalis_Emailer_Config::get_queue_interval() );
		}
	}

	/**
	 * Send queued emails in the current batch after acquiring the advisory lock.
	 *
	 * @param array $stats Initial batch stats accumulator.
	 * @return array Updated batch stats.
	 */
	private function send_batch( array $stats ): array {
		$batch_size     = Penalis_Emailer_Config::get_queue_batch_size();
		$throttle_delay = Penalis_Emailer_Config::get_queue_throttle_delay();
		$items          = $this->queue->get_pending_batch( $batch_size );

		$total_items   = count( $items );
		$current_index = 0;

		$jobs_in_batch = array_fill_keys( $this->queue->fail_interrupted_items(), true );

		foreach ( $items as $item ) {
			++$current_index;
			if ( ! $this->queue->mark_processing( $item['id'], $item['attempts'] ) ) {
				continue;
			}
			++$stats['processed'];

			$sent = $this->send_item( $item );

			if ( $sent ) {
				$this->queue->mark_sent( $item['id'] );
				++$stats['sent'];
			} else {
				$this->queue->mark_failed(
					$item['id'],
					$this->get_last_wp_mail_error(),
					$item['attempts']
				);
				++$stats['failed'];
			}

			$jobs_in_batch[ $item['job_id'] ] = true;

			// Rate limiting: pause between emails to avoid overwhelming the SMTP
			// server or triggering provider rate limits.
			// Skip the delay after the very last item — no point waiting after
			// the batch is done.
			if ( $throttle_delay > 0 && $current_index < $total_items ) {
				usleep( $throttle_delay );
			}
		}

		// After the batch, check each job to see if it just completed
		// and write a consolidated log entry if so.
		foreach ( array_keys( $jobs_in_batch ) as $job_id ) {
			$this->maybe_log_completed_job( $job_id );
		}

		return $stats;
	}

	/**
	 * Schedule the first cron run for a newly enqueued job.
	 *
	 * Should be called immediately after bulk_enqueue().
	 *
	 * @return void
	 */
	public function schedule_next_run(): void {
		$this->schedule_queue( 5 );
	}

	/**
	 * Restore a missing batch event, including after a worker interruption.
	 */
	public function check_queue_schedule(): void {
		if ( ! wp_next_scheduled( Penalis_Emailer_Config::CRON_HOOK ) ) {
			$this->schedule_queue( 5 );
		}
	}

	// =========================================================================
	// PRIVATE HELPERS
	// =========================================================================

	/**
	 * Send a single queue item to its recipient.
	 *
	 * @param array $item Queue row.
	 * @return bool
	 */
	private function send_item( array $item ): bool {
		$user = get_userdata( $item['user_id'] );

		if ( ! $user || ! is_email( $user->user_email ) ) {
			return false;
		}

		// Prepare personalisation data.
		$user_data = array(
			'display_name' => $user->display_name,
			'user_email'   => $user->user_email,
			'user_login'   => $user->user_login,
		);

		// Render HTML email.
		$preheader  = mb_substr( wp_strip_all_tags( $item['subject'] ), 0, 100 );
		$email_html = $this->template->render_flexible_email( $item['body'], $user_data, $preheader );

		// Build headers (delegate sender email address to the active WordPress/SMTP mailer).
		$from_name = ! empty( $item['from_name'] ) ? (string) $item['from_name'] : Penalis_Emailer_Config::get_default_from_name();
		$from_name = trim( str_replace( array( "\r", "\n" ), '', $from_name ) );
		$headers   = array(
			'Content-Type: text/html; charset=UTF-8',
		);

		// Add CC header if cc_emails is set and non-empty.
		if ( ! empty( $item['cc_emails'] ) ) {
			$cc_list = json_decode( $item['cc_emails'], true );
			if ( is_array( $cc_list ) && ! empty( $cc_list ) ) {
				// Sanitize each address before adding to header.
				$safe_cc = array_filter( array_map( 'sanitize_email', $cc_list ), 'is_email' );
				if ( ! empty( $safe_cc ) ) {
					$headers[] = 'Cc: ' . implode( ', ', $safe_cc );
				}
			}
		}

		// Apply same filters as the synchronous sender for consistency.
		$subject = apply_filters( 'penalis_email_subject', $item['subject'], 0 );
		$body    = apply_filters( 'penalis_email_message', $email_html, 0 );
		$headers = apply_filters( 'penalis_email_headers', $headers, 0 );

		// Apply custom sender display name via wp_mail_from_name unless a custom From header was injected.
		$has_custom_from = false;
		if ( is_array( $headers ) ) {
			foreach ( $headers as $header ) {
				if ( is_string( $header ) && 0 === stripos( ltrim( $header ), 'from:' ) ) {
					$has_custom_from = true;
					break;
				}
			}
		}

		$from_name_filter = null;
		if ( ! $has_custom_from && '' !== $from_name ) {
			$from_name_filter = static function () use ( $from_name ): string {
				return $from_name;
			};
			add_filter( 'wp_mail_from_name', $from_name_filter, 20 );
		}

		// Set HTML content type and dispatch via wp_mail.
		add_filter( 'wp_mail_content_type', array( $this, 'set_html_content_type' ) );
		try {
			$sent = wp_mail( $user->user_email, $subject, $body, $headers );
		} finally {
			remove_filter( 'wp_mail_content_type', array( $this, 'set_html_content_type' ) );
			if ( null !== $from_name_filter ) {
				remove_filter( 'wp_mail_from_name', $from_name_filter, 20 );
			}
		}

		return (bool) $sent;
	}

	/**
	 * Check if a job is fully complete and, if so, write a log entry.
	 *
	 * A job is complete when it has no more pending/processing/failed items.
	 *
	 * @param string $job_id Queue job identifier.
	 * @return void
	 */
	private function maybe_log_completed_job( string $job_id ): void {
		$summary = $this->queue->get_job_summary( $job_id );

		if ( 'completed' !== $summary['overall'] ) {
			return;
		}

		// Avoid duplicate log entries — check if a log for this job_id already exists.
		$existing = $this->find_log_by_job_id( $job_id );
		if ( $existing ) {
			return;
		}

		// Collect recipient IDs from the queue for this job
		// We query the queue table directly since items are still there (just status=sent).
		global $wpdb;
		$queue_table = Penalis_Emailer_Database::get_queue_table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom queue table aggregate query; $queue_table is from Penalis_Emailer_Database.
		$recipients = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT user_id FROM {$queue_table} WHERE job_id = %s AND status = 'sent'",
				$job_id
			)
		);
		$recipients = array_map( 'intval', (array) $recipients );

		// Retrieve subject/body/sent_by/cc_emails from the first sent item.
		$first_item = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT subject, body, sent_by, cc_emails FROM {$queue_table} WHERE job_id = %s LIMIT 1",
				$job_id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$subject   = $first_item['subject'] ?? '';
		$body      = $first_item['body'] ?? '';
		$sent_by   = isset( $first_item['sent_by'] ) ? (int) $first_item['sent_by'] : 0;
		$cc_emails = $first_item['cc_emails'] ?? '';

		$this->logger->log_manual_email( $recipients, $subject, $body, $job_id, $sent_by, $cc_emails );
	}

	/**
	 * Find a log entry by job_id.
	 *
	 * @param string $job_id Queue job identifier.
	 * @return array|null
	 */
	private function find_log_by_job_id( string $job_id ): ?array {
		global $wpdb;
		$log_table = Penalis_Emailer_Database::get_log_table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom log table lookup; $log_table is from Penalis_Emailer_Database.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$log_table} WHERE job_id = %s LIMIT 1",
				$job_id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return $row ? $row : null;
	}

	/**
	 * Schedule eligible work promptly and future work at its retry time.
	 *
	 * @param int $delay Throttle delay in seconds.
	 * @return void
	 */
	private function schedule_queue( int $delay ): void {
		$next_attempt = $this->queue->get_next_attempt();
		$earliest_run = time() + $delay;
		if ( $this->queue->has_processing_items() ) {
			$next_attempt = $earliest_run;
		}
		if ( null === $next_attempt ) {
			return;
		}

		$hook      = Penalis_Emailer_Config::CRON_HOOK;
		$timestamp = max( $earliest_run, $next_attempt );
		$scheduled = wp_next_scheduled( $hook );
		if ( $scheduled && $scheduled <= $timestamp ) {
			return;
		}

		// WordPress suppresses duplicate single events within ten minutes.
		// Replace the later event when new recipients arrive during retry backoff.
		if ( $scheduled && ! wp_unschedule_event( $scheduled, $hook ) ) {
			return;
		}
		if ( ! wp_schedule_single_event( $timestamp, $hook ) && $scheduled && ! wp_next_scheduled( $hook ) ) {
			wp_schedule_single_event( $scheduled, $hook );
		}
	}

	/**
	 * Get the last wp_mail error message, if any.
	 *
	 * @return string
	 */
	private function get_last_wp_mail_error(): string {
		global $phpmailer;

		if ( isset( $phpmailer ) && $phpmailer instanceof PHPMailer\PHPMailer\PHPMailer ) {
			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- External PHPMailer property name.
			$error_info = (string) $phpmailer->ErrorInfo;
			return '' !== $error_info ? $error_info : 'wp_mail returned false';
		}

		return 'wp_mail returned false';
	}

	/**
	 * Set email content type to HTML.
	 * Used as a temporary filter around wp_mail calls.
	 *
	 * @return string
	 */
	public function set_html_content_type(): string {
		return 'text/html';
	}
}

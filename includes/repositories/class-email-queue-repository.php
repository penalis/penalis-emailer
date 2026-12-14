<?php
/**
 * Email Queue Repository
 *
 * Manages the email sending queue in a dedicated custom database table.
 * Each row represents one email to be sent to one recipient.
 *
 * @package Penalis_Emailer
 * @since 2.0.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Penalis_Emailer_Email_Queue_Repository
 *
 * Provides CRUD operations for the email queue table.
 */
class Penalis_Emailer_Email_Queue_Repository {

	/**
	 * Queue table name
	 *
	 * @var string
	 */
	private $table;

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->table = Penalis_Emailer_Database::get_queue_table();
	}

	// =========================================================================
	// ENQUEUE
	// =========================================================================

	/**
	 * Add a single recipient job to the queue.
	 *
	 * @param array $data {
	 *     Job payload parameters.
	 *
	 *     @type string $job_id    Batch job identifier.
	 *     @type int    $user_id   WordPress user ID.
	 *     @type string $subject   Email subject.
	 *     @type string $body      Email body (markdown/HTML).
	 *     @type string $from_name Sender display name.
	 * }
	 * @return bool
	 */
	public function enqueue( array $data ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom queue table insert.
		$result = $wpdb->insert(
			$this->table,
			array(
				'job_id'       => $data['job_id'] ?? '',
				'user_id'      => $data['user_id'] ?? 0,
				'subject'      => $data['subject'] ?? '',
				'body'         => $data['body'] ?? '',
				'from_name'    => $data['from_name'] ?? '',
				'status'       => 'pending',
				'attempts'     => 0,
				'next_attempt' => time(),
				'created_at'   => time(),
				'sent_at'      => 0,
				'cc_emails'    => $data['cc_emails'] ?? '',
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s' )
		);

		return false !== $result;
	}

	/**
	 * Bulk-enqueue multiple recipients for the same job.
	 * Uses a single multi-row INSERT for efficiency.
	 *
	 * @param string $job_id    Batch job identifier.
	 * @param array  $user_ids  Array of WordPress user IDs.
	 * @param string $subject   Email subject.
	 * @param string $body      Email body.
	 * @param string $from_name Sender display name.
	 * @param int    $sent_by   WordPress user ID of the sender (0 = unknown).
	 * @param string $cc_emails JSON-encoded array of CC email addresses (empty = no CC).
	 * @return int Number of rows inserted
	 */
	public function bulk_enqueue( string $job_id, array $user_ids, string $subject, string $body, string $from_name, int $sent_by = 0, string $cc_emails = '' ): int {
		global $wpdb;

		if ( empty( $user_ids ) ) {
			return 0;
		}

		$now          = time();
		$placeholders = array();
		$values       = array();

		foreach ( $user_ids as $user_id ) {
			$placeholders[] = '(%s, %d, %s, %s, %s, %d, %s, %d, %d, %d, %d, %s)';
			$values[]       = $job_id;
			$values[]       = (int) $user_id;
			$values[]       = $subject;
			$values[]       = $body;
			$values[]       = $from_name;
			$values[]       = $sent_by;
			$values[]       = 'pending';
			$values[]       = 0;          // attempts.
			$values[]       = $now;       // next_attempt.
			$values[]       = $now;       // created_at.
			$values[]       = 0;          // sent_at.
			$values[]       = $cc_emails; // cc_emails.
		}

		$placeholder_string = implode( ', ', $placeholders );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared -- Custom queue table multi-row insert; placeholders match $values tuple count.
		$sql = $wpdb->prepare(
			"INSERT INTO {$this->table}
             (job_id, user_id, subject, body, from_name, sent_by, status, attempts, next_attempt, created_at, sent_at, cc_emails)
             VALUES {$placeholder_string}",
			...$values
		);

		$result = $wpdb->query( $sql );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared

		return (int) $result;
	}

	// =========================================================================
	// FETCH FOR PROCESSING
	// =========================================================================

	/**
	 * Get a batch of pending (or retry-eligible) queue items.
	 *
	 * Only returns items where next_attempt <= now, so retry backoff is respected.
	 *
	 * @param int $limit Maximum number of items to fetch.
	 * @return array Array of queue row arrays
	 */
	public function get_pending_batch( int $limit = 30 ): array {
		global $wpdb;

		$now = time();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom queue table fetch; $this->table comes from Penalis_Emailer_Database.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table}
                 WHERE status IN ('pending', 'failed')
                   AND next_attempt <= %d
                 ORDER BY created_at ASC, id ASC
                 LIMIT %d",
				$now,
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return is_array( $rows ) ? array_map( array( $this, 'cast_row' ), $rows ) : array();
	}

	/**
	 * Find when the next pending item or retry is due.
	 *
	 * @return int|null Unix timestamp, or null when there is no pending work
	 */
	public function get_next_attempt(): ?int {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom queue table query.
		$timestamp = $wpdb->get_var(
			"SELECT MIN(next_attempt) FROM {$this->table} WHERE status IN ('pending', 'failed')"
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return null === $timestamp ? null : (int) $timestamp;
	}

	/**
	 * Check whether any queue item is currently marked processing.
	 *
	 * @return bool
	 */
	public function has_processing_items(): bool {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom queue table query.
		return (bool) $wpdb->get_var( "SELECT 1 FROM {$this->table} WHERE status = 'processing' LIMIT 1" );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Count pending items regardless of next_attempt time.
	 * Used for progress reporting.
	 *
	 * @param string $job_id Optional — filter by job.
	 * @return int
	 */
	public function count_pending( string $job_id = '' ): int {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom queue table count query.
		if ( '' !== $job_id ) {
			$count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$this->table}
                     WHERE job_id = %s AND status IN ('pending', 'failed')",
					$job_id
				)
			);
		} else {
			$count = (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM {$this->table} WHERE status IN ('pending', 'failed')"
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return $count;
	}

	// =========================================================================
	// STATUS UPDATES
	// =========================================================================

	/**
	 * Claim the eligible attempt returned by get_pending_batch().
	 *
	 * @param int $id Row primary key.
	 * @param int $attempts Attempt count read with the item.
	 * @return bool
	 */
	public function mark_processing( int $id, int $attempts ): bool {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom queue table atomic claim update.
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->table} SET status = 'processing'
                 WHERE id = %d AND attempts = %d AND status IN ('pending', 'failed') AND next_attempt <= %d",
				$id,
				$attempts,
				time()
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return 1 === $updated;
	}

	/**
	 * Resolve abandoned claims while holding the queue worker lock.
	 * Delivery may already have happened, so leave these items for manual review.
	 *
	 * @return string[] Affected job IDs
	 */
	public function fail_interrupted_items(): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom queue table recovery query.
		$job_ids = $wpdb->get_col( "SELECT DISTINCT job_id FROM {$this->table} WHERE status = 'processing'" );
		if ( ! $job_ids ) {
			return array();
		}

		$updated = $wpdb->update(
			$this->table,
			array(
				'status'        => 'permanently_failed',
				'error_message' => 'Worker interrupted. Delivery status is unknown. Check the mail log before resending.',
			),
			array( 'status' => 'processing' ),
			array( '%s', '%s' ),
			array( '%s' )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return $updated > 0 ? $job_ids : array();
	}

	/**
	 * Mark a queue item as successfully sent.
	 *
	 * @param int $id Row primary key.
	 * @return bool
	 */
	public function mark_sent( int $id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom queue table status update.
		$updated = $wpdb->update(
			$this->table,
			array(
				'status'  => 'sent',
				'sent_at' => time(),
			),
			array(
				'id'     => $id,
				'status' => 'processing',
			),
			array( '%s', '%d' ),
			array( '%d', '%s' )
		);

		return 1 === $updated;
	}

	/**
	 * Mark a queue item as failed and schedule a retry.
	 *
	 * Retry schedule (exponential backoff):
	 *   attempt 1 → retry after  5 minutes
	 *   attempt 2 → retry after 15 minutes
	 *   attempt 3 → retry after 60 minutes
	 *   attempt 4+ → permanently failed (status = 'permanently_failed')
	 *
	 * @param int    $id            Row primary key.
	 * @param string $error_message Error description.
	 * @param int    $attempts      Current attempt count (before this failure).
	 * @return bool
	 */
	public function mark_failed( int $id, string $error_message, int $attempts ): bool {
		global $wpdb;

		$new_attempts = $attempts + 1;
		$max_attempts = (int) get_option( 'penalis_queue_max_attempts', 3 );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom queue table retry update.
		if ( $new_attempts >= $max_attempts ) {
			// Permanently failed — no more retries.
			$updated = $wpdb->update(
				$this->table,
				array(
					'status'        => 'permanently_failed',
					'attempts'      => $new_attempts,
					'error_message' => $error_message,
				),
				array(
					'id'       => $id,
					'status'   => 'processing',
					'attempts' => $attempts,
				),
				array( '%s', '%d', '%s' ),
				array( '%d', '%s', '%d' )
			);
		} else {
			// Schedule retry with exponential backoff.
			$backoff_minutes = array( 5, 15, 60 );
			$delay_seconds   = ( $backoff_minutes[ $new_attempts - 1 ] ?? 60 ) * 60;

			$updated = $wpdb->update(
				$this->table,
				array(
					'status'        => 'failed',
					'attempts'      => $new_attempts,
					'next_attempt'  => time() + $delay_seconds,
					'error_message' => $error_message,
				),
				array(
					'id'       => $id,
					'status'   => 'processing',
					'attempts' => $attempts,
				),
				array( '%s', '%d', '%d', '%s' ),
				array( '%d', '%s', '%d' )
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return 1 === $updated;
	}

	// =========================================================================
	// JOB STATUS / PROGRESS
	// =========================================================================

	/**
	 * Get a summary of all statuses for a given job_id.
	 * Used for progress tracking on the frontend.
	 *
	 * @param string $job_id Queue job identifier.
	 * @return array {
	 *     Job status breakdown counts.
	 *
	 *     @type int $total
	 *     @type int $pending
	 *     @type int $processing
	 *     @type int $sent
	 *     @type int $failed
	 *     @type int $permanently_failed
	 * }
	 */
	public function get_job_summary( string $job_id ): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom queue table aggregate query.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT status, COUNT(*) as cnt
                 FROM {$this->table}
                 WHERE job_id = %s
                 GROUP BY status",
				$job_id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$summary = array(
			'total'              => 0,
			'pending'            => 0,
			'processing'         => 0,
			'sent'               => 0,
			'failed'             => 0,
			'permanently_failed' => 0,
		);

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$status = $row['status'];
				$count  = (int) $row['cnt'];
				if ( array_key_exists( $status, $summary ) ) {
					$summary[ $status ] = $count;
				}
				$summary['total'] += $count;
			}
		}

		// Derive a human-readable overall status.
		if ( 0 === $summary['total'] ) {
			$summary['overall'] = 'not_found';
		} elseif ( $summary['pending'] > 0 || $summary['processing'] > 0 || $summary['failed'] > 0 ) {
			$summary['overall'] = 'in_progress';
		} else {
			$summary['overall'] = 'completed';
		}

		return $summary;
	}

	/**
	 * Get all distinct job IDs that still have pending/processing items.
	 *
	 * @return array
	 */
	public function get_active_job_ids(): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom queue table query.
		$rows = $wpdb->get_col(
			"SELECT DISTINCT job_id FROM {$this->table}
             WHERE status IN ('pending', 'processing', 'failed')"
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return is_array( $rows ) ? $rows : array();
	}

	// =========================================================================
	// CLEANUP
	// =========================================================================

	/**
	 * Delete all sent/permanently_failed items older than $days days.
	 *
	 * @param int $days Retention age in days.
	 * @return int Number of rows deleted
	 */
	public function cleanup_old( int $days = 30 ): int {
		global $wpdb;

		$cutoff = time() - ( $days * DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom queue table cleanup query.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$this->table}
                 WHERE status IN ('sent', 'permanently_failed')
                   AND created_at < %d",
				$cutoff
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return (int) $deleted;
	}

	/**
	 * Delete all queue items for a specific job.
	 *
	 * @param string $job_id Queue job identifier.
	 * @return int
	 */
	public function delete_job( string $job_id ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom queue table delete.
		$deleted = $wpdb->delete( $this->table, array( 'job_id' => $job_id ), array( '%s' ) );

		return (int) $deleted;
	}

	// =========================================================================
	// PRIVATE HELPERS
	// =========================================================================

	/**
	 * Cast raw DB row values to correct PHP types.
	 *
	 * @param array $row Raw queue table row.
	 * @return array
	 */
	private function cast_row( array $row ): array {
		$row['id']           = (int) $row['id'];
		$row['user_id']      = (int) $row['user_id'];
		$row['attempts']     = (int) $row['attempts'];
		$row['next_attempt'] = (int) $row['next_attempt'];
		$row['created_at']   = (int) $row['created_at'];
		$row['sent_at']      = (int) $row['sent_at'];

		return $row;
	}
}

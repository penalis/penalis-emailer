<?php
/**
 * Email Log DB Repository
 *
 * Custom database table implementation of the email log repository interface.
 * Replaces the wp_options-based implementation for better scalability.
 *
 * @package Penalis_Emailer
 * @since 2.0.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Penalis_Emailer_Email_Log_DB_Repository
 *
 * Stores email logs in a dedicated custom database table.
 * Implements the same interface as the legacy options repository,
 * so no changes are required in the layer above.
 */
class Penalis_Emailer_Email_Log_DB_Repository implements Penalis_Emailer_Email_Log_Repository_Interface {

	/**
	 * Log table name
	 *
	 * @var string
	 */
	private $log_table;

	/**
	 * Draft table name
	 *
	 * @var string
	 */
	private $draft_table;

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->log_table   = Penalis_Emailer_Database::get_log_table();
		$this->draft_table = Penalis_Emailer_Database::get_draft_table();
	}

	// =========================================================================
	// LOG METHODS
	// =========================================================================

	/**
	 * Save a log entry.
	 *
	 * @param array $log_entry Log entry data.
	 * @return bool
	 */
	public function save( array $log_entry ): bool {
		global $wpdb;

		$log_key = $log_entry['id'] ?? ( 'log_' . time() . '_' . wp_generate_password( 8, false ) );

		// Guard against duplicate keys.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom log table duplicate check and insert.
		$exists = $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$this->log_table} WHERE log_key = %s", $log_key )
		);
		if ( $exists ) {
			return true; // Already saved — treat as success.
		}

		$recipients = $log_entry['recipients'] ?? array();

		$result = $wpdb->insert(
			$this->log_table,
			array(
				'log_key'         => $log_key,
				'type'            => $log_entry['type'] ?? 'manual',
				'subject'         => $log_entry['subject'] ?? '',
				'body_preview'    => $log_entry['body_preview'] ?? '',
				'job_id'          => $log_entry['job_id'] ?? '',
				'post_id'         => $log_entry['post_id'] ?? 0,
				'post_title'      => $log_entry['post_title'] ?? '',
				'post_url'        => $log_entry['post_url'] ?? '',
				'recipient_count' => $log_entry['recipient_count'] ?? count( $recipients ),
				'recipients'      => wp_json_encode( $recipients ),
				'recipient_email' => $log_entry['recipient_email'] ?? '',
				'recipient_name'  => $log_entry['recipient_name'] ?? '',
				'sent_by'         => $log_entry['sent_by'] ?? 0,
				'sent_at'         => $log_entry['sent_at'] ?? time(),
				'status'          => $log_entry['status'] ?? 'sent',
				'cc_emails'       => $log_entry['cc_emails'] ?? '',
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return false !== $result;
	}

	/**
	 * Get all log entries, sorted by sent_at descending.
	 *
	 * @param int $limit 0 = no limit.
	 * @return array
	 */
	public function get_all( int $limit = 0 ): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Custom log table list query; $limit prepared conditionally below.
		$sql = "SELECT * FROM {$this->log_table} ORDER BY sent_at DESC";

		if ( $limit > 0 ) {
			$sql .= $wpdb->prepare( ' LIMIT %d', $limit );
		}

		$rows = $wpdb->get_results( $sql, ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( $this, 'decode_row' ), $rows );
	}

	/**
	 * Find a log entry by its string key (log_key).
	 *
	 * @param string $id Log entry string key.
	 * @return array|null
	 */
	public function find_by_id( string $id ): ?array {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom log table lookup.
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->log_table} WHERE log_key = %s", $id ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return $row ? $this->decode_row( $row ) : null;
	}

	/**
	 * Delete a single log entry by its string key.
	 *
	 * @param string $id Log entry string key.
	 * @return bool
	 */
	public function delete( string $id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom log table delete.
		$deleted = $wpdb->delete( $this->log_table, array( 'log_key' => $id ), array( '%s' ) );

		return false !== $deleted && $deleted > 0;
	}

	/**
	 * Delete multiple log entries by their string keys.
	 *
	 * @param array $ids List of log entry string keys.
	 * @return int Number deleted
	 */
	public function delete_multiple( array $ids ): int {
		global $wpdb;

		if ( empty( $ids ) ) {
			return 0;
		}

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic IN clause built directly from count($ids) and spread via ...$ids.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$this->log_table} WHERE log_key IN ({$placeholders})",
				...$ids
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

		return (int) $deleted;
	}

	/**
	 * Delete all log entries of a specific type.
	 *
	 * @param string $type 'all', 'manual', or 'automatic'.
	 * @return int Number deleted
	 */
	public function delete_by_type( string $type = 'all' ): int {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom log table bulk delete/truncate.
		if ( 'all' === $type ) {
			$deleted = $wpdb->query( "TRUNCATE TABLE {$this->log_table}" );
			// TRUNCATE returns 0 on success in wpdb — use count before.
			return (int) $deleted;
		}

		$deleted = $wpdb->delete( $this->log_table, array( 'type' => $type ), array( '%s' ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return (int) $deleted;
	}

	/**
	 * Delete old entries, keeping only the most recent $keep_count.
	 *
	 * Uses primary-key-based deletion to avoid accidentally removing entries
	 * that share the same sent_at timestamp as the cutoff row. The previous
	 * "WHERE sent_at <= cutoff" approach would delete ALL rows at the boundary
	 * timestamp, which could include entries that should still be retained.
	 *
	 * @param int $keep_count Number of most recent log rows to keep.
	 * @return int Number deleted
	 */
	public function cleanup( int $keep_count ): int {
		global $wpdb;

		$total = $this->count();

		if ( $total <= $keep_count ) {
			return 0;
		}

		// Fetch the primary keys of the newest $keep_count entries.
		// Ties in sent_at are broken by id DESC so the result is deterministic.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Custom log table retention cleanup; dynamic NOT IN placeholders built from $keep_ids.
		$keep_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$this->log_table} ORDER BY sent_at DESC, id DESC LIMIT %d",
				$keep_count
			)
		);

		if ( empty( $keep_ids ) ) {
			return 0;
		}

		$placeholders = implode( ',', array_fill( 0, count( $keep_ids ), '%d' ) );

		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$this->log_table} WHERE id NOT IN ({$placeholders})",
				...$keep_ids
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

		return (int) $deleted;
	}

	/**
	 * Count total log entries.
	 *
	 * @return int
	 */
	public function count(): int {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom log table count query.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->log_table}" );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	// =========================================================================
	// DRAFT METHODS
	// =========================================================================

	/**
	 * Save a new draft entry.
	 *
	 * @param array $draft_data Draft payload array.
	 * @return bool
	 */
	public function save_draft( array $draft_data ): bool {
		global $wpdb;

		$draft_key  = $draft_data['id'] ?? ( 'draft_' . time() . '_' . wp_generate_password( 8, false ) );
		$recipients = $draft_data['recipients'] ?? array();
		$now        = time();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom draft table insert.
		$result = $wpdb->insert(
			$this->draft_table,
			array(
				'draft_key'       => $draft_key,
				'from_name'       => $draft_data['from_name'] ?? '',
				'subject'         => $draft_data['subject'] ?? '',
				'body'            => $draft_data['body'] ?? '',
				'recipient_count' => $draft_data['recipient_count'] ?? count( $recipients ),
				'recipients'      => wp_json_encode( $recipients ),
				'created_by'      => $draft_data['created_by'] ?? get_current_user_id(),
				'updated_by'      => get_current_user_id(),
				'created_at'      => $draft_data['created_at'] ?? $now,
				'updated_at'      => $now,
				'cc_emails'       => $draft_data['cc_emails'] ?? '',
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%d', '%s' )
		);

		return false !== $result;
	}

	/**
	 * Get all draft entries, sorted by updated_at descending.
	 *
	 * @param int $limit 0 = no limit.
	 * @return array
	 */
	public function get_drafts( int $limit = 0 ): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Custom draft table query; $limit prepared conditionally below.
		$sql = "SELECT * FROM {$this->draft_table} ORDER BY updated_at DESC";

		if ( $limit > 0 ) {
			$sql .= $wpdb->prepare( ' LIMIT %d', $limit );
		}

		$rows = $wpdb->get_results( $sql, ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( $this, 'decode_draft_row' ), $rows );
	}

	/**
	 * Find a draft by its string key.
	 *
	 * @param string $id Draft string key.
	 * @return array|null
	 */
	public function find_draft_by_id( string $id ): ?array {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom draft table lookup.
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->draft_table} WHERE draft_key = %s", $id ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return $row ? $this->decode_draft_row( $row ) : null;
	}

	/**
	 * Update an existing draft.
	 *
	 * @param string $id         Draft string key.
	 * @param array  $draft_data Updated draft fields.
	 * @return bool
	 */
	public function update_draft( string $id, array $draft_data ): bool {
		global $wpdb;

		$recipients = $draft_data['recipients'] ?? array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom draft table update.
		$updated = $wpdb->update(
			$this->draft_table,
			array(
				'from_name'       => $draft_data['from_name'] ?? '',
				'subject'         => $draft_data['subject'] ?? '',
				'body'            => $draft_data['body'] ?? '',
				'recipient_count' => $draft_data['recipient_count'] ?? count( $recipients ),
				'recipients'      => wp_json_encode( $recipients ),
				'updated_by'      => get_current_user_id(),
				'updated_at'      => time(),
				'cc_emails'       => $draft_data['cc_emails'] ?? '',
			),
			array( 'draft_key' => $id ),
			array( '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%s' ),
			array( '%s' )
		);

		return false !== $updated;
	}

	/**
	 * Delete a draft by its string key.
	 *
	 * @param string $id Draft string key.
	 * @return bool
	 */
	public function delete_draft( string $id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom draft table delete.
		$deleted = $wpdb->delete( $this->draft_table, array( 'draft_key' => $id ), array( '%s' ) );

		return false !== $deleted && $deleted > 0;
	}

	/**
	 * Convert a draft to sent status.
	 *
	 * For the DB implementation, drafts live in a separate table.
	 * "Converting" means deleting the draft — the log entry is created
	 * separately by the email sender after successful dispatch.
	 *
	 * @param string $id      Draft string key.
	 * @param int    $sent_at Unix timestamp when sent.
	 * @return bool
	 */
	public function convert_draft_to_sent( string $id, int $sent_at ): bool {
		return $this->delete_draft( $id );
	}

	// =========================================================================
	// PRIVATE HELPERS
	// =========================================================================

	/**
	 * Decode a raw DB row from the log table into the expected array shape.
	 *
	 * Converts JSON-encoded recipients back to a PHP array and casts
	 * numeric fields to the correct types.
	 *
	 * @param array $row Raw DB row.
	 * @return array
	 */
	private function decode_row( array $row ): array {
		$row['id']              = $row['log_key'];
		$row['post_id']         = (int) $row['post_id'];
		$row['recipient_count'] = (int) $row['recipient_count'];
		$row['sent_by']         = (int) $row['sent_by'];
		$row['sent_at']         = (int) $row['sent_at'];
		$row['recipients']      = ! empty( $row['recipients'] )
			? json_decode( $row['recipients'], true )
			: array();
		// cc_emails stored as JSON string; decode to array for callers.
		$row['cc_emails'] = ! empty( $row['cc_emails'] )
			? json_decode( $row['cc_emails'], true )
			: array();

		return $row;
	}

	/**
	 * Decode a raw DB row from the draft table into the expected array shape.
	 *
	 * @param array $row Raw DB row.
	 * @return array
	 */
	private function decode_draft_row( array $row ): array {
		$row['id']              = $row['draft_key'];
		$row['status']          = 'draft';
		$row['type']            = 'manual';
		$row['recipient_count'] = (int) $row['recipient_count'];
		$row['created_by']      = (int) $row['created_by'];
		$row['updated_by']      = (int) ( $row['updated_by'] ?? $row['created_by'] );
		$row['created_at']      = (int) $row['created_at'];
		$row['updated_at']      = (int) $row['updated_at'];
		$row['recipients']      = ! empty( $row['recipients'] )
			? json_decode( $row['recipients'], true )
			: array();
		// cc_emails stored as JSON string; decode to array for callers.
		$row['cc_emails'] = ! empty( $row['cc_emails'] )
			? json_decode( $row['cc_emails'], true )
			: array();

		return $row;
	}
}

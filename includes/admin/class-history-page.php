<?php
/**
 * Email History Page Class
 *
 * Displays log of sent manual emails with bulk delete and clear actions.
 *
 * @package Penalis_Emailer
 * @since 1.1.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Penalis_Emailer_History_Page
 *
 * Manages the manual email history interface.
 */
class Penalis_Emailer_History_Page extends Penalis_Emailer_Admin_Page {

	/**
	 * Email logger instance
	 *
	 * @var Penalis_Emailer_Email_Logger
	 */
	private $email_logger;

	/**
	 * Constructor
	 *
	 * @param Penalis_Emailer_Email_Logger $email_logger Email logger instance.
	 */
	public function __construct( Penalis_Emailer_Email_Logger $email_logger ) {
		$this->email_logger = $email_logger;
		$this->page_slug    = Penalis_Emailer_Config::PAGE_SLUG;
	}

	/**
	 * Render manual email history page
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! $this->can_access() ) {
			$this->render_no_access_page();
			return;
		}

		$log_entries = $this->email_logger->get_all_email_log( Penalis_Emailer_Config::DEFAULT_LOG_LIMIT, 'manual' );
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Email History', 'penalis-emailer' ); ?></h1>

			<p class="description">
				<?php echo esc_html__( 'View history of sent manual emails.', 'penalis-emailer' ); ?>
			</p>

			<div class="penalis-history-list" style="margin-top: 20px;">
				<?php if ( empty( $log_entries ) ) : ?>
					<p><?php echo esc_html__( 'No emails sent yet.', 'penalis-emailer' ); ?></p>
				<?php else : ?>
					<?php $this->render_bulk_actions_bar(); ?>
					<?php $this->render_history_table( $log_entries ); ?>

					<p class="description">
						<?php
						printf(
							/* translators: %d: maximum number of recent emails shown. */
							esc_html__( 'Showing last %d emails. Older entries are automatically archived.', 'penalis-emailer' ),
							(int) Penalis_Emailer_Config::DEFAULT_LOG_LIMIT
						);
						?>
					</p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render bulk actions bar
	 *
	 * @return void
	 */
	private function render_bulk_actions_bar(): void {
		?>
		<div class="tablenav top">
			<div class="alignleft actions bulkactions">
				<select id="bulk-action-selector" class="regular-text" style="width: auto;">
					<option value="-1"><?php echo esc_html__( 'Bulk Actions', 'penalis-emailer' ); ?></option>
					<option value="delete"><?php echo esc_html__( 'Delete', 'penalis-emailer' ); ?></option>
				</select>
				<button type="button" class="button action" id="doaction">
					<?php echo esc_html__( 'Apply', 'penalis-emailer' ); ?>
				</button>
			</div>
			<div class="alignright actions">
				<button type="button" class="button button-secondary" id="clear-all-logs" data-type="manual">
					<?php echo esc_html__( 'Clear All History', 'penalis-emailer' ); ?>
				</button>
			</div>
			<br class="clear">
		</div>
		<?php
	}

	/**
	 * Render history table
	 *
	 * @param array $log_entries Array of log entries.
	 * @return void
	 */
	private function render_history_table( array $log_entries ): void {
		?>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<td id="cb" class="manage-column column-cb check-column">
						<input type="checkbox" id="select-all-logs">
						<label for="select-all-logs">
							<span class="screen-reader-text"><?php echo esc_html__( 'Select All', 'penalis-emailer' ); ?></span>
						</label>
					</td>
					<th scope="col"><?php echo esc_html__( 'Subject', 'penalis-emailer' ); ?></th>
					<th scope="col" style="width: 80px;"><?php echo esc_html__( 'Recipients', 'penalis-emailer' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Recipient Names', 'penalis-emailer' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'CC', 'penalis-emailer' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Sent By', 'penalis-emailer' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Sent At', 'penalis-emailer' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Status', 'penalis-emailer' ); ?></th>
				</tr>
			</thead>
			<tbody id="history-table-body">
				<?php foreach ( $log_entries as $entry ) : ?>
					<?php $this->render_history_row( $entry ); ?>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render single history row
	 *
	 * @param array $entry Log entry data.
	 * @return void
	 */
	private function render_history_row( array $entry ): void {
		$sent_time = isset( $entry['sent_at'] ) ? $entry['sent_at'] : ( isset( $entry['timestamp'] ) ? $entry['timestamp'] : 0 );

		if ( isset( $entry['id'] ) ) {
			$log_id = $entry['id'];
		} else {
			$subject_hash = substr( md5( $entry['subject'] ?? '' ), 0, 8 );
			$log_id       = 'legacy_' . $sent_time . '_' . $subject_hash;
		}
		?>
		<tr class="history-row">
			<th scope="row" class="check-column">
				<input type="checkbox" class="log-checkbox" id="cb-select-<?php echo esc_attr( $log_id ); ?>" value="<?php echo esc_attr( $log_id ); ?>">
				<label for="cb-select-<?php echo esc_attr( $log_id ); ?>">
					<span class="screen-reader-text"><?php echo esc_html__( 'Select email', 'penalis-emailer' ); ?></span>
				</label>
			</th>

			<!-- Subject Column -->
			<td>
				<strong><?php echo esc_html( $entry['subject'] ); ?></strong>
				<?php if ( isset( $entry['body_preview'] ) && ! empty( $entry['body_preview'] ) ) : ?>
					<br>
					<small style="color: #666;"><?php echo esc_html( $entry['body_preview'] ); ?></small>
				<?php endif; ?>
			</td>

			<!-- Recipients Count Column -->
			<td style="text-align: center;">
				<?php
				$recipient_count = isset( $entry['recipient_count'] ) ? $entry['recipient_count'] : 1;
				echo '<strong>' . esc_html( $recipient_count ) . '</strong>';
				?>
			</td>

			<!-- Recipient Names Column -->
			<td>
				<?php $this->render_recipient_names( $entry ); ?>
			</td>

			<!-- CC Column -->
			<td>
				<?php
				$cc_list = isset( $entry['cc_emails'] ) && is_array( $entry['cc_emails'] ) ? $entry['cc_emails'] : array();
				if ( ! empty( $cc_list ) ) {
					echo '<span style="color: #666;">' . esc_html( implode( ', ', $cc_list ) ) . '</span>';
				} else {
					echo '<span style="color: #ccc;">—</span>';
				}
				?>
			</td>

			<!-- Sent By Column -->
			<td>
				<?php
				$sent_by_id   = isset( $entry['sent_by'] ) ? $entry['sent_by'] : 0;
				$sent_by_user = $sent_by_id ? get_userdata( $sent_by_id ) : null;

				if ( $sent_by_user ) {
					echo esc_html( $sent_by_user->display_name );
				} else {
					echo esc_html__( 'Unknown', 'penalis-emailer' );
				}
				?>
			</td>

			<!-- Sent At Column -->
			<td>
				<?php
				if ( function_exists( 'wp_date' ) ) {
					echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $sent_time ) );
				} else {
					echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $sent_time + ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ) );
				}
				?>
				<br>
				<small style="color: #666;">
					<?php
					echo esc_html( human_time_diff( $sent_time, time() ) );
					echo ' ';
					echo esc_html__( 'ago', 'penalis-emailer' );
					?>
				</small>
			</td>

			<!-- Status Column -->
			<td>
				<span style="color: #46b450;">●</span>
				<?php echo esc_html__( 'Sent', 'penalis-emailer' ); ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render recipient names with tooltip for overflow
	 *
	 * @param array $entry Log entry data.
	 * @return void
	 */
	private function render_recipient_names( array $entry ): void {
		$recipient_ids = isset( $entry['recipients'] ) ? $entry['recipients'] : array();

		if ( empty( $recipient_ids ) ) {
			echo '<em style="color: #999;">' . esc_html__( 'No recipients', 'penalis-emailer' ) . '</em>';
			return;
		}

		$recipient_names = array();
		foreach ( $recipient_ids as $user_id ) {
			$user = get_userdata( $user_id );
			if ( $user ) {
				$recipient_names[] = $user->display_name;
			}
		}

		if ( empty( $recipient_names ) ) {
			echo '<em style="color: #999;">' . esc_html__( 'Recipients not found', 'penalis-emailer' ) . '</em>';
			return;
		}

		$total_count   = count( $recipient_names );
		$display_limit = 5;

		if ( $total_count <= $display_limit ) {
			echo esc_html( implode( ', ', $recipient_names ) );
		} else {
			$visible_names   = array_slice( $recipient_names, 0, $display_limit );
			$hidden_names    = array_slice( $recipient_names, $display_limit );
			$remaining_count = count( $hidden_names );

			echo esc_html( implode( ', ', $visible_names ) );

			$tooltip_content = implode( ', ', $hidden_names );
			?>
			<span class="penalis-recipient-more"
					data-tooltip="<?php echo esc_attr( $tooltip_content ); ?>"
					style="color: #2271b1; cursor: help; font-weight: 500;">
				<?php
				printf(
					/* translators: %d: number of hidden recipients shown in tooltip. */
					esc_html__( ' and %d more', 'penalis-emailer' ),
					(int) $remaining_count
				);
				?>
			</span>
			<?php
		}
	}
}

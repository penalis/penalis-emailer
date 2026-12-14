<?php
/**
 * Settings Page Class
 *
 * Manages Sender/Branding, Queue & Throttling, and Uninstall settings.
 *
 * @package Penalis_Emailer
 * @since 1.1.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Penalis_Emailer_Settings_Page
 *
 * Manages the plugin settings interface.
 */
class Penalis_Emailer_Settings_Page extends Penalis_Emailer_Admin_Page {

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->page_slug = Penalis_Emailer_Config::SETTINGS_PAGE_SLUG;
	}

	/**
	 * Render settings page
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! $this->can_access() ) {
			$this->render_no_access_page();
			return;
		}

		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Penalis Email Settings', 'penalis-emailer' ); ?></h1>
			<p class="description">
				<?php echo esc_html__( 'Configure sender branding, background queue throttling, and uninstall behavior.', 'penalis-emailer' ); ?>
			</p>

			<?php $this->render_general_settings(); ?>

			<hr>

			<?php $this->render_uninstall_settings(); ?>
		</div>
		<?php
	}

	/**
	 * Render Sender/Branding and Queue settings form
	 *
	 * @return void
	 */
	private function render_general_settings(): void {
		$default_from_name = Penalis_Emailer_Config::get_default_from_name();
		$logo_url          = (string) get_option( Penalis_Emailer_Config::OPTION_KEY_LOGO_URL, '' );
		$effective_logo    = Penalis_Emailer_Config::get_logo_url();

		$batch_size   = Penalis_Emailer_Config::get_queue_batch_size();
		$interval     = Penalis_Emailer_Config::get_queue_interval();
		$max_attempts = Penalis_Emailer_Config::get_queue_max_attempts();
		$throttle_ms  = (int) round( Penalis_Emailer_Config::get_queue_throttle_delay() / 1000 );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'penalis_save_general_settings', 'penalis_general_settings_nonce' ); ?>
			<input type="hidden" name="action" value="penalis_save_general_settings">

			<!-- Sender & Branding Card -->
			<div class="penalis-form-card">
				<h3>
					<span class="dashicons dashicons-email-alt"></span>
					<?php echo esc_html__( 'Sender & Branding', 'penalis-emailer' ); ?>
				</h3>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="default_from_name"><?php echo esc_html__( 'Default From Name', 'penalis-emailer' ); ?></label>
						</th>
						<td>
							<input type="text"
									id="default_from_name"
									name="default_from_name"
									value="<?php echo esc_attr( $default_from_name ); ?>"
									class="regular-text"
									maxlength="100"
									required>
							<p class="description">
								<?php
								echo esc_html__(
									'Pre-filled sender display name in Compose Email. The sender email address is managed by your active WordPress/SMTP mailer configuration.',
									'penalis-emailer'
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="logo_url"><?php echo esc_html__( 'Header Logo URL', 'penalis-emailer' ); ?></label>
						</th>
						<td>
							<input type="url"
									id="logo_url"
									name="logo_url"
									value="<?php echo esc_attr( $logo_url ); ?>"
									placeholder="<?php echo esc_attr( Penalis_Emailer_Config::DEFAULT_LOGO_URL ); ?>"
									class="large-text">
							<p class="description">
								<?php echo esc_html__( 'Leave blank to use the default Penalis logo URL.', 'penalis-emailer' ); ?>
							</p>
							<?php if ( '' !== $effective_logo ) : ?>
								<div style="margin-top: 8px; padding: 8px 12px; background: #f6f7f7; border: 1px solid #dcdcde; border-radius: 4px; display: inline-block;">
									<img src="<?php echo esc_url( $effective_logo ); ?>" alt="Email Logo Preview" style="max-height: 40px; width: auto; display: block;">
								</div>
							<?php endif; ?>
						</td>
					</tr>
				</table>
			</div>

			<!-- Queue & Throttling Card -->
			<div class="penalis-form-card" style="margin-top: 20px;">
				<h3>
					<span class="dashicons dashicons-clock"></span>
					<?php echo esc_html__( 'Queue & Throttling', 'penalis-emailer' ); ?>
				</h3>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="queue_batch_size"><?php echo esc_html__( 'Batch Size', 'penalis-emailer' ); ?></label>
						</th>
						<td>
							<input type="number"
									id="queue_batch_size"
									name="queue_batch_size"
									value="<?php echo esc_attr( (string) $batch_size ); ?>"
									min="1"
									max="200"
									class="small-text"
									required>
							<span class="description"><?php echo esc_html__( 'emails per WP-Cron run (default: 30).', 'penalis-emailer' ); ?></span>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="queue_throttle_ms"><?php echo esc_html__( 'Throttle Delay', 'penalis-emailer' ); ?></label>
						</th>
						<td>
							<input type="number"
									id="queue_throttle_ms"
									name="queue_throttle_ms"
									value="<?php echo esc_attr( (string) $throttle_ms ); ?>"
									min="0"
									max="5000"
									step="50"
									class="small-text"
									required>
							<span class="description"><?php echo esc_html__( 'milliseconds between individual emails in a batch (default: 500 ms = 0.5 s).', 'penalis-emailer' ); ?></span>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="queue_interval"><?php echo esc_html__( 'Batch Interval', 'penalis-emailer' ); ?></label>
						</th>
						<td>
							<input type="number"
									id="queue_interval"
									name="queue_interval"
									value="<?php echo esc_attr( (string) $interval ); ?>"
									min="10"
									max="3600"
									class="small-text"
									required>
							<span class="description"><?php echo esc_html__( 'seconds between consecutive cron batches (default: 60 s).', 'penalis-emailer' ); ?></span>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="queue_max_attempts"><?php echo esc_html__( 'Max Retry Attempts', 'penalis-emailer' ); ?></label>
						</th>
						<td>
							<input type="number"
									id="queue_max_attempts"
									name="queue_max_attempts"
									value="<?php echo esc_attr( (string) $max_attempts ); ?>"
									min="1"
									max="10"
									class="small-text"
									required>
							<span class="description"><?php echo esc_html__( 'attempts before marking a failed recipient permanently failed (default: 3).', 'penalis-emailer' ); ?></span>
						</td>
					</tr>
				</table>
			</div>

			<p class="submit">
				<button type="submit" class="button button-primary">
					<?php echo esc_html__( 'Save Settings', 'penalis-emailer' ); ?>
				</button>
			</p>
		</form>
		<?php
	}

	/**
	 * Handle save general settings (Sender/Branding + Queue)
	 *
	 * @return void
	 */
	public function handle_save_general_settings(): void {
		if ( ! $this->verify_security( 'penalis_save_general_settings', 'penalis_general_settings_nonce' ) ) {
			wp_die( esc_html__( 'Security verification failed.', 'penalis-emailer' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability verified via $this->verify_security() above.
		// Sender & Branding.
		$from_name = isset( $_POST['default_from_name'] )
			? sanitize_text_field( wp_unslash( $_POST['default_from_name'] ) )
			: '';
		$from_name = trim( mb_substr( $from_name, 0, 100 ) );
		if ( '' === $from_name ) {
			$from_name = Penalis_Emailer_Config::DEFAULT_FROM_NAME;
		}

		$logo_url = isset( $_POST['logo_url'] )
			? trim( esc_url_raw( wp_unslash( $_POST['logo_url'] ) ) )
			: '';

		update_option( Penalis_Emailer_Config::OPTION_KEY_DEFAULT_FROM_NAME, $from_name );
		update_option( Penalis_Emailer_Config::OPTION_KEY_LOGO_URL, $logo_url );

		// Queue & Throttling (clamped to safe bounds).
		$batch_size = isset( $_POST['queue_batch_size'] ) ? (int) $_POST['queue_batch_size'] : Penalis_Emailer_Config::DEFAULT_QUEUE_BATCH_SIZE;
		$batch_size = max( 1, min( 200, $batch_size ) );

		$throttle_ms = isset( $_POST['queue_throttle_ms'] ) ? (int) $_POST['queue_throttle_ms'] : (int) round( Penalis_Emailer_Config::DEFAULT_QUEUE_THROTTLE_DELAY / 1000 );
		$throttle_ms = max( 0, min( 5000, $throttle_ms ) );
		$throttle_us = $throttle_ms * 1000;

		$interval = isset( $_POST['queue_interval'] ) ? (int) $_POST['queue_interval'] : Penalis_Emailer_Config::DEFAULT_QUEUE_INTERVAL;
		$interval = max( 10, min( 3600, $interval ) );

		$max_attempts = isset( $_POST['queue_max_attempts'] ) ? (int) $_POST['queue_max_attempts'] : Penalis_Emailer_Config::DEFAULT_QUEUE_MAX_ATTEMPTS;
		$max_attempts = max( 1, min( 10, $max_attempts ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		update_option( Penalis_Emailer_Config::OPTION_KEY_QUEUE_BATCH_SIZE, $batch_size );
		update_option( Penalis_Emailer_Config::OPTION_KEY_QUEUE_THROTTLE, $throttle_us );
		update_option( Penalis_Emailer_Config::OPTION_KEY_QUEUE_INTERVAL, $interval );
		update_option( Penalis_Emailer_Config::OPTION_KEY_QUEUE_MAX_ATTEMPTS, $max_attempts );

		$this->redirect_with_notice(
			$this->page_slug,
			'success',
			__( 'Settings saved successfully.', 'penalis-emailer' )
		);
	}

	/**
	 * Render uninstall settings section
	 *
	 * @return void
	 */
	private function render_uninstall_settings(): void {
		$delete_on_uninstall = (bool) get_option( Penalis_Emailer_Config::OPTION_KEY_DELETE_DATA_ON_UNINSTALL, false );
		?>
		<h2><?php echo esc_html__( 'Uninstall Settings', 'penalis-emailer' ); ?></h2>
		<p class="description">
			<?php echo esc_html__( 'Control what happens to plugin data when this plugin is deleted from WordPress admin.', 'penalis-emailer' ); ?>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'penalis_save_uninstall_settings', 'penalis_uninstall_nonce' ); ?>
			<input type="hidden" name="action" value="penalis_save_uninstall_settings">

			<div class="penalis-form-card">
				<h3>
					<span class="dashicons dashicons-trash"></span>
					<?php echo esc_html__( 'Data Deletion', 'penalis-emailer' ); ?>
				</h3>

				<div class="penalis-form-group">
					<label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer;">
						<input type="checkbox"
								name="delete_data_on_uninstall"
								id="delete_data_on_uninstall"
								value="1"
								style="margin-top: 3px; flex-shrink: 0;"
								<?php checked( $delete_on_uninstall, true ); ?>>
						<span>
							<strong><?php echo esc_html__( 'Delete all plugin data when uninstalling', 'penalis-emailer' ); ?></strong><br>
							<span class="description">
								<?php echo esc_html__( 'When enabled, uninstalling this plugin will permanently delete all email logs, drafts, queue data, and plugin settings. This cannot be undone.', 'penalis-emailer' ); ?>
							</span>
						</span>
					</label>
				</div>

				<?php if ( $delete_on_uninstall ) : ?>
				<div class="notice notice-warning inline" style="margin: 12px 0 0; padding: 8px 12px;">
					<p>
						<span class="dashicons dashicons-warning" style="color: #dba617;"></span>
						<strong><?php echo esc_html__( 'Warning:', 'penalis-emailer' ); ?></strong>
						<?php echo esc_html__( 'Data deletion is currently enabled. Uninstalling this plugin will permanently erase all data.', 'penalis-emailer' ); ?>
					</p>
				</div>
				<?php endif; ?>
			</div>

			<p class="submit">
				<button type="submit" class="button button-primary">
					<?php echo esc_html__( 'Save Uninstall Settings', 'penalis-emailer' ); ?>
				</button>
			</p>
		</form>
		<?php
	}

	/**
	 * Handle save uninstall settings
	 *
	 * @return void
	 */
	public function handle_save_uninstall_settings(): void {
		if ( ! $this->verify_security( 'penalis_save_uninstall_settings', 'penalis_uninstall_nonce' ) ) {
			wp_die( esc_html__( 'Security verification failed.', 'penalis-emailer' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce and capability verified via $this->verify_security() above.
		$delete_on_uninstall = isset( $_POST['delete_data_on_uninstall'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['delete_data_on_uninstall'] ) );

		update_option( Penalis_Emailer_Config::OPTION_KEY_DELETE_DATA_ON_UNINSTALL, $delete_on_uninstall );

		$this->redirect_with_notice(
			$this->page_slug,
			'success',
			__( 'Uninstall settings saved successfully.', 'penalis-emailer' )
		);
	}
}

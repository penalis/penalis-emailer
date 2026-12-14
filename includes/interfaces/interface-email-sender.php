<?php
/**
 * Email Sender Interface
 *
 * Contract for email sending functionality.
 * Defines methods for sending manual and automatic emails.
 *
 * @package Penalis_Emailer
 * @since 1.2.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interface Penalis_Emailer_Email_Sender_Interface
 *
 * Defines the contract for email sending services.
 */
interface Penalis_Emailer_Email_Sender_Interface {

	/**
	 * Enqueue manual email to selected users
	 *
	 * @param string $subject   Email subject.
	 * @param array  $user_ids  Array of user IDs to send to.
	 * @param string $body      Email body content.
	 * @param string $from_name Sender name.
	 * @param string $cc_emails JSON-encoded array of CC email addresses.
	 * @return array Results with 'success' count and 'failed' array
	 */
	public function send_manual_email( string $subject, array $user_ids, string $body = '', string $from_name = '', string $cc_emails = '' ): array;
}

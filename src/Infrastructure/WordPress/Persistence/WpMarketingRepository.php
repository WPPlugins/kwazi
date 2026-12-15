<?php
/**
 * Marketing consent requests (consents table, purpose "marketing") and the blocklist.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Marketing\MarketingRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables; there is no WordPress API or object cache for them.

/**
 * WordPress implementation of the MarketingRepository port.
 */
final class WpMarketingRepository implements MarketingRepository {

	/**
	 * When the address was blocked.
	 *
	 * @param string $email_hash EmailHasher hash.
	 */
	public function blocked_since( string $email_hash ): ?string {
		global $wpdb;
		$since = $wpdb->get_var( $wpdb->prepare( 'SELECT created_at FROM %i WHERE email_hash = %s', $wpdb->prefix . 'kwazi_marketing_blocklist', $email_hash ) );
		return null === $since ? null : (string) $since;
	}

	/**
	 * Blocks an address; the first date stays.
	 *
	 * @param string $email_hash EmailHasher hash.
	 * @param string $utc        UTC datetime.
	 */
	public function block( string $email_hash, string $utc ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (email_hash, created_at) VALUES (%s, %s)', $wpdb->prefix . 'kwazi_marketing_blocklist', $email_hash, $utc ) );
	}

	/**
	 * Unblocks an address.
	 *
	 * @param string $email_hash EmailHasher hash.
	 */
	public function unblock( string $email_hash ): void {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'kwazi_marketing_blocklist', array( 'email_hash' => $email_hash ) );
	}

	/**
	 * Records a consent request.
	 *
	 * @param int                  $contact_id Internal contact id.
	 * @param array<string, mixed> $request    See the port.
	 */
	public function add_request( int $contact_id, array $request ): void {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'kwazi_consents',
			array(
				'contact_id'    => $contact_id,
				'purpose'       => 'marketing',
				'granted'       => 1,
				'verified'      => 0,
				'text_snapshot' => $request['text'],
				'note'          => $request['note'],
				'email_hash'    => $request['email_hash'],
				'token_hash'    => $request['token_hash'],
				'expires_at'    => $request['expires_at'],
				'ip_hash'       => $request['ip_hash'],
				'form_id'       => $request['form_id'],
				'submission_id' => $request['submission_id'],
				'created_at'    => $request['created_at'],
			)
		);
	}

	/**
	 * An open request by token hash.
	 *
	 * @param string $token_hash SHA-256 of the token.
	 * @return array{id: int, contact_id: int, email_hash: string, expires_at: string}|null
	 */
	public function request_by_token( string $token_hash ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, contact_id, email_hash, expires_at FROM %i WHERE token_hash = %s AND purpose = 'marketing' AND verified = 0", $wpdb->prefix . 'kwazi_consents', $token_hash ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		return array(
			'id'         => (int) $row['id'],
			'contact_id' => (int) $row['contact_id'],
			'email_hash' => (string) $row['email_hash'],
			'expires_at' => (string) $row['expires_at'],
		);
	}

	/**
	 * Confirms a request; the token cannot be used again.
	 *
	 * @param int    $id      Request id.
	 * @param string $ip_hash Hashed IP.
	 * @param string $utc     UTC datetime.
	 */
	public function confirm_request( int $id, string $ip_hash, string $utc ): bool {
		global $wpdb;
		// Only an open request with its link (an unsubscribe closes the link): of two clicks at once, one confirms.
		return 1 === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET verified = 1, verified_at = %s, verified_ip_hash = %s, token_hash = NULL WHERE id = %d AND verified = 0 AND token_hash IS NOT NULL', $wpdb->prefix . 'kwazi_consents', $utc, $ip_hash, $id ) );
	}

	/**
	 * Cancels the open tokens of a contact.
	 *
	 * @param int $contact_id Internal contact id.
	 */
	public function cancel_requests( int $contact_id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET token_hash = NULL WHERE contact_id = %d AND purpose = 'marketing' AND verified = 0", $wpdb->prefix . 'kwazi_consents', $contact_id ) );
	}

	/**
	 * When the last confirmation mail went to this address (requests with a link have an expiry).
	 *
	 * @param int    $contact_id Internal contact id.
	 * @param string $email_hash Hash of the address.
	 */
	public function last_mail_at( int $contact_id, string $email_hash ): ?string {
		global $wpdb;
		// Rows without a hash count for every address: never fewer limits than before.
		$last = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(created_at) FROM %i WHERE contact_id = %d AND purpose = 'marketing' AND expires_at IS NOT NULL AND email_hash IN (%s, '')", $wpdb->prefix . 'kwazi_consents', $contact_id, $email_hash ) );
		return null === $last ? null : (string) $last;
	}
}

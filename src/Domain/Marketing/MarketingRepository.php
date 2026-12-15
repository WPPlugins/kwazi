<?php
/**
 * Storage port for marketing consent requests and the blocklist.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Marketing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Consent requests live in the consents table (purpose "marketing"); the blocklist holds email hashes only.
 */
interface MarketingRepository {

	/**
	 * When the address was put on the blocklist (UTC), or null.
	 *
	 * @param string $email_hash EmailHasher hash.
	 */
	public function blocked_since( string $email_hash ): ?string;

	/**
	 * Puts an address on the blocklist (keeps the first date).
	 *
	 * @param string $email_hash EmailHasher hash.
	 * @param string $utc        UTC datetime.
	 */
	public function block( string $email_hash, string $utc ): void;

	/**
	 * Takes an address off the blocklist.
	 *
	 * @param string $email_hash EmailHasher hash.
	 */
	public function unblock( string $email_hash ): void;

	/**
	 * Records a consent request: the text the person saw, and the token of the confirmation mail when one was sent.
	 *
	 * @param int                  $contact_id Internal contact id.
	 * @param array<string, mixed> $request    text, note, email_hash, token_hash|null, expires_at|null, ip_hash, form_id|null, submission_id|null, created_at.
	 */
	public function add_request( int $contact_id, array $request ): void;

	/**
	 * An open request by the hash of its token.
	 *
	 * @param string $token_hash SHA-256 of the token.
	 * @return array{id: int, contact_id: int, email_hash: string, expires_at: string}|null
	 */
	public function request_by_token( string $token_hash ): ?array;

	/**
	 * Marks a request as confirmed and makes its token unusable, once.
	 *
	 * @param int    $id      Request id.
	 * @param string $ip_hash Hashed IP of the click.
	 * @param string $utc     UTC datetime.
	 * @return bool Whether this call confirmed it (false when another click was first).
	 */
	public function confirm_request( int $id, string $ip_hash, string $utc ): bool;

	/**
	 * Makes the open tokens of a contact unusable, e.g. after unsubscribing.
	 *
	 * @param int $contact_id Internal contact id.
	 */
	public function cancel_requests( int $contact_id ): void;

	/**
	 * When the last confirmation mail went to this address of the contact (UTC), or null. Per address:
	 * after a merge, a mail to the address that went does not hold back one to the address that stays.
	 *
	 * @param int    $contact_id Internal contact id.
	 * @param string $email_hash Hash of the address.
	 */
	public function last_mail_at( int $contact_id, string $email_hash ): ?string;
}

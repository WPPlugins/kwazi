<?php
/**
 * Signed unsubscribe link: works without login, never expires, and still works after the contact is gone.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Marketing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stateless token: contact id and email hash, signed with HMAC-SHA256.
 */
final class UnsubscribeToken {

	/**
	 * A token for a contact and its address.
	 *
	 * @param string $contact_uuid Contact id.
	 * @param string $email_hash   EmailHasher hash of the address.
	 * @param string $key          Secret key of the site.
	 */
	public static function issue( string $contact_uuid, string $email_hash, string $key ): string {
		$payload = self::encode( $contact_uuid . '|' . $email_hash );
		return $payload . '.' . self::encode( hash_hmac( 'sha256', $payload, $key, true ) );
	}

	/**
	 * The contact id and email hash in a valid token, or null.
	 *
	 * @param string $token Token from the link.
	 * @param string $key   Secret key of the site.
	 * @return array{contact: string, email_hash: string}|null
	 */
	public static function verify( string $token, string $key ): ?array {
		$parts = explode( '.', $token );
		if ( 2 !== count( $parts ) || '' === $parts[0] || ! hash_equals( self::encode( hash_hmac( 'sha256', $parts[0], $key, true ) ), $parts[1] ) ) {
			return null;
		}
		$payload = base64_decode( strtr( $parts[0], '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- URL-safe token encoding.
		$fields  = false === $payload ? array() : explode( '|', $payload );
		if ( 2 !== count( $fields ) || 1 !== preg_match( '/^[0-9a-f-]{36}$/', $fields[0] ) || 1 !== preg_match( '/^[0-9a-f]{64}$/', $fields[1] ) ) {
			return null;
		}
		return array(
			'contact'    => $fields[0],
			'email_hash' => $fields[1],
		);
	}

	/**
	 * URL-safe base64 without padding.
	 *
	 * @param string $bytes Bytes.
	 */
	private static function encode( string $bytes ): string {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- URL-safe token encoding.
	}
}

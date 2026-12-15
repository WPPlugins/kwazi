<?php
/**
 * The secret in the link with which a client manages their appointment: 32 random bytes, only the
 * SHA-256 is stored. A new token replaces the previous one, so only the newest mail's link works.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manage tokens.
 */
final class ManageToken {

	/**
	 * A new token and its hash.
	 *
	 * @return array{0: string, 1: string} Token (64 hexadecimal characters) and hash.
	 */
	public static function issue(): array {
		$token = bin2hex( random_bytes( 32 ) );
		return array( $token, self::hash( $token ) );
	}

	/**
	 * Hash of a token, as stored.
	 *
	 * @param string $token Token.
	 */
	public static function hash( string $token ): string {
		return hash( 'sha256', $token );
	}
}

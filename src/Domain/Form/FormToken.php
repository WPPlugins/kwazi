<?php
/**
 * Signed time token in every rendered form: proves when the form was shown.
 * Posting within a few seconds is what bots do; a token older than a day means a stale page.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Form;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Issue and check form tokens: "<form id>.<unix time>.<hmac>".
 */
final class FormToken {

	public const MIN_SECONDS = 3;
	public const MAX_SECONDS = 86400;

	/**
	 * A token for a form shown now.
	 *
	 * @param int    $form_id Form id.
	 * @param int    $now     Unix time.
	 * @param string $secret  Site secret.
	 */
	public static function issue( int $form_id, int $now, string $secret ): string {
		return $form_id . '.' . $now . '.' . self::sign( $form_id, $now, $secret );
	}

	/**
	 * Checks a posted token: ok, too_fast, expired or invalid.
	 *
	 * @param string $token   Posted token.
	 * @param int    $form_id Form being submitted.
	 * @param int    $now     Unix time.
	 * @param string $secret  Site secret.
	 */
	public static function check( string $token, int $form_id, int $now, string $secret ): string {
		$parts = explode( '.', $token );
		if ( 3 !== count( $parts ) || (string) $form_id !== $parts[0] || ! ctype_digit( $parts[1] ) ) {
			return 'invalid';
		}
		$shown = (int) $parts[1];
		if ( ! hash_equals( self::sign( $form_id, $shown, $secret ), $parts[2] ) ) {
			return 'invalid';
		}
		if ( $now - $shown < self::MIN_SECONDS ) {
			return 'too_fast';
		}
		return $now - $shown > self::MAX_SECONDS ? 'expired' : 'ok';
	}

	/**
	 * Signature.
	 *
	 * @param int    $form_id Form id.
	 * @param int    $time    Unix time.
	 * @param string $secret  Site secret.
	 */
	private static function sign( int $form_id, int $time, string $secret ): string {
		return hash_hmac( 'sha256', 'kwazi-form|' . $form_id . '|' . $time, $secret );
	}
}

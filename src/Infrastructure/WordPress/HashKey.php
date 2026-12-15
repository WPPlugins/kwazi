<?php
/**
 * Kwazi's own random key for email hashes and unsubscribe links.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Created once (at installation, or on first use) and never shown or logged. Not the WordPress salts:
 * when those change, the marketing blocklist would stop recognising addresses.
 */
final class HashKey {

	public const OPTION = 'kwazi_hash_key';

	/**
	 * The key, created when missing.
	 */
	public static function get(): string {
		$key = (string) get_option( self::OPTION, '' );
		if ( '' === $key ) {
			// add_option does nothing when another request created it first; read back the winner.
			// Autoloaded: every public form and booking reads it.
			add_option( self::OPTION, bin2hex( random_bytes( 32 ) ), '', true );
			$key = (string) get_option( self::OPTION, '' );
		}
		return $key;
	}
}

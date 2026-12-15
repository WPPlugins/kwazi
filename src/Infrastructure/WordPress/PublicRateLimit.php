<?php
/**
 * Rate limit for public pages and routes, per hashed IP.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Counter in a transient per bucket and IP hash.
 * ponytail: count and write are not atomic; a burst can pass a few extra requests. Fine for a guard against abuse.
 */
final class PublicRateLimit {

	public const MAX    = 20;
	public const WINDOW = 600;

	/**
	 * Counts this request; false when the visitor is over the limit.
	 *
	 * @param string $bucket What is limited, e.g. "marketing".
	 * @param int    $max    Requests per window.
	 */
	public static function allow( string $bucket, int $max = self::MAX ): bool {
		if ( self::over( $bucket, $max ) ) {
			return false;
		}
		self::count( $bucket );
		return true;
	}

	/**
	 * Whether the visitor is over the limit, without counting (to count only what went through).
	 *
	 * @param string $bucket What is limited.
	 * @param int    $max    Requests per window.
	 */
	public static function over( string $bucket, int $max = self::MAX ): bool {
		return (int) get_transient( self::key( $bucket ) ) >= $max;
	}

	/**
	 * Counts one request.
	 *
	 * @param string $bucket What is limited.
	 */
	public static function count( string $bucket ): void {
		set_transient( self::key( $bucket ), (int) get_transient( self::key( $bucket ) ) + 1, self::WINDOW );
	}

	/**
	 * Transient key per bucket and IP hash.
	 *
	 * @param string $bucket What is limited.
	 */
	private static function key( string $bucket ): string {
		return 'kwazi_rl_' . substr( hash( 'sha256', $bucket . '|' . ClientIp::hash() ), 0, 32 );
	}
}

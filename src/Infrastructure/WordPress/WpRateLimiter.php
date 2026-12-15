<?php
/**
 * Rate limit per bucket in a transient, for every visitor together (PublicRateLimit counts per IP).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Shared\RateLimiter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Transient counter.
 * ponytail: count and write are not atomic; a burst can pass a few extra attempts. Fine for a guard against abuse.
 */
final class WpRateLimiter implements RateLimiter {

	/**
	 * Counts this attempt; false when the bucket is already at its limit.
	 *
	 * @param string $bucket What is limited.
	 * @param int    $max    Attempts per window.
	 * @param int    $window Seconds.
	 */
	public function allow( string $bucket, int $max, int $window ): bool {
		$key   = 'kwazi_rl_' . substr( hash( 'sha256', 'all|' . $bucket ), 0, 32 );
		$count = (int) get_transient( $key );
		if ( $count >= $max ) {
			return false;
		}
		set_transient( $key, $count + 1, $window );
		return true;
	}
}

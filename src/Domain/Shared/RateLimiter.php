<?php
/**
 * Port: how often something may happen in a period.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Counts attempts per bucket.
 */
interface RateLimiter {

	/**
	 * Counts this attempt; false when the bucket is already at its limit.
	 *
	 * @param string $bucket What is limited, e.g. "webhook_manual|<id>".
	 * @param int    $max    Attempts per window.
	 * @param int    $window Seconds.
	 */
	public function allow( string $bucket, int $max, int $window ): bool;
}

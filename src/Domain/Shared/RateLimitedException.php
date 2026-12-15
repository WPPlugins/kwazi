<?php
/**
 * Too many requests from the same source in a short time.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rate limited.
 */
final class RateLimitedException extends KwaziException {

	/**
	 * Throws: try again later.
	 *
	 * @throws self Always.
	 */
	public static function raise(): never {
		throw new self( 'Too many requests.' );
	}

	/**
	 * Stable error code.
	 */
	public function error_code(): string {
		return 'kwazi_rate_limited';
	}
}

<?php
/**
 * Allowed again, but not yet: a fixed interval, not a burst limit.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Too soon; details.retry_at says from when (ISO 8601, UTC).
 */
final class TooSoonException extends KwaziException {

	/**
	 * Throws: possible again from this moment.
	 *
	 * @param int $retry_at Unix time.
	 *
	 * @throws self Always.
	 */
	public static function until( int $retry_at ): never {
		$at = gmdate( 'Y-m-d\TH:i:s\Z', $retry_at );
		throw new self( 'Too soon.', array( 'retry_at' => $at ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed English message; details are data that the REST layer JSON-encodes.
	}

	/**
	 * Stable error code.
	 */
	public function error_code(): string {
		return 'kwazi_too_soon';
	}
}

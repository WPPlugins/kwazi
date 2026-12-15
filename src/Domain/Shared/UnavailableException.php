<?php
/**
 * A service outside the site (Kwazi's support) has no address yet or does not answer.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Unavailable.
 */
final class UnavailableException extends KwaziException {

	/**
	 * Throws: nothing was sent.
	 *
	 * @param string $reason offline (no address yet) or failed (no answer).
	 *
	 * @throws self Always.
	 */
	public static function raise( string $reason ): never {
		throw new self( 'The service cannot be reached.', array( 'reason' => $reason ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed English message; details are data that the REST layer JSON-encodes.
	}

	/**
	 * Stable error code.
	 */
	public function error_code(): string {
		return 'kwazi_unavailable';
	}
}

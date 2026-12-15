<?php
/**
 * A record cannot be removed or switched off because something still depends on it, e.g. a form
 * that is the details step of booking.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Still in use, with what uses it.
 */
final class InUseException extends KwaziException {

	/**
	 * Throws.
	 *
	 * @param array<string, mixed> $details What uses it.
	 *
	 * @throws self Always.
	 */
	public static function raise( array $details ): never {
		throw new self( 'This is still in use.', $details ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed English message; details are data that the REST layer JSON-encodes.
	}

	/**
	 * Stable error code.
	 */
	public function error_code(): string {
		return 'kwazi_in_use';
	}
}

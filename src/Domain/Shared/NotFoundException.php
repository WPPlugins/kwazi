<?php
/**
 * Unknown id, or a record the actor may not see (same answer, so nothing leaks).
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Not found.
 */
final class NotFoundException extends KwaziException {

	/**
	 * Throws: nothing with this id that the actor can see.
	 *
	 * @param string $what Entity name, e.g. contact.
	 *
	 * @throws self Always.
	 */
	public static function raise( string $what ): never {
		throw new self( 'Not found.', array( 'entity' => $what ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed English message; details are data that the REST layer JSON-encodes.
	}

	/**
	 * Stable error code.
	 */
	public function error_code(): string {
		return 'kwazi_not_found';
	}
}

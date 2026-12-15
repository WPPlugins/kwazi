<?php
/**
 * Input that does not pass validation.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Invalid input; details map each field to an error code.
 */
final class ValidationException extends KwaziException {

	/**
	 * Throws for field errors.
	 *
	 * @param array<string, string> $errors Field => error code, e.g. email => invalid_email.
	 *
	 * @throws self Always.
	 */
	public static function raise( array $errors ): never {
		throw new self( 'Invalid input.', $errors ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed English message; details are data that the REST layer JSON-encodes.
	}

	/**
	 * Throws for a field error with more details, e.g. which appointments collide.
	 *
	 * @param string               $field Field.
	 * @param string               $code  Error code.
	 * @param array<string, mixed> $more  Extra details.
	 *
	 * @throws self Always.
	 */
	public static function with( string $field, string $code, array $more ): never {
		throw new self( 'Invalid input.', array( $field => $code ) + $more ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed English message; details are data that the REST layer JSON-encodes.
	}

	/**
	 * Stable error code.
	 */
	public function error_code(): string {
		return 'kwazi_invalid';
	}
}

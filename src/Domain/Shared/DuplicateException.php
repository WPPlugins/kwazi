<?php
/**
 * A contact with the same email address already exists.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Duplicate. The existing id is only shared when the actor may see that record.
 */
final class DuplicateException extends KwaziException {

	/**
	 * Creates the error.
	 *
	 * @param string|null $existing_uuid Id of the existing record, null when hidden from the actor.
	 */
	public function __construct( public readonly ?string $existing_uuid ) {
		parent::__construct( 'This record already exists.', array( 'id' => $existing_uuid ) );
	}

	/**
	 * Throws for an existing record.
	 *
	 * @param string|null $existing_uuid Id of the existing record, null when hidden from the actor.
	 *
	 * @throws self Always.
	 */
	public static function raise( ?string $existing_uuid ): never {
		throw new self( $existing_uuid ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed English message; details are data that the REST layer JSON-encodes.
	}

	/**
	 * Stable error code.
	 */
	public function error_code(): string {
		return 'kwazi_duplicate';
	}
}

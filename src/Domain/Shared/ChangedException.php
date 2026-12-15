<?php
/**
 * Someone else saved the record after the client loaded it.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The record changed since the given updated_at; nothing was saved.
 */
final class ChangedException extends KwaziException {

	/**
	 * Throws for a record that changed in between.
	 *
	 * @param string $updated_at Its current updated_at, ISO 8601 UTC.
	 *
	 * @throws self Always.
	 */
	public static function since( string $updated_at ): never {
		throw new self( 'Someone else changed this record after you opened it.', array( 'updated_at' => $updated_at ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed English message; details are data that the REST layer JSON-encodes.
	}

	/**
	 * Stable error code.
	 */
	public function error_code(): string {
		return 'kwazi_changed';
	}
}

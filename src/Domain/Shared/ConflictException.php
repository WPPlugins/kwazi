<?php
/**
 * The time asked for is no longer free (someone else was faster, or another request holds it).
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Slot taken, with the nearest free times as alternatives.
 */
final class ConflictException extends KwaziException {

	/**
	 * Throws for a taken slot.
	 *
	 * @param string[] $alternatives Nearest free starts, ISO 8601 UTC.
	 *
	 * @throws self Always.
	 */
	public static function slot_taken( array $alternatives = array() ): never {
		throw new self( 'This time is no longer free.', array( 'alternatives' => $alternatives ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed English message; details are data that the REST layer JSON-encodes.
	}

	/**
	 * Stable error code.
	 */
	public function error_code(): string {
		return 'kwazi_slot_taken';
	}
}

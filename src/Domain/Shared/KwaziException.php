<?php
/**
 * Base for errors a client can act on. The REST layer turns them into { code, message, details }.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An expected, client-facing error.
 */
abstract class KwaziException extends \RuntimeException {

	/**
	 * Creates the error.
	 *
	 * @param string               $message Developer-facing English message; clients translate by code.
	 * @param array<string, mixed> $details Machine-readable details, e.g. field => error code.
	 */
	public function __construct( string $message, public readonly array $details = array() ) {
		parent::__construct( $message );
	}

	/**
	 * Stable error code, e.g. kwazi_invalid.
	 */
	abstract public function error_code(): string;
}

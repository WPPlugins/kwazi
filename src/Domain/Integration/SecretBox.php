<?php
/**
 * Encryption of webhook secrets (A2): they are needed to sign, so they cannot be hashed.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Secret encryption port.
 */
interface SecretBox {

	/**
	 * Encrypts a secret for storage.
	 *
	 * @param string $secret Secret.
	 */
	public function seal( string $secret ): string;

	/**
	 * Decrypts a stored secret; null when it cannot be read (e.g. the key changed).
	 *
	 * @param string $sealed Stored value.
	 */
	public function open( string $sealed ): ?string;
}

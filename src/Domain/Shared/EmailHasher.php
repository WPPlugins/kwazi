<?php
/**
 * Keyed hash of an email address: recognises an address again without storing it.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HMAC-SHA256 with a site key, so a list of hashes cannot be checked against known addresses elsewhere.
 */
final class EmailHasher {

	/**
	 * Wires the hasher.
	 *
	 * @param string $key Secret key of the site.
	 */
	public function __construct( private readonly string $key ) {
	}

	/**
	 * Hash of an address; case and surrounding spaces do not count.
	 *
	 * @param string $email Email address.
	 */
	public function hash( string $email ): string {
		return hash_hmac( 'sha256', mb_strtolower( trim( $email ) ), $this->key );
	}
}

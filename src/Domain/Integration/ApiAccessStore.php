<?php
/**
 * Storage of the roles that may use the Kwazi API (make and use Kwazi API keys).
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * API access storage port.
 */
interface ApiAccessStore {

	/**
	 * The stored roles, or null when never set.
	 *
	 * @return string[]|null
	 */
	public function roles(): ?array;

	/**
	 * Saves the roles.
	 *
	 * @param string[] $roles Role slugs.
	 */
	public function save( array $roles ): void;
}

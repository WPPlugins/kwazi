<?php
/**
 * Port: permission checks, implemented by the platform (WordPress today).
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Answers "may this actor do X?".
 */
interface Permissions {

	/**
	 * Whether the actor has a capability. System actors always may.
	 *
	 * @param Actor  $actor      Actor.
	 * @param string $capability One of Capability::*.
	 */
	public function can( Actor $actor, string $capability ): bool;

	/**
	 * Whether the actor sees all contacts, or only the ones they own.
	 *
	 * @param Actor $actor Actor.
	 */
	public function sees_all_contacts( Actor $actor ): bool;

	/**
	 * Whether a user exists and may own contacts (has the view capability).
	 *
	 * @param int $user_id User id.
	 */
	public function is_staff( int $user_id ): bool;
}

<?php
/**
 * The people who own API keys.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Key owner port.
 */
interface KeyOwners {

	/**
	 * Roles of a user; empty when the account no longer exists.
	 *
	 * @param int $user_id User.
	 * @return string[]
	 */
	public function roles( int $user_id ): array;

	/**
	 * Display name of a user; '' when the account no longer exists.
	 *
	 * @param int $user_id User.
	 */
	public function name( int $user_id ): string;
}

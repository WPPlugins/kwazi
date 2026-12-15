<?php
/**
 * Owners of API keys: WordPress users.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Integrations;

use Kwazi\Domain\Integration\KeyOwners;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Key owners from WordPress.
 */
final class WpKeyOwners implements KeyOwners {

	/**
	 * Roles of a user on this site.
	 *
	 * @param int $user_id User.
	 * @return string[]
	 */
	public function roles( int $user_id ): array {
		$user = get_userdata( $user_id );
		return $user ? array_values( array_map( 'strval', (array) $user->roles ) ) : array();
	}

	/**
	 * Display name of a user.
	 *
	 * @param int $user_id User.
	 */
	public function name( int $user_id ): string {
		$user = get_userdata( $user_id );
		return $user ? (string) $user->display_name : '';
	}
}

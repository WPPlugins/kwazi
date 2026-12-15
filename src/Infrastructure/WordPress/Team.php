<?php
/**
 * The people who can own contacts: WordPress users with the view capability.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Booking\StaffDirectory;
use Kwazi\Domain\Shared\Capability;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Team directory.
 */
final class Team implements StaffDirectory {

	/**
	 * Team members by name, as { id, name }. WordPress user ids, not UUIDs (B13: WP objects keep their id).
	 *
	 * @return array<int, array{id: int, name: string}>
	 */
	public static function members(): array {
		$users = get_users(
			array(
				'capability' => Capability::VIEW_CONTACTS,
				'orderby'    => 'display_name',
				'fields'     => array( 'ID', 'display_name' ),
			)
		);
		return array_map(
			static fn( $user ) => array(
				'id'   => (int) $user->ID,
				'name' => (string) $user->display_name,
			),
			$users
		);
	}

	/**
	 * Display names by user id, by name (the StaffDirectory port).
	 *
	 * @param int[] $ids Only these users; all staff when empty.
	 * @return array<int, string>
	 */
	public function names( array $ids = array() ): array {
		$args = array(
			'capability' => Capability::VIEW_CONTACTS,
			'orderby'    => 'display_name',
			'fields'     => array( 'ID', 'display_name', 'user_login' ),
		);
		if ( array() !== $ids ) {
			$args['include'] = array_map( 'intval', $ids );
		}
		$names = array();
		$users = get_users( $args );
		// The meta of every user without a display name in one query, not one per user.
		update_meta_cache( 'user', array_map( static fn( $user ) => (int) $user->ID, array_filter( $users, static fn( $user ) => self::is_login( $user ) ) ) );
		foreach ( $users as $user ) {
			// WordPress uses the login name as display name by default; visitors never see a login name.
			$names[ (int) $user->ID ] = self::is_login( $user ) ? self::public_name( (int) $user->ID ) : (string) $user->display_name;
		}
		return $names;
	}

	/**
	 * Whether the display name is the login name, in any case ("Admin" for the login admin too).
	 *
	 * @param object $user User row with display_name and user_login.
	 */
	public static function is_login( object $user ): bool {
		return 0 === strcasecmp( trim( (string) $user->display_name ), (string) $user->user_login );
	}

	/**
	 * First and last name, or a general label.
	 *
	 * @param int $id User id.
	 */
	private static function public_name( int $id ): string {
		$name = trim( get_user_meta( $id, 'first_name', true ) . ' ' . get_user_meta( $id, 'last_name', true ) );
		return '' !== $name ? $name : __( 'Team member', 'kwazi' );
	}
}

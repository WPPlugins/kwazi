<?php
/**
 * Kwazi capabilities and the Kwazi staff role.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Install;

use Kwazi\Domain\Shared\Capability;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds and removes Kwazi capabilities and roles.
 */
final class Capabilities {

	public const STAFF_ROLE = 'kwazi_staff';

	/**
	 * Kwazi admin: every Kwazi right, no WordPress right (docs/specs/team-rollen.md).
	 */
	public const MANAGER_ROLE = 'kwazi_manager';

	/**
	 * Schema version that brought a capability; the others came with the first one.
	 * A new capability goes here with the schema version that introduces it.
	 */
	private const SINCE = array(
		Capability::MANAGE_FORMS        => '4',
		Capability::MANAGE_INTEGRATIONS => '10',
	);

	/**
	 * Gives administrators the Kwazi capabilities that are new since $from (all on a fresh install,
	 * so a right the owner took away never comes back with an update), creates the staff role, and
	 * adds capabilities introduced since $from to the staff role exactly once.
	 *
	 * @param string $from Schema version before this run, '0' on a fresh install.
	 */
	public static function install( string $from ): void {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( Capability::ALL as $capability ) {
				if ( version_compare( $from, self::SINCE[ $capability ] ?? '1', '<' ) ) {
					$admin->add_cap( $capability );
				}
			}
		}

		// add_role() is a no-op when the role exists, so re-running activation never resets a customised role.
		add_role(
			self::STAFF_ROLE,
			__( 'Kwazi staff', 'kwazi' ),
			array(
				'read'                      => true,
				Capability::VIEW_CONTACTS   => true,
				Capability::EDIT_CONTACTS   => true,
				Capability::MANAGE_BOOKINGS => true,
			)
		);

		// Every Kwazi right, always: the rights of this role are not edited (locked in Settings → Roles).
		add_role( self::MANAGER_ROLE, __( 'Kwazi admin', 'kwazi' ), array( 'read' => true ) + array_fill_keys( Capability::ALL, true ) );
		$manager = get_role( self::MANAGER_ROLE );
		if ( $manager ) {
			foreach ( Capability::ALL as $capability ) {
				$manager->add_cap( $capability );
			}
		}

		$staff = get_role( self::STAFF_ROLE );
		if ( $staff && version_compare( $from, '2', '<' ) ) {
			$staff->add_cap( Capability::EDIT_CONTACTS );
		}
	}

	/**
	 * Removes the staff role and the capabilities from every role.
	 */
	public static function remove(): void {
		remove_role( self::STAFF_ROLE );
		remove_role( self::MANAGER_ROLE );
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( Capability::ALL as $capability ) {
				$role->remove_cap( $capability );
			}
		}
	}
}

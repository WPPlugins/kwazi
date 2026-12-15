<?php
/**
 * Permissions through WordPress capabilities.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress implementation of the Permissions port.
 */
final class WpPermissions implements Permissions {

	public const VISIBILITY_OPTION = 'kwazi_staff_visibility';

	/**
	 * Whether the actor has a capability. System actors always may.
	 *
	 * @param Actor  $actor      Actor.
	 * @param string $capability Capability.
	 */
	public function can( Actor $actor, string $capability ): bool {
		return $actor->is_system() || user_can( (int) $actor->user_id, $capability );
	}

	/**
	 * Managers see everything. Others see everything when one of their roles with access to Kwazi
	 * does (rights add up over roles too); a role without its own choice, or a user with rights
	 * of their own and no such role, follows the general setting (all by default).
	 *
	 * @param Actor $actor Actor.
	 */
	public function sees_all_contacts( Actor $actor ): bool {
		if ( $this->can( $actor, Capability::MANAGE_CRM ) || $this->can( $actor, Capability::MANAGE_INTEGRATIONS ) ) {
			return true;
		}
		$store   = new WpRoles();
		$default = $store->default_visibility();
		$chosen  = $store->visibility();
		$roles   = array_filter(
			null === $actor->user_id ? array() : $store->user_roles( $actor->user_id ),
			static fn( string $role ): bool => (bool) get_role( $role )?->has_cap( Capability::VIEW_CONTACTS )
		);
		if ( array() === $roles ) {
			return 'all' === $default;
		}
		foreach ( $roles as $role ) {
			if ( 'all' === ( $chosen[ $role ] ?? $default ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a user exists and may own contacts.
	 *
	 * @param int $user_id User id.
	 */
	public function is_staff( int $user_id ): bool {
		return user_can( $user_id, Capability::VIEW_CONTACTS );
	}
}

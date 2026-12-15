<?php
/**
 * Roles in WordPress (Fase 6a): their Kwazi capabilities and the visibility per role.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Role\RoleStore;
use Kwazi\Domain\Shared\Capability;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Role store on wp_roles() and an option.
 */
final class WpRoles implements RoleStore {

	public const VISIBILITY_OPTION = 'kwazi_role_visibility';

	/**
	 * Every role with its Kwazi capabilities.
	 *
	 * @return array<string, array{name: string, capabilities: string[]}>
	 */
	public function roles(): array {
		$out = array();
		foreach ( wp_roles()->roles as $slug => $role ) {
			$out[ (string) $slug ] = array(
				'name'         => translate_user_role( (string) $role['name'] ),
				'capabilities' => array_values( array_intersect( Capability::ALL, array_keys( array_filter( (array) ( $role['capabilities'] ?? array() ) ) ) ) ),
			);
		}
		return $out;
	}

	/**
	 * Gives a role exactly these Kwazi capabilities.
	 *
	 * @param string   $role         Role slug.
	 * @param string[] $capabilities Kwazi capabilities.
	 */
	public function set_capabilities( string $role, array $capabilities ): void {
		$object = get_role( $role );
		if ( null === $object ) {
			return;
		}
		foreach ( Capability::ALL as $capability ) {
			if ( in_array( $capability, $capabilities, true ) ) {
				$object->add_cap( $capability );
			} elseif ( $object->has_cap( $capability ) ) {
				$object->remove_cap( $capability );
			}
		}
	}

	/**
	 * The stored visibility per role.
	 *
	 * @return array<string, string>
	 */
	public function visibility(): array {
		$stored = get_option( self::VISIBILITY_OPTION, array() );
		return is_array( $stored ) ? array_filter( $stored, static fn( $value ) => 'all' === $value || 'own' === $value ) : array();
	}

	/**
	 * The general setting.
	 */
	public function default_visibility(): string {
		return 'own' === get_option( WpPermissions::VISIBILITY_OPTION, 'all' ) ? 'own' : 'all';
	}

	/**
	 * Saves the visibility per role; read on every request, so autoloaded.
	 *
	 * @param array<string, string> $visibility Role slug → all or own.
	 */
	public function save_visibility( array $visibility ): void {
		update_option( self::VISIBILITY_OPTION, $visibility, true );
	}

	/**
	 * The default role while "Anyone can register" is on (single site; on a network new users
	 * get no role on this site by signing up).
	 */
	public function open_registration_role(): ?string {
		return get_option( 'users_can_register' ) ? (string) get_option( 'default_role', 'subscriber' ) : null;
	}

	/**
	 * Roles of a user.
	 *
	 * @param int $user_id User.
	 * @return string[]
	 */
	public function user_roles( int $user_id ): array {
		$user = get_userdata( $user_id );
		return $user ? array_values( $user->roles ) : array();
	}
}

<?php
/**
 * API access in WordPress: the option with the allowed roles, and the roles that have Kwazi
 * capabilities.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Integrations;

use Kwazi\Domain\Integration\ApiAccessStore;
use Kwazi\Domain\Integration\RoleCatalog;
use Kwazi\Domain\Shared\Capability;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option store and role catalog.
 */
final class WpApiAccess implements ApiAccessStore, RoleCatalog {

	public const OPTION = 'kwazi_api_access_roles';

	/**
	 * The stored roles, or null.
	 *
	 * @return string[]|null
	 */
	public function roles(): ?array {
		$roles = get_option( self::OPTION, null );
		return is_array( $roles ) ? array_values( array_filter( $roles, 'is_string' ) ) : null;
	}

	/**
	 * Saves the roles.
	 *
	 * @param string[] $roles Role slugs.
	 */
	public function save( array $roles ): void {
		update_option( self::OPTION, array_values( $roles ), false );
	}

	/**
	 * Roles with at least one Kwazi capability.
	 *
	 * @return array<string, string>
	 */
	public function kwazi_roles(): array {
		$out = array();
		foreach ( wp_roles()->roles as $slug => $role ) {
			if ( array() !== array_intersect( Capability::ALL, array_keys( array_filter( (array) ( $role['capabilities'] ?? array() ) ) ) ) ) {
				$out[ (string) $slug ] = translate_user_role( (string) $role['name'] );
			}
		}
		return $out;
	}
}

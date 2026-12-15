<?php
/**
 * Which roles may use Kwazi's API (Fase 4d): make and use Kwazi API keys (wp.org review 4.7). A key
 * skips two-factor login, so by default only administrators may. The rule covers Kwazi only.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Integration;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * API access use cases.
 */
final class ApiAccessService {

	public const DEFAULT_ROLES = array( 'administrator' );

	/**
	 * Wires the service.
	 *
	 * @param ApiAccessStore $store       Storage.
	 * @param RoleCatalog    $roles       Roles with Kwazi capabilities.
	 * @param Permissions    $permissions Permission checks.
	 * @param Events         $events      Event bus.
	 */
	public function __construct(
		private readonly ApiAccessStore $store,
		private readonly RoleCatalog $roles,
		private readonly Permissions $permissions,
		private readonly Events $events
	) {
	}

	/**
	 * The allowed roles and the roles to choose from.
	 *
	 * @param Actor $actor Actor; needs kwazi_manage_integrations.
	 * @return array{roles: string[], available: array<string, string>}
	 */
	public function get( Actor $actor ): array {
		$this->require( $actor );
		return array(
			'roles'     => $this->allowed(),
			'available' => $this->roles->kwazi_roles(),
		);
	}

	/**
	 * Changes the allowed roles.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_integrations.
	 * @param array<string, mixed> $data  roles.
	 * @return array{roles: string[], available: array<string, string>}
	 *
	 * @throws ValidationException Not a list, or a role without Kwazi capabilities.
	 */
	public function update( Actor $actor, array $data ): array {
		ForbiddenException::unless_in_person( $actor, 'api_access' );
		$this->require( $actor );
		$roles = $data['roles'] ?? null;
		if ( ! is_array( $roles ) || array_filter( $roles, 'is_string' ) !== $roles ) {
			ValidationException::raise( array( 'roles' => 'invalid' ) );
		}
		$roles = array_values( array_unique( $roles ) );
		if ( array() !== array_diff( $roles, array_keys( $this->roles->kwazi_roles() ) ) ) {
			ValidationException::raise( array( 'roles' => 'unknown_role' ) );
		}
		$before = $this->allowed();
		$this->store->save( $roles );
		$this->events->dispatch( 'app_password_roles_updated', array( $roles, $before, $actor ) );
		return $this->get( $actor );
	}

	/**
	 * Whether a user with these roles may use Kwazi's API with a key (system: the authentication of
	 * a key and the permission check of every route).
	 *
	 * @param string[] $user_roles Roles of the user.
	 */
	public function allows( array $user_roles ): bool {
		return array() !== array_intersect( $user_roles, $this->allowed() );
	}

	/**
	 * The allowed roles.
	 *
	 * @return string[]
	 */
	private function allowed(): array {
		return $this->store->roles() ?? self::DEFAULT_ROLES;
	}

	/**
	 * Requires kwazi_manage_integrations.
	 *
	 * @param Actor $actor Actor.
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	private function require( Actor $actor ): void {
		if ( ! $this->permissions->can( $actor, Capability::MANAGE_INTEGRATIONS ) ) {
			ForbiddenException::raise( Capability::MANAGE_INTEGRATIONS );
		}
	}
}

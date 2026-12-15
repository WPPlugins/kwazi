<?php
/**
 * Roles & visibility (Fase 6a): the Kwazi rights of each role and which records it sees. The
 * administrator is fixed; Kwazi staff is always listed; any other role joins once it has a Kwazi
 * right. Only Kwazi capabilities change, never WordPress rights.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Role;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\NotFoundException;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Role use cases.
 */
final class RoleService {

	public const LOCKED = 'administrator';

	public const STAFF = 'kwazi_staff';

	/**
	 * Kwazi admin: every Kwazi right, always (docs/specs/team-rollen.md).
	 */
	public const MANAGER = 'kwazi_manager';

	public const VISIBILITY = array( 'all', 'own' );

	/**
	 * The WordPress right to give users a role; changing what a role may do asks for it too.
	 */
	private const PROMOTE = 'promote_users';

	/**
	 * Wires the service.
	 *
	 * @param RoleStore   $store       Roles.
	 * @param Permissions $permissions Permission checks.
	 * @param Events      $events      Event bus.
	 */
	public function __construct(
		private readonly RoleStore $store,
		private readonly Permissions $permissions,
		private readonly Events $events
	) {
	}

	/**
	 * The roles with Kwazi rights and the roles that can be added.
	 *
	 * @param Actor $actor Actor; needs kwazi_manage_crm and promote_users.
	 * @return array{roles: list<array{role: string, name: string, capabilities: string[], visibility: string, locked: bool, signup: bool}>, available: list<array{role: string, name: string}>}
	 */
	public function get( Actor $actor ): array {
		$this->require( $actor, null );
		$promote    = $this->permissions->can( $actor, self::PROMOTE );
		$visibility = $this->store->visibility();
		$default    = $this->store->default_visibility();
		$roles      = array();
		$available  = array();
		$all        = $this->store->roles();
		$signup     = $this->store->open_registration_role();
		// The administrator first, then Kwazi staff, then the others in the site's order.
		uksort( $all, static fn( string $a, string $b ): int => self::rank( $a ) <=> self::rank( $b ) );
		foreach ( $all as $slug => $role ) {
			if ( ! self::fixed( $slug ) && self::STAFF !== $slug && array() === $role['capabilities'] ) {
				if ( ! $promote ) {
					continue;
				}
				$available[] = array(
					'role' => $slug,
					'name' => $role['name'],
				);
				continue;
			}
			$manages = array() !== array_intersect( array( Capability::MANAGE_CRM, Capability::MANAGE_INTEGRATIONS ), $role['capabilities'] );
			$roles[] = array(
				'role'         => $slug,
				'name'         => $role['name'],
				'capabilities' => $role['capabilities'],
				// Who manages Kwazi or its integrations (webhook payloads, audit log) sees everything.
				'visibility'   => self::fixed( $slug ) || $manages ? 'all' : ( $visibility[ $slug ] ?? $default ),
				'locked'       => self::fixed( $slug ),
				// Rights of a WordPress role: only with WordPress' promote_users (wp.org review 2026-12-01).
				'editable'     => ! self::fixed( $slug ) && $promote,
				// Anyone who signs up gets this role (and so these rights).
				'signup'       => $signup === $slug,
			);
		}//end foreach
		return array(
			'roles'     => $roles,
			'available' => $available,
		);
	}

	/**
	 * Changes the Kwazi rights and/or the visibility of a role. No rights left: the role leaves
	 * Kwazi (Kwazi staff stays listed).
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_crm and promote_users, and every right it gives.
	 * @param string               $role  Role slug.
	 * @param array<string, mixed> $data  capabilities (all of them), visibility (all, own).
	 * @return array<string, mixed> As get().
	 *
	 * @throws NotFoundException   Unknown role.
	 * @throws ValidationException Locked role, the role of open sign-up, unknown rights, rights without access, own lockout.
	 * @throws ForbiddenException  Missing rights.
	 */
	public function update( Actor $actor, string $role, array $data ): array {
		ForbiddenException::unless_in_person( $actor, 'role_rights' );
		$this->require( $actor, $role );
		$all = $this->store->roles();
		if ( ! isset( $all[ $role ] ) ) {
			NotFoundException::raise( 'role' );
		}
		if ( self::fixed( $role ) ) {
			ValidationException::raise( array( 'role' => 'locked' ) );
		}
		$before = $all[ $role ]['capabilities'];
		$after  = array_key_exists( 'capabilities', $data ) ? $this->capabilities( $data['capabilities'] ) : $before;
		if ( array_key_exists( 'visibility', $data ) && ! in_array( $data['visibility'], self::VISIBILITY, true ) ) {
			ValidationException::raise( array( 'visibility' => 'invalid' ) );
		}
		$added   = array_values( array_diff( $after, $before ) );
		$removed = array_values( array_diff( $before, $after ) );
		// Anyone who signs up gets this role: giving it Kwazi would open every contact to strangers.
		if ( array() !== $added && $role === $this->store->open_registration_role() ) {
			ValidationException::raise( array( 'role' => 'open_registration' ) );
		}
		// Never more than you have: giving a right asks for that right. Taking one away is no
		// escalation, and the administrator always keeps every right.
		foreach ( $added as $capability ) {
			if ( ! $this->permissions->can( $actor, $capability ) ) {
				ForbiddenException::raise( $capability );
			}
		}
		if ( in_array( Capability::MANAGE_CRM, $removed, true ) && $this->locks_out( $actor, $role, $all ) ) {
			ValidationException::raise( array( 'capabilities' => 'self_lockout' ) );
		}

		$visibility = $this->store->visibility();
		$from       = $visibility[ $role ] ?? $this->store->default_visibility();
		$to         = array() === $after ? $from : (string) ( $data['visibility'] ?? $from );
		if ( array() !== $added || array() !== $removed ) {
			$this->store->set_capabilities( $role, $after );
		}
		if ( array() === $after ) {
			unset( $visibility[ $role ] );
		} elseif ( array_key_exists( 'visibility', $data ) ) {
			$visibility[ $role ] = $to;
		}
		if ( $visibility !== $this->store->visibility() ) {
			$this->store->save_visibility( $visibility );
		}

		$changes = array_filter(
			array(
				'added'      => $added,
				'removed'    => $removed,
				'visibility' => $from === $to ? array() : array(
					'from' => $from,
					'to'   => $to,
				),
			)
		);
		if ( array() !== $changes ) {
			$this->events->dispatch( 'role_updated', array( $role, $changes, $actor ) );
		}
		return $this->get( $actor );
	}

	/**
	 * Checks the new rights: Kwazi capabilities only, and any right needs access to Kwazi.
	 *
	 * @param mixed $capabilities Input.
	 * @return string[]
	 *
	 * @throws ValidationException Not a list, unknown rights, or rights without access.
	 */
	private function capabilities( mixed $capabilities ): array {
		if ( ! is_array( $capabilities ) || array_filter( $capabilities, 'is_string' ) !== $capabilities ) {
			ValidationException::raise( array( 'capabilities' => 'invalid' ) );
		}
		$capabilities = array_values( array_unique( $capabilities ) );
		if ( array() !== array_diff( $capabilities, Capability::ALL ) ) {
			ValidationException::raise( array( 'capabilities' => 'unknown' ) );
		}
		if ( array() !== $capabilities && ! in_array( Capability::VIEW_CONTACTS, $capabilities, true ) ) {
			ValidationException::raise( array( 'capabilities' => 'needs_view' ) );
		}
		return $capabilities;
	}

	/**
	 * Whether taking kwazi_manage_crm from a role leaves the actor without it: none of its other
	 * roles gives it. Rights given to the user directly are not counted (the safe side).
	 *
	 * @param Actor                                                      $actor Actor.
	 * @param string                                                     $role  Role that loses it.
	 * @param array<string, array{name: string, capabilities: string[]}> $all   Every role.
	 */
	private function locks_out( Actor $actor, string $role, array $all ): bool {
		if ( null === $actor->user_id ) {
			return false;
		}
		$mine = $this->store->user_roles( $actor->user_id );
		if ( ! in_array( $role, $mine, true ) ) {
			return false;
		}
		foreach ( $mine as $other ) {
			if ( $other !== $role && in_array( Capability::MANAGE_CRM, $all[ $other ]['capabilities'] ?? array(), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Order of a role in the list.
	 *
	 * @param string $role Role slug.
	 */
	private static function rank( string $role ): int {
		return match ( $role ) {
			self::LOCKED  => 0,
			self::MANAGER => 1,
			self::STAFF   => 2,
			default       => 3,
		};
	}

	/**
	 * Roles whose rights never change here: the administrator and the Kwazi admin have every right.
	 *
	 * @param string $role Role slug.
	 */
	private static function fixed( string $role ): bool {
		return self::LOCKED === $role || self::MANAGER === $role;
	}

	/**
	 * Requires kwazi_manage_crm and promote_users, the WordPress right to give roles. A Kwazi admin
	 * has no WordPress rights: reads the roles, changes none (wp.org review 2026-12-01).
	 *
	 * @param Actor       $actor Actor.
	 * @param string|null $role  Role to change, or null to read.
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	private function require( Actor $actor, ?string $role ): void {
		if ( ! $this->permissions->can( $actor, Capability::MANAGE_CRM ) ) {
			ForbiddenException::raise( Capability::MANAGE_CRM );
		}
		if ( $this->permissions->can( $actor, self::PROMOTE ) ) {
			return;
		}
		$kwazi_admin = null !== $actor->user_id && in_array( self::MANAGER, $this->store->user_roles( $actor->user_id ), true );
		if ( ! $kwazi_admin || null !== $role ) {
			ForbiddenException::raise( self::PROMOTE );
		}
	}
}

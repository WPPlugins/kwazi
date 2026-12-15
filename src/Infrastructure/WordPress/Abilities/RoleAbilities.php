<?php
/**
 * Abilities of Settings → Roles & visibility (Fase 6a).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Abilities;

use Kwazi\Domain\Role\RoleService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Infrastructure\WordPress\Rest\JsonSchema as S;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Role abilities.
 */
final class RoleAbilities {

	/**
	 * Definitions by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		$capabilities = S::list(
			array(
				'type' => 'string',
				'enum' => Capability::ALL,
			)
		);
		$visibility   = array(
			'type'        => 'string',
			'enum'        => RoleService::VISIBILITY,
			'description' => 'all: every contact and appointment; own: contacts the user owns and appointments with them.',
		);
		$roles        = S::object(
			array(
				'roles'     => S::list(
					S::object(
						array(
							'role'         => S::string(),
							'name'         => S::string(),
							'capabilities' => $capabilities,
							'visibility'   => $visibility,
							'locked'       => array(
								'type'        => 'boolean',
								'description' => 'The administrator and the Kwazi admin: always every right.',
							),
							'editable'     => array(
								'type'        => 'boolean',
								'description' => 'Whether the reader may change this role (needs WordPress\' promote_users).',
							),
							'signup'       => array(
								'type'        => 'boolean',
								'description' => 'Anyone who signs up on the site gets this role. It cannot be given Kwazi rights.',
							),
						)
					)
				),
				'available' => S::list(
					S::object(
						array(
							'role' => S::string(),
							'name' => S::string(),
						)
					)
				),
			)
		);
		return array(
			'kwazi/get-roles' => array(
				'label'       => __( 'Get roles and visibility', 'kwazi' ),
				'description' => __( 'Returns what each role may do in Kwazi (its Kwazi capabilities) and which records it sees (all, or only its own contacts and appointments), plus the roles that can be added. The administrator is fixed. Needs the right to give users roles.', 'kwazi' ),
				'capability'  => Capability::MANAGE_CRM,
				'kind'        => 'read',
				'input'       => S::input( array() ),
				'output'      => $roles,
				'run'         => static fn( array $in, Actor $actor ) => Plugin::services()->roles()->get( $actor ),
			),
		);
	}
}

<?php
/**
 * REST routes of Settings → Roles & visibility (Fase 6a).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Role\RoleService;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Plugin;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Role routes.
 */
final class RolesController {

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		register_rest_route(
			Rest::NAMESPACE,
			'/settings/roles',
			array(
				'methods'             => 'GET',
				'callback'            => fn() => Rest::handle( fn() => Rest::respond( Plugin::services()->roles()->get( Rest::actor() ) ) ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/settings/roles/(?P<role>[a-z0-9_-]+)',
			array(
				'methods'             => 'PATCH',
				'callback'            => fn( WP_REST_Request $request ) => Rest::handle( fn() => Rest::respond( Plugin::services()->roles()->update( Rest::actor(), (string) $request['role'], Rest::body( $request ) ) ) ),
				'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::MANAGE_CRM ), 'role_rights' ),
				'args'                => array(
					'capabilities' => array(
						'type'  => 'array',
						'items' => array(
							'type' => 'string',
							'enum' => Capability::ALL,
						),
					),
					'visibility'   => array(
						'type' => 'string',
						'enum' => RoleService::VISIBILITY,
					),
				),
			)
		);
	}
}

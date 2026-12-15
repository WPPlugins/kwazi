<?php
/**
 * REST routes for API access (Fase 4d, B11): which roles may make and use Kwazi API keys.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Shared\Capability;
use Kwazi\Infrastructure\WordPress\Integrations\AiStatus;
use Kwazi\Plugin;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * API access routes, and the status for AI assistants.
 */
final class ApiAccessController {

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		$this->ai();
		register_rest_route(
			Rest::NAMESPACE,
			'/settings/api-access',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => fn() => Rest::handle( fn() => Rest::respond( self::shape( Plugin::services()->api_access()->get( Rest::actor() ) ) ) ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_INTEGRATIONS ) ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => fn( WP_REST_Request $request ) => Rest::handle( fn() => Rest::respond( self::shape( Plugin::services()->api_access()->update( Rest::actor(), Rest::body( $request ) ) ) ) ),
					'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::MANAGE_INTEGRATIONS ), 'api_access' ),
					'args'                => array(
						'roles' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
				),
			)
		);
	}

	/**
	 * GET /integrations/ai (Fase 6f).
	 */
	private function ai(): void {
		register_rest_route(
			Rest::NAMESPACE,
			'/integrations/ai',
			array(
				'methods'             => 'GET',
				'callback'            => fn() => Rest::handle( fn() => Rest::respond( AiStatus::get( Rest::actor() ) ) ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_INTEGRATIONS ) ),
			)
		);
	}

	/**
	 * The answer: allowed roles and the roles to choose from as a list.
	 *
	 * @param array{roles: string[], available: array<string, string>} $access Access.
	 * @return array<string, mixed>
	 */
	public static function shape( array $access ): array {
		return array(
			'roles'     => $access['roles'],
			'available' => array_map(
				static fn( string $slug, string $name ) => array(
					'role' => $slug,
					'name' => $name,
				),
				array_keys( $access['available'] ),
				$access['available']
			),
		);
	}
}

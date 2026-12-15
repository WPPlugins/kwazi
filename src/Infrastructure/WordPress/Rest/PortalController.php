<?php
/**
 * REST routes of Settings → Portal (Fase 5c).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Shared\Capability;
use Kwazi\Plugin;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Portal settings routes.
 */
final class PortalController {

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		register_rest_route(
			Rest::NAMESPACE,
			'/settings/portal',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => fn() => Rest::handle( fn() => Rest::respond( Plugin::services()->portal_settings()->get( Rest::actor() ) ) ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => fn( WP_REST_Request $request ) => Rest::handle( fn() => Rest::respond( Plugin::services()->portal_settings()->update( Rest::actor(), Rest::body( $request ) ) ) ),
					'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::MANAGE_CRM ), 'portal' ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/settings/portal/check-host',
			array(
				'methods'             => 'POST',
				'callback'            => fn() => Rest::handle( fn() => Rest::respond( Plugin::services()->portal_settings()->check_host( Rest::actor() ) ) ),
				'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::MANAGE_CRM ), 'portal' ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/settings/portal/path',
			array(
				'methods'             => 'GET',
				'callback'            => fn( WP_REST_Request $request ) => Rest::handle( fn() => Rest::respond( Plugin::services()->portal_settings()->check_path( Rest::actor(), (string) $request['path'] ) ) ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				'args'                => array(
					'path' => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 100,
					),
				),
			)
		);
	}
}

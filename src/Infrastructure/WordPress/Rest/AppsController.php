<?php
/**
 * REST routes of Settings → Apps (Fase 6b).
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
 * App routes.
 */
final class AppsController {

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		register_rest_route(
			Rest::NAMESPACE,
			'/apps',
			array(
				'methods'             => 'GET',
				'callback'            => fn() => Rest::handle( fn() => Rest::respond( Plugin::services()->apps()->list( Rest::actor() ) ) ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/apps/(?P<app>[a-z][a-z0-9-]+)',
			array(
				'methods'             => 'PATCH',
				'callback'            => fn( WP_REST_Request $request ) => Rest::handle( fn() => Rest::respond( Plugin::services()->apps()->update( Rest::actor(), (string) $request['app'], (bool) $request['enabled'] ) ) ),
				'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::MANAGE_CRM ), 'apps' ),
				'args'                => array(
					'enabled' => array(
						'type'     => 'boolean',
						'required' => true,
					),
				),
			)
		);
	}
}

<?php
/**
 * REST routes of Settings → General (Fase 6c).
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
 * General settings routes.
 */
final class GeneralController {

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		register_rest_route(
			Rest::NAMESPACE,
			'/settings/general',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => fn() => Rest::handle( fn() => Rest::respond( Plugin::services()->general_settings()->get( Rest::actor() ) ) ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => fn( WP_REST_Request $request ) => Rest::handle( fn() => Rest::respond( Plugin::services()->general_settings()->update( Rest::actor(), Rest::body( $request ) ) ) ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
			)
		);
		// The trusted proxy header is administration: only a person in Kwazi changes it.
		register_rest_route(
			Rest::NAMESPACE,
			'/settings/general/ip-header',
			array(
				'methods'             => 'PUT',
				'callback'            => fn( WP_REST_Request $request ) => Rest::handle( fn() => Rest::respond( Plugin::services()->general_settings()->set_ip_header( Rest::actor(), Rest::body( $request )['ip_header'] ?? null ) ) ),
				'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::MANAGE_CRM ), 'ip_header' ),
			)
		);
	}
}

<?php
/**
 * /kwazi/v1/overview: the overview screen in one call. Translation only: OverviewService composes it.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Shared\Capability;
use Kwazi\Plugin;
use WP_Error;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Overview route.
 */
final class OverviewController {

	/**
	 * Registers the route.
	 */
	public function register(): void {
		register_rest_route(
			Rest::NAMESPACE,
			'/overview',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'show' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
			)
		);
	}

	/**
	 * GET /overview.
	 */
	public function show(): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::overview( Plugin::services()->overview()->get( Rest::actor(), time() ) ) ) );
	}
}

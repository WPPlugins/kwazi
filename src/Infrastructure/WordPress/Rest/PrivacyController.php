<?php
/**
 * /kwazi/v1/privacy: personal data requests outside Tools, e.g. from a helpdesk integration (B11).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Privacy\PrivacyService;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy routes.
 */
final class PrivacyController {

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		$email = array(
			'email' => array(
				'type'      => 'string',
				'format'    => 'email',
				'maxLength' => 190,
				'required'  => true,
			),
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/privacy/personal-data',
			array(
				// POST: the email address stays out of URLs and server logs (it only reads).
				'methods'             => 'POST',
				'callback'            => array( $this, 'export' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				'args'                => $email,
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/privacy/erase',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'erase' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				'args'                => $email,
			)
		);
	}

	/**
	 * POST /privacy/personal-data with { email }: everything about the person, or null.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function export( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$data = $this->privacy()->export( Rest::actor(), (string) $request['email'] );
				return Rest::respond( null === $data ? null : Json::personal_data( $data ) );
			}
		);
	}

	/**
	 * POST /privacy/erase with { email }: permanent.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function erase( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( array( 'erased' => $this->privacy()->erase( Rest::actor(), (string) $request['email'] ) ) ) );
	}

	/**
	 * Privacy service.
	 */
	private function privacy(): PrivacyService {
		return Plugin::services()->privacy();
	}
}

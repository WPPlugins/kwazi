<?php
/**
 * Marketing consent: the team asks or unsubscribes (/contacts/{id}/marketing/…), the person confirms
 * or unsubscribes with the token from a mail (/marketing/…, public).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Marketing\MarketingService;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\RateLimitedException;
use Kwazi\Infrastructure\WordPress\ClientIp;
use Kwazi\Infrastructure\WordPress\PublicRateLimit;
use Kwazi\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Marketing routes.
 */
final class MarketingController {

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		$id = Rest::ID;
		register_rest_route(
			Rest::NAMESPACE,
			"/contacts/$id/marketing/request",
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'request' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::EDIT_CONTACTS ) ),
				'args'                => array( 'reason' => Rest::text_arg( 255 ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/contacts/$id/marketing/unsubscribe",
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'unsubscribe' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::EDIT_CONTACTS ) ),
			)
		);
		$token = array(
			'token' => array(
				'type'      => 'string',
				'required'  => true,
				'maxLength' => 200,
			),
		);
		// Public on purpose: people without an account use these. The token is the authorisation; rate limited per IP.
		register_rest_route(
			Rest::NAMESPACE,
			'/marketing/confirm',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'confirm' ),
				'permission_callback' => '__return_true',
				'args'                => $token,
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/marketing/unsubscribe',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'unsubscribe_by_token' ),
				'permission_callback' => '__return_true',
				'args'                => $token,
			)
		);
	}

	/**
	 * POST /contacts/{id}/marketing/request with an optional reason: mails a confirmation link.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function request( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::contact( $this->marketing()->request( Rest::actor(), $request['id'], $request['reason'] ) ) ) );
	}

	/**
	 * POST /contacts/{id}/marketing/unsubscribe.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function unsubscribe( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::contact( $this->marketing()->unsubscribe( Rest::actor(), $request['id'] ) ) ) );
	}

	/**
	 * POST /marketing/confirm with the token from the mail.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function confirm( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				self::limit();
				return Rest::respond( array( 'confirmed' => $this->marketing()->confirm( (string) $request['token'], ClientIp::hash() ) ) );
			}
		);
	}

	/**
	 * POST /marketing/unsubscribe with the token from an unsubscribe link.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function unsubscribe_by_token( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				self::limit();
				return Rest::respond( array( 'unsubscribed' => $this->marketing()->unsubscribe_by_token( (string) $request['token'] ) ) );
			}
		);
	}

	/**
	 * Throws when this visitor sent too many public requests.
	 *
	 * @throws RateLimitedException Over the limit.
	 */
	private static function limit(): void {
		if ( ! PublicRateLimit::allow( 'marketing' ) ) {
			RateLimitedException::raise();
		}
	}

	/**
	 * Marketing service.
	 */
	private function marketing(): MarketingService {
		return Plugin::services()->marketing();
	}
}

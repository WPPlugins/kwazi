<?php
/**
 * REST routes for webhooks (Fase 4b, B11): /webhooks, /webhooks/{id}, its secret, test and
 * deliveries, and /webhook-deliveries/{id}. Everything needs kwazi_manage_integrations.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Integration\WebhookDelivery;
use Kwazi\Domain\Integration\WebhookService;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Webhook routes.
 */
final class WebhooksController {

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		$id   = Rest::ID;
		$args = array(
			'name'   => Rest::text_arg( 190 ),
			'url'    => array(
				'type'      => 'string',
				'maxLength' => 500,
			),
			'events' => array(
				'type'  => 'array',
				'items' => array( 'type' => 'string' ),
			),
			'active' => array( 'type' => 'boolean' ),
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/webhooks/events',
			array(
				'methods'             => 'GET',
				'callback'            => fn() => Rest::handle( fn() => Rest::respond( $this->webhooks()->events( Rest::actor() ) ) ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_INTEGRATIONS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/webhooks',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => fn() => Rest::handle( fn() => Rest::respond( array_map( array( Json::class, 'webhook' ), $this->webhooks()->all( Rest::actor() ) ) ) ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_INTEGRATIONS ) ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_INTEGRATIONS ) ),
					'args'                => $args,
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/webhooks/$id",
			array(
				array(
					'methods'             => 'GET',
					'callback'            => fn( WP_REST_Request $request ) => Rest::handle( fn() => Rest::respond( Json::webhook( $this->webhooks()->get( Rest::actor(), $request['id'] ) ) ) ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_INTEGRATIONS ) ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => fn( WP_REST_Request $request ) => Rest::handle( fn() => Rest::respond( Json::webhook( $this->webhooks()->update( Rest::actor(), $request['id'], Rest::body( $request ) ) ) ) ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_INTEGRATIONS ) ),
					'args'                => $args,
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_INTEGRATIONS ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/webhooks/$id/secret",
			array(
				'methods'             => 'POST',
				'callback'            => fn( WP_REST_Request $request ) => Rest::handle( fn() => Rest::respond( self::with_secret( $this->webhooks()->regenerate( Rest::actor(), $request['id'] ) ) ) ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_INTEGRATIONS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/webhooks/$id/test",
			array(
				'methods'             => 'POST',
				'callback'            => fn( WP_REST_Request $request ) => Rest::handle( fn() => Rest::respond( Json::webhook_delivery( $this->webhooks()->test( Rest::actor(), $request['id'] ) ) ) ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_INTEGRATIONS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/webhooks/$id/deliveries",
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'deliveries' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_INTEGRATIONS ) ),
				'args'                => array(
					'status'   => array(
						'type' => 'string',
						'enum' => WebhookDelivery::STATUSES,
					),
					'cursor'   => array(
						'type'      => 'string',
						'maxLength' => 64,
					),
					'per_page' => ContactsController::per_page_arg(),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/webhook-deliveries/$id",
			array(
				'methods'             => 'GET',
				'callback'            => fn( WP_REST_Request $request ) => Rest::handle( fn() => Rest::respond( Json::webhook_delivery( $this->webhooks()->delivery( Rest::actor(), $request['id'] ) ) ) ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_INTEGRATIONS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/webhook-deliveries/$id/resend",
			array(
				'methods'             => 'POST',
				'callback'            => fn( WP_REST_Request $request ) => Rest::handle( fn() => Rest::respond( Json::webhook_delivery( $this->webhooks()->resend( Rest::actor(), $request['id'] ) ) ) ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_INTEGRATIONS ) ),
			)
		);
	}

	/**
	 * POST /webhooks: the answer holds the secret, once.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( self::with_secret( $this->webhooks()->create( Rest::actor(), Rest::body( $request ) ) ), 201 ) );
	}

	/**
	 * DELETE /webhooks/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function delete( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$this->webhooks()->delete( Rest::actor(), $request['id'] );
				return Rest::respond( null, 204 );
			}
		);
	}

	/**
	 * GET /webhooks/{id}/deliveries.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function deliveries( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			fn() => Rest::respond(
				Json::page(
					$this->webhooks()->deliveries(
						Rest::actor(),
						$request['id'],
						array_filter(
							array(
								'status' => $request['status'],
								'cursor' => $request['cursor'],
								'limit'  => (int) ( $request['per_page'] ?? 25 ),
							),
							static fn( $value ) => null !== $value
						)
					),
					array( Json::class, 'webhook_delivery' )
				)
			)
		);
	}

	/**
	 * A webhook and its secret.
	 *
	 * @param array{webhook: \Kwazi\Domain\Integration\Webhook, secret: string} $made Made.
	 * @return array<string, mixed>
	 */
	public static function with_secret( array $made ): array {
		return array(
			'webhook' => Json::webhook( $made['webhook'] ),
			'secret'  => $made['secret'],
		);
	}

	/**
	 * The service.
	 */
	private function webhooks(): WebhookService {
		return Plugin::services()->webhooks();
	}
}

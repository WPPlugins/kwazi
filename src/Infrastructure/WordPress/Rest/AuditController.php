<?php
/**
 * REST routes for the audit log (Fase 4c, B11): read and export only, with
 * kwazi_manage_integrations. There is no route to change or delete an entry.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Audit log routes.
 */
final class AuditController {

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		$filters = array(
			// Empty is no filter, as for action.
			'channel' => array(
				'type'        => 'string',
				'enum'        => array_merge( Actor::CHANNELS, array( '' ) ),
				'description' => 'Empty for every channel.',
			),
			'action'  => array(
				'type'      => 'string',
				'maxLength' => 60,
			),
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/audit-log',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'index' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_INTEGRATIONS ) ),
				'args'                => $filters + array(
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
			'/exports/audit-log.csv',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'export' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_INTEGRATIONS ) ),
				'args'                => $filters,
			)
		);
	}

	/**
	 * GET /audit-log.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function index( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			fn() => Rest::respond(
				Json::page(
					Plugin::services()->audit()->find(
						Rest::actor(),
						self::filters( $request ) + array(
							'cursor' => $request['cursor'],
							'limit'  => (int) ( $request['per_page'] ?? 25 ),
						)
					),
					array( Json::class, 'audit_entry' )
				)
			)
		);
	}

	/**
	 * GET /exports/audit-log.csv.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function export( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::csv( Plugin::services()->audit()->export( Rest::actor(), self::filters( $request ) ), 'audit-log-' . gmdate( 'Y-m-d' ) . '.csv' ) );
	}

	/**
	 * Channel and action.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private static function filters( WP_REST_Request $request ): array {
		return array(
			'channel' => $request['channel'],
			'action'  => $request['action'],
		);
	}
}

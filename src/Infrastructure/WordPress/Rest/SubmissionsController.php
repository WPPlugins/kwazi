<?php
/**
 * /kwazi/v1/submissions and /exports/submissions.csv. Visibility follows the linked contact (SubmissionService).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Submission\Submission;
use Kwazi\Domain\Submission\SubmissionService;
use Kwazi\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Submission routes.
 */
final class SubmissionsController {

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		$id      = Rest::ID;
		$filters = array(
			'form'   => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'status' => array(
				'type' => 'string',
				'enum' => Submission::STATUSES,
			),
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/submissions',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'index' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				'args'                => $filters + array(
					'contact'       => array(
						'type'   => 'string',
						'format' => 'uuid',
					),
					'per_page'      => ContactsController::per_page_arg(),
					'cursor'        => Rest::text_arg( 64 ),
					'created_since' => array(
						'type'        => 'string',
						'format'      => 'date-time',
						'description' => 'Only submissions received at or after this moment (ISO 8601). Submissions do not change after they are sent, so poll on this.',
					),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/submissions/$id",
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'show' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_FORMS ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/submissions/$id/not-spam",
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'not_spam' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_FORMS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/exports/submissions.csv',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'export' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_FORMS ) ),
				'args'                => $filters + array(
					'separator' => array(
						'type'    => 'string',
						'enum'    => array( ',', ';' ),
						'default' => ',',
					),
				),
			)
		);
	}

	/**
	 * GET /submissions, newest first.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function index( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			fn() => Rest::respond(
				Json::page(
					$this->submissions()->find( Rest::actor(), self::filters( $request ) + array( 'limit' => (int) $request['per_page'] ) ),
					array( Json::class, 'submission' )
				)
			)
		);
	}

	/**
	 * GET /submissions/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::submission( $this->submissions()->get( Rest::actor(), $request['id'] ) ) ) );
	}

	/**
	 * POST /submissions/{id}/not-spam: processed as if it came in normally.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function not_spam( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::submission( $this->submissions()->not_spam( Rest::actor(), $request['id'] ) ) ) );
	}

	/**
	 * DELETE /submissions/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function delete( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$this->submissions()->delete( Rest::actor(), $request['id'] );
				return Rest::respond( null, 204 );
			}
		);
	}

	/**
	 * GET /exports/submissions.csv with the list filters.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function export( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			fn() => Rest::csv(
				$this->submissions()->csv( Rest::actor(), self::filters( $request ), (string) $request['separator'] )['csv'],
				'submissions-' . gmdate( 'Y-m-d' ) . '.csv'
			)
		);
	}

	/**
	 * Service filters from the request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private static function filters( WP_REST_Request $request ): array {
		return array_filter(
			array(
				'form_id'       => null === $request['form'] ? null : (int) $request['form'],
				'status'        => $request['status'],
				'contact'       => $request['contact'],
				'cursor'        => $request['cursor'],
				'created_since' => Rest::utc( $request['created_since'] ),
			),
			static fn( $value ) => null !== $value
		);
	}

	/**
	 * Submission service.
	 */
	private function submissions(): SubmissionService {
		return Plugin::services()->submissions();
	}
}

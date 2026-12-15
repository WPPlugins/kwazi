<?php
/**
 * /kwazi/v1/organizations. Translation only: every rule lives in OrganizationService.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Organization\OrganizationQuery;
use Kwazi\Domain\Organization\OrganizationService;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Organization routes.
 */
final class OrganizationsController {

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		$id      = Rest::ID;
		$contact = str_replace( '<id>', '<contact_id>', Rest::ID );
		register_rest_route(
			Rest::NAMESPACE,
			'/organizations',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'index' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
					'args'                => array(
						'search'        => Rest::text_arg( 100 ),
						'updated_since' => array(
							'type'   => 'string',
							'format' => 'date-time',
						),
						'owner'         => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'per_page'      => ContactsController::per_page_arg(),
						'cursor'        => Rest::text_arg( 64 ),
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::EDIT_CONTACTS ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/organizations/duplicates',
			array(
				// POST: the email address stays out of URLs and server logs (it only reads).
				'methods'             => 'POST',
				'callback'            => array( $this, 'duplicates' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				'args'                => array(
					'name'       => Rest::text_arg( 190 ),
					'vat_number' => Rest::text_arg( 30 ),
					'email'      => Rest::text_arg( 190 ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/organizations/possible-duplicates',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'possible_duplicates' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/organizations/$id/not-duplicate",
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'not_duplicate' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::EDIT_CONTACTS ) ),
				'args'                => array( 'other_id' => Rest::other_id_arg() ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/organizations/$id/merge",
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'merge' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::DELETE_CONTACTS ) ),
				'args'                => array( 'other_id' => Rest::other_id_arg() ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/organizations/$id",
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'show' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::EDIT_CONTACTS ) ),
					'args'                => array( 'mode' => ContactsController::mode_arg() ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::DELETE_CONTACTS ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/organizations/$id/restore",
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'restore' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::DELETE_CONTACTS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/organizations/$id/contacts",
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'people' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/organizations/$id/activities",
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'activities' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				'args'                => array(
					'per_page' => ContactsController::per_page_arg(),
					'cursor'   => Rest::text_arg( 64 ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/organizations/$id/contacts/$contact",
			array(
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'link' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::EDIT_CONTACTS ) ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'unlink' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::EDIT_CONTACTS ) ),
				),
			)
		);
	}

	/**
	 * GET /organizations.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function index( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$query                = new OrganizationQuery();
		$query->search        = $request['search'];
		$query->updated_since = Rest::utc( $request['updated_since'] );
		$query->owner_user_id = $request['owner'];
		$query->limit         = (int) $request['per_page'];
		$query->cursor        = $request['cursor'];

		return Rest::handle( fn() => Rest::respond( Json::page( $this->organizations()->find( Rest::actor(), $query ), array( Json::class, 'organization' ) ) ) );
	}

	/**
	 * POST /organizations.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::organization( $this->organizations()->create( Rest::actor(), Rest::body( $request ) ) ), 201 ) );
	}

	/**
	 * GET /organizations/duplicates?name=&vat_number=&email=: existing organizations that look the same.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function duplicates( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			fn() => Rest::respond(
				array_map(
					array( Json::class, 'similar_organization' ),
					$this->organizations()->find_duplicates( Rest::actor(), (string) $request['name'], (string) $request['vat_number'], (string) $request['email'] )
				)
			)
		);
	}

	/**
	 * GET /organizations/possible-duplicates: pairs that may be the same organization.
	 */
	public function possible_duplicates(): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( array_map( array( Json::class, 'organization_pair' ), $this->organizations()->possible_duplicates( Rest::actor() ) ) ) );
	}

	/**
	 * POST /organizations/{id}/not-duplicate with other_id.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function not_duplicate( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$this->organizations()->dismiss_duplicate( Rest::actor(), $request['id'], $request['other_id'] );
				return Rest::respond( null, 204 );
			}
		);
	}

	/**
	 * POST /organizations/{id}/merge with other_id: the other organization merges into this one and disappears.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function merge( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::organization( $this->organizations()->merge( Rest::actor(), $request['id'], $request['other_id'] ) ) ) );
	}

	/**
	 * GET /organizations/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::organization( $this->organizations()->get( Rest::actor(), $request['id'] ) ) ) );
	}

	/**
	 * PATCH /organizations/{id}. Fills empty fields only, unless mode=overwrite.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			fn() => Rest::respond(
				Json::organization( $this->organizations()->update( Rest::actor(), $request['id'], Rest::body( $request, array( 'mode' ) ), $request['mode'] ) )
			)
		);
	}

	/**
	 * DELETE /organizations/{id}: to the trash.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function delete( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$this->organizations()->delete( Rest::actor(), $request['id'] );
				return Rest::respond( null, 204 );
			}
		);
	}

	/**
	 * POST /organizations/{id}/restore.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function restore( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::organization( $this->organizations()->restore( Rest::actor(), $request['id'] ) ) ) );
	}

	/**
	 * GET /organizations/{id}/contacts: linked people the user may see.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function people( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			fn() => Rest::respond( array_map( array( Json::class, 'contact_link' ), $this->organizations()->people( Rest::actor(), $request['id'] ) ) )
		);
	}

	/**
	 * GET /organizations/{id}/activities: the organization and its visible people.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function activities( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			fn() => Rest::respond(
				Json::page( $this->organizations()->activities( Rest::actor(), $request['id'], (int) $request['per_page'], $request['cursor'] ), array( Json::class, 'activity' ) )
			)
		);
	}

	/**
	 * PUT /organizations/{id}/contacts/{contact_id} with optional role and is_primary.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function link( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = Rest::body( $request );
		return Rest::handle(
			function () use ( $request, $body ) {
				$role = isset( $body['role'] ) && is_scalar( $body['role'] ) ? (string) $body['role'] : null;
				$this->organizations()->link( Rest::actor(), $request['id'], $request['contact_id'], $role, filter_var( $body['is_primary'] ?? false, FILTER_VALIDATE_BOOLEAN ) );
				return Rest::respond( null, 204 );
			}
		);
	}

	/**
	 * DELETE /organizations/{id}/contacts/{contact_id}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function unlink( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$this->organizations()->unlink( Rest::actor(), $request['id'], $request['contact_id'] );
				return Rest::respond( null, 204 );
			}
		);
	}

	/**
	 * Organization service.
	 */
	private function organizations(): OrganizationService {
		return Plugin::services()->organizations();
	}
}

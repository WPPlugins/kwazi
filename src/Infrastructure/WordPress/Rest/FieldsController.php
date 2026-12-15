<?php
/**
 * /kwazi/v1/fields and /kwazi/v1/field-groups. Translation only: every rule lives in FieldService.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Field\FieldService;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Field library routes.
 */
final class FieldsController {

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		$id     = Rest::ID;
		$entity = array(
			'type'     => 'string',
			'enum'     => array_keys( FieldService::ENTITIES ),
			'required' => true,
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/fields',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'index' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
					'args'                => array(
						'entity'           => $entity,
						'include_archived' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/fields/$id",
			array(
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'archive' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/field-groups',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'groups' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
					'args'                => array( 'entity' => $entity ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create_group' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/field-groups/$id",
			array(
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_group' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete_group' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
			)
		);
	}

	/**
	 * GET /fields?entity=contact.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function index( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			fn() => Rest::respond( array_map( array( Json::class, 'field' ), $this->fields()->for_entity( Rest::actor(), $request['entity'], (bool) $request['include_archived'] ) ) )
		);
	}

	/**
	 * POST /fields with entity, label, type and settings (options, group, show_in_list).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body     = Rest::body( $request );
		$settings = array_diff_key( $body, array_flip( array( 'entity', 'label', 'type' ) ) );
		return Rest::handle(
			fn() => Rest::respond(
				Json::field( $this->fields()->create_field( Rest::actor(), Rest::text( $body, 'entity' ), Rest::text( $body, 'label' ), Rest::text( $body, 'type' ), $settings ) ),
				201
			)
		);
	}

	/**
	 * PATCH /fields/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::field( $this->fields()->update_field( Rest::actor(), $request['id'], Rest::body( $request ) ) ) ) );
	}

	/**
	 * DELETE /fields/{id}: archives; values are kept.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function archive( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::field( $this->fields()->archive_field( Rest::actor(), $request['id'] ) ) ) );
	}

	/**
	 * GET /field-groups?entity=contact.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function groups( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( array_map( array( Json::class, 'group' ), $this->fields()->groups( Rest::actor(), $request['entity'] ) ) ) );
	}

	/**
	 * POST /field-groups with entity and label.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create_group( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = Rest::body( $request );
		return Rest::handle(
			fn() => Rest::respond( Json::group( $this->fields()->create_group( Rest::actor(), Rest::text( $body, 'entity' ), Rest::text( $body, 'label' ) ) ), 201 )
		);
	}

	/**
	 * PATCH /field-groups/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update_group( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::group( $this->fields()->update_group( Rest::actor(), $request['id'], Rest::body( $request ) ) ) ) );
	}

	/**
	 * DELETE /field-groups/{id}: fields stay, without group.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function delete_group( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$this->fields()->delete_group( Rest::actor(), $request['id'] );
				return Rest::respond( null, 204 );
			}
		);
	}

	/**
	 * Field service.
	 */
	private function fields(): FieldService {
		return Plugin::services()->fields();
	}
}

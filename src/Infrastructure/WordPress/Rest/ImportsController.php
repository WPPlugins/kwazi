<?php
/**
 * /kwazi/v1/imports and /kwazi/v1/exports. Translation only: every rule lives in the services.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Contact\ContactQuery;
use Kwazi\Domain\Organization\OrganizationQuery;
use Kwazi\Domain\Import\ImportService;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Infrastructure\WordPress\ImportRunner;
use Kwazi\Infrastructure\WordPress\Team;
use Kwazi\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Import and export routes.
 */
final class ImportsController {

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		$id = Rest::ID;
		register_rest_route(
			Rest::NAMESPACE,
			'/imports',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::IMPORT_CONTACTS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/imports/$id",
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'show' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::IMPORT_CONTACTS ) ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'configure' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::IMPORT_CONTACTS ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/imports/$id/start",
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'start' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::IMPORT_CONTACTS ) ),
				// Like kwazi/start-import: a mapping or options that is not one is refused, not ignored.
				'args'                => array(
					'mapping' => Rest::structure( JsonSchema::import()['properties']['mapping'] ),
					'options' => Rest::structure( JsonSchema::input( JsonSchema::import()['properties']['options']['properties'] ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/imports/$id/errors.csv",
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'errors' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::IMPORT_CONTACTS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/exports/contacts.csv',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'export' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::EXPORT_CONTACTS ) ),
				'args'                => ContactsController::filter_args() + array(
					'created_since' => array(
						'type'   => 'string',
						'format' => 'date-time',
					),
					'ids'           => array(
						'type'     => 'array',
						'items'    => array(
							'type'   => 'string',
							'format' => 'uuid',
						),
						'maxItems' => 100,
					),
					'separator'     => array(
						'type'    => 'string',
						'enum'    => array( ',', ';' ),
						'default' => ',',
					),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/exports/organizations.csv',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'export_organizations' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::EXPORT_CONTACTS ) ),
				'args'                => array(
					'search'    => Rest::text_arg( 100 ),
					'owner'     => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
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
	 * POST /imports with { file_name, csv }.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = Rest::body( $request );
		return Rest::handle(
			fn() => Rest::respond( Json::import( $this->imports()->create( Rest::actor(), (string) ( $body['file_name'] ?? '' ), (string) ( $body['csv'] ?? '' ) ) ), 201 )
		);
	}

	/**
	 * GET /imports/{id}. A poll also processes the next batch of a running import.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$import = $this->imports()->get( Rest::actor(), $request['id'] );
				if ( 'running' === $import->status ) {
					ImportRunner::step( $import->uuid );
					$import = $this->imports()->get( Rest::actor(), $request['id'] );
				}
				return Rest::respond( Json::import( $import ) );
			}
		);
	}

	/**
	 * PATCH /imports/{id} with { mapping, options }.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function configure( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = Rest::body( $request );
		return Rest::handle(
			function () use ( $request, $body ) {
				$import = $this->imports()->get( Rest::actor(), $request['id'] );
				return Rest::respond(
					Json::import(
						$this->imports()->configure(
							Rest::actor(),
							$request['id'],
							isset( $body['mapping'] ) && is_array( $body['mapping'] ) ? $body['mapping'] : $import->mapping,
							isset( $body['options'] ) && is_array( $body['options'] ) ? $body['options'] : array()
						)
					)
				);
			}
		);
	}

	/**
	 * POST /imports/{id}/start: starts and runs the first batch right away.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function start( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = Rest::body( $request );
		return Rest::handle(
			function () use ( $request, $body ) {
				$this->imports()->start(
					Rest::actor(),
					$request['id'],
					isset( $body['mapping'] ) && is_array( $body['mapping'] ) ? $body['mapping'] : null,
					isset( $body['options'] ) && is_array( $body['options'] ) ? $body['options'] : null
				);
				ImportRunner::step( $request['id'] );
				return Rest::respond( Json::import( $this->imports()->get( Rest::actor(), $request['id'] ) ) );
			}
		);
	}

	/**
	 * GET /imports/{id}/errors.csv.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function errors( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::csv( $this->imports()->error_report( Rest::actor(), $request['id'] ), 'import-errors.csv' ) );
	}

	/**
	 * GET /exports/contacts.csv with the filters of the contact list.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function export( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$query                = new ContactQuery();
		$query->search        = $request['search'];
		$query->status        = $request['status'];
		$query->marketing     = $request['marketing'];
		$query->tag           = $request['tag'];
		$query->owner_user_id = $request['owner'];
		$query->organization  = $request['organization'];
		$query->created_since = Rest::utc( $request['created_since'] );
		ContactsController::apply_filters( $query, $request );
		$query->ids = null === $request['ids'] ? null : (array) $request['ids'];
		$names      = array_column( Team::members(), 'name', 'id' );

		return Rest::handle(
			fn() => Rest::csv(
				Plugin::services()->exporter()->csv( Rest::actor(), $query, (string) $request['separator'], $names )['csv'],
				'contacts-' . gmdate( 'Y-m-d' ) . '.csv'
			)
		);
	}

	/**
	 * GET /exports/organizations.csv with the filters of the organization list.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function export_organizations( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$query                = new OrganizationQuery();
		$query->search        = $request['search'];
		$query->owner_user_id = $request['owner'];
		$names                = array_column( Team::members(), 'name', 'id' );

		return Rest::handle(
			fn() => Rest::csv(
				Plugin::services()->organization_exporter()->csv( Rest::actor(), $query, (string) $request['separator'], $names )['csv'],
				'organizations-' . gmdate( 'Y-m-d' ) . '.csv'
			)
		);
	}

	/**
	 * Import service.
	 */
	private function imports(): ImportService {
		return Plugin::services()->imports();
	}
}

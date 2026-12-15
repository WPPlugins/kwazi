<?php
/**
 * /kwazi/v1/contacts and /kwazi/v1/tags. Translation only: every rule lives in ContactService.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Contact\Contact;
use Kwazi\Domain\Contact\ContactQuery;
use Kwazi\Domain\Contact\ContactService;
use Kwazi\Domain\Marketing\MarketingService;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Patch;
use Kwazi\Infrastructure\WordPress\Team;
use Kwazi\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contact routes.
 */
final class ContactsController {

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		$id = Rest::ID;
		register_rest_route(
			Rest::NAMESPACE,
			'/contacts',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'index' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
					'args'                => $this->list_args(),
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
			'/contacts/duplicates',
			array(
				// POST: the email address stays out of URLs and server logs (it only reads).
				'methods'             => 'POST',
				'callback'            => array( $this, 'duplicates' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				'args'                => array( 'email' => Rest::text_arg( 190 ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/contacts/$id",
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
					'args'                => array(
						'mode'                => self::mode_arg(),
						'expected_updated_at' => array(
							'type'        => 'string',
							'description' => 'updated_at of the contact as you loaded it. When someone saved it since, nothing is saved and you get 409 kwazi_changed with the current updated_at.',
						),
					),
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
			"/contacts/$id/restore",
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'restore' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::DELETE_CONTACTS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/contacts/$id/merge",
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'merge' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::DELETE_CONTACTS ) ),
				'args'                => array(
					'other_id'      => Rest::other_id_arg(),
					'ask_marketing' => array(
						'type'        => 'boolean',
						'description' => 'Ask the kept address for marketing consent by mail when the other contact had it (B69).',
					),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/contacts/$id/consents",
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'consents' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/contacts/$id/activities",
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'activities' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				'args'                => array(
					'per_page' => self::per_page_arg(),
					'cursor'   => Rest::text_arg( 64 ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/contacts/$id/notes",
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'add_note' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::EDIT_CONTACTS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/contacts/$id/organizations",
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'organizations' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/team',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'team' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/contacts/sources',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'sources' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/tags',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'tags' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create_tag' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::EDIT_CONTACTS ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/tags/(?P<slug>[^/]{1,100})',
			array(
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'rename_tag' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete_tag' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
			)
		);
	}

	/**
	 * GET /contacts.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function index( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$query                = new ContactQuery();
		$query->search        = $request['search'];
		$query->status        = $request['status'];
		$query->marketing     = $request['marketing'];
		$query->tag           = $request['tag'];
		$query->owner_user_id = $request['owner'];
		$query->organization  = $request['organization'];
		$query->updated_since = Rest::utc( $request['updated_since'] );
		$query->created_since = Rest::utc( $request['created_since'] );
		self::apply_filters( $query, $request );
		$query->include_deleted = (bool) $request['include_deleted'];
		$query->limit           = (int) $request['per_page'];
		$query->cursor          = $request['cursor'];

		return Rest::handle( fn() => Rest::respond( Json::page( $this->contacts()->find( Rest::actor(), $query ), array( Json::class, 'contact' ) ) ) );
	}

	/**
	 * POST /contacts.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::contact( $this->contacts()->create( Rest::actor(), Rest::body( $request ) ) ), 201 ) );
	}

	/**
	 * GET /contacts/duplicates.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function duplicates( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( $this->contacts()->find_duplicates( Rest::actor(), $request['email'] ) ) );
	}

	/**
	 * GET /contacts/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::contact( $this->contacts()->get( Rest::actor(), $request['id'] ) ) ) );
	}

	/**
	 * PATCH /contacts/{id}. Fills empty fields only, unless mode=overwrite. With expected_updated_at: 409 when changed since.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			fn() => Rest::respond(
				Json::contact( $this->contacts()->update( Rest::actor(), $request['id'], Rest::body( $request, array( 'mode', 'expected_updated_at' ) ), $request['mode'], null === $request['expected_updated_at'] ? null : (string) $request['expected_updated_at'] ) )
			)
		);
	}

	/**
	 * DELETE /contacts/{id}: to the trash.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function delete( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$this->contacts()->delete( Rest::actor(), $request['id'] );
				return Rest::respond( null, 204 );
			}
		);
	}

	/**
	 * POST /contacts/{id}/restore.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function restore( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::contact( $this->contacts()->restore( Rest::actor(), $request['id'] ) ) ) );
	}

	/**
	 * POST /contacts/{id}/merge with other_id: the other contact merges into this one and disappears.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function merge( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ask = true === ( Rest::body( $request )['ask_marketing'] ?? false );
		return Rest::handle( fn() => Rest::respond( Json::contact( Plugin::services()->marketing()->merge( Rest::actor(), $request['id'], $request['other_id'], $ask ) ) ) );
	}

	/**
	 * GET /contacts/{id}/activities.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function activities( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			fn() => Rest::respond(
				Json::page( $this->contacts()->activities( Rest::actor(), $request['id'], (int) $request['per_page'], $request['cursor'] ), array( Json::class, 'activity' ) )
			)
		);
	}

	/**
	 * GET /contacts/{id}/consents.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function consents( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( array_map( array( Json::class, 'consent' ), $this->contacts()->consents( Rest::actor(), $request['id'] ) ) ) );
	}

	/**
	 * POST /contacts/{id}/notes.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function add_note( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = Rest::body( $request );
		return Rest::handle( fn() => Rest::respond( Json::activity( $this->contacts()->add_note( Rest::actor(), $request['id'], Rest::text( $body, 'body' ) ) ), 201 ) );
	}

	/**
	 * GET /contacts/{id}/organizations.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function organizations( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			fn() => Rest::respond( array_map( array( Json::class, 'organization_link' ), Plugin::services()->organizations()->of_contact( Rest::actor(), $request['id'] ) ) )
		);
	}

	/**
	 * GET /team: people who can own contacts.
	 */
	public function team(): WP_REST_Response {
		return Rest::respond( Team::members() );
	}

	/**
	 * GET /contacts/sources.
	 */
	public function sources(): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( $this->contacts()->sources( Rest::actor() ) ) );
	}

	/**
	 * GET /tags.
	 */
	public function tags(): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( $this->contacts()->tags( Rest::actor() ) ) );
	}

	/**
	 * POST /tags: 201 when new, 200 when the tag already existed.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create_tag( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = Rest::body( $request );
		return Rest::handle(
			function () use ( $body ) {
				[ $tag, $created ] = $this->contacts()->create_tag( Rest::actor(), Rest::text( $body, 'name' ) );
				return Rest::respond( $tag, $created ? 201 : 200 );
			}
		);
	}

	/**
	 * PATCH /tags/{slug} with { name } (B68).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function rename_tag( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = Rest::body( $request );
		return Rest::handle( fn() => Rest::respond( $this->contacts()->rename_tag( Rest::actor(), rawurldecode( (string) $request['slug'] ), Rest::text( $body, 'name' ) ) ) );
	}

	/**
	 * DELETE /tags/{slug}: off every contact; answers { contacts: n } (B68).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function delete_tag( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( array( 'contacts' => $this->contacts()->delete_tag( Rest::actor(), rawurldecode( (string) $request['slug'] ) ) ) ) );
	}

	/**
	 * Update mode argument, shared with organizations.
	 *
	 * @return array<string, mixed>
	 */
	public static function mode_arg(): array {
		return array(
			'type'    => 'string',
			'enum'    => Patch::MODES,
			'default' => 'fill_empty',
		);
	}

	/**
	 * Page size argument.
	 *
	 * @return array<string, mixed>
	 */
	public static function per_page_arg(): array {
		return array(
			'type'    => 'integer',
			'minimum' => 1,
			'maximum' => 100,
			'default' => 25,
		);
	}

	/**
	 * Filters shared by the contact list and the CSV export.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function filter_args(): array {
		return array(
			'search'               => Rest::text_arg( 100 ),
			'status'               => array(
				'type' => 'string',
				'enum' => Contact::STATUSES,
			),
			'marketing'            => array(
				'type' => 'string',
				'enum' => MarketingService::STATUSES,
			),
			'tag'                  => Rest::text_arg( 100 ),
			'owner'                => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'organization'         => array(
				'type'   => 'string',
				'format' => 'uuid',
			),
			'source'               => Rest::text_arg( 50 ),
			'origin'               => array(
				'type'        => 'string',
				'enum'        => array( 'first', 'last' ),
				'description' => 'Which touch origin_source and origin_medium look at: first (default) or last.',
			),
			'origin_source'        => array(
				'type'        => 'string',
				'maxLength'   => 100,
				'description' => 'Where the contact came from (attribution source, e.g. google).',
			),
			'origin_medium'        => array(
				'type'        => 'string',
				'maxLength'   => 100,
				'description' => 'With origin_source: the medium too (e.g. cpc).',
			),
			'appointment_from'     => array(
				'type'        => 'string',
				'format'      => 'date-time',
				'description' => 'With an appointment (not cancelled or declined) starting at or after this moment.',
			),
			'appointment_to'       => array(
				'type'        => 'string',
				'format'      => 'date-time',
				'description' => 'With an appointment starting before this moment.',
			),
			'no_appointment_since' => array(
				'type'        => 'string',
				'format'      => 'date-time',
				'description' => 'Without an appointment (not cancelled or declined) since this moment, also who never had one.',
			),
		);
	}

	/**
	 * The filters of 2026-10-16 (source and appointments) and origin, shared by the list and the export.
	 *
	 * @param ContactQuery    $query   Query.
	 * @param WP_REST_Request $request Request.
	 */
	public static function apply_filters( ContactQuery $query, WP_REST_Request $request ): void {
		$query->source               = null === $request['source'] || '' === $request['source'] ? null : (string) $request['source'];
		$query->origin_touch         = 'last' === $request['origin'] ? 'last' : 'first';
		$query->origin_source        = null === $request['origin_source'] || '' === $request['origin_source'] ? null : (string) $request['origin_source'];
		$query->origin_medium        = null === $request['origin_medium'] || '' === $request['origin_medium'] ? null : (string) $request['origin_medium'];
		$query->appointment_from     = Rest::utc( $request['appointment_from'] );
		$query->appointment_to       = Rest::utc( $request['appointment_to'] );
		$query->no_appointment_since = Rest::utc( $request['no_appointment_since'] );
	}

	/**
	 * Filters of the contact list.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function list_args(): array {
		return self::filter_args() + array(
			'updated_since'   => array(
				'type'   => 'string',
				'format' => 'date-time',
			),
			'created_since'   => array(
				'type'   => 'string',
				'format' => 'date-time',
			),
			'include_deleted' => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'per_page'        => self::per_page_arg(),
			'cursor'          => Rest::text_arg( 64 ),
		);
	}

	/**
	 * Contact service.
	 */
	private function contacts(): ContactService {
		return Plugin::services()->contacts();
	}
}

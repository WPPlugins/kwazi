<?php
/**
 * /kwazi/v1 services, staff (hours, time off, meeting link, services), closures of the business and
 * the booking settings.
 * Translation only: every rule lives in ServiceCatalog and ScheduleService.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Booking\ScheduleService;
use Kwazi\Domain\Booking\ServiceCatalog;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Booking configuration routes.
 */
final class BookingSetupController {

	private const USER = '(?P<user>\d+)';

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		$id   = Rest::ID;
		$user = self::USER;
		register_rest_route(
			Rest::NAMESPACE,
			'/services',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'services' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
					'args'                => array(
						'include_archived' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create_service' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/services/$id",
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'service' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_service' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'archive_service' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/staff',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'team' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				),
				// The WordPress rights to create or promote users are checked in ScheduleService::invite.
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'invite' ),
					'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::MANAGE_CRM ), 'invite_staff' ),
				),
			)
		);
		// Own schedule needs kwazi_manage_bookings; someone else's kwazi_manage_crm (checked in ScheduleService).
		register_rest_route(
			Rest::NAMESPACE,
			"/staff/$user",
			array(
				// Meeting link, services, client replies; never the name (that route is below).
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_staff' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_BOOKINGS ) ),
				),
				// Levels (website admin, Kwazi admin) are checked in ScheduleService::remove.
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'remove_staff' ),
					'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::MANAGE_CRM ), 'remove_staff' ),
				),
			)
		);
		// The name is the WordPress display name: only a person in Kwazi changes it, also their own.
		// WordPress' edit_user for that account is checked in ScheduleService::rename.
		register_rest_route(
			Rest::NAMESPACE,
			"/staff/$user/name",
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'rename_staff' ),
				'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::MANAGE_BOOKINGS ), 'staff_name' ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/invitations',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'invitations' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/invitations/(?P<id>[0-9a-f-]{36})',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'revoke_invitation' ),
				'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::MANAGE_CRM ), 'invite_staff' ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/invitations/(?P<id>[0-9a-f-]{36})/resend',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'resend_invitation' ),
				'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::MANAGE_CRM ), 'invite_staff' ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/staff/$user/invitation",
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'resend_account_invitation' ),
				'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::MANAGE_CRM ), 'invite_staff' ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/staff/$user/role",
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'set_staff_role' ),
				'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::MANAGE_CRM ), 'staff_role' ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/staff/$user/hours",
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'hours' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'set_hours' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_BOOKINGS ) ),
					// Required: a missing or malformed week, also an empty field, must never empty the schedule.
					'args'                => array( 'hours' => Rest::structure( JsonSchema::hours() + array( 'required' => true ) ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/staff/$user/exceptions",
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'exceptions' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'add_exception' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_BOOKINGS ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/exceptions/$id",
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'delete_exception' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_BOOKINGS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/closures',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'closures' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'add_closure' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/booking-widget/embed',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'embed' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				'args'                => array(
					'service' => array(
						'type'   => 'string',
						'format' => 'uuid',
					),
					'staff'   => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/booking-widget/embed-in-page',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'embed_in_page' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				'args'                => array(
					'publish' => array(
						'type'        => 'boolean',
						'description' => 'Publish a new page right away (needs publish_pages; otherwise a draft). Not available through the ability.',
					),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/settings/booking',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'settings' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_CRM ) ),
				),
			)
		);
	}

	/**
	 * GET /booking-widget/embed?service=&staff=: shortcode and block markup.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function embed( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Plugin::services()->widget_embed()->embed( Rest::actor(), $request['service'] ?? null, null === $request['staff'] ? null : (int) $request['staff'] ) ) );
	}

	/**
	 * POST /booking-widget/embed-in-page {service, staff, page_id or new_page_title, publish}. Publish (a
	 * new page, for who may publish pages) is for people in the app: the ability always makes a draft.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function embed_in_page( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = Rest::body( $request );
		$int  = static fn( $value ) => is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ? (int) $value : null;
		return Rest::handle(
			function () use ( $body, $int ) {
				$result = Plugin::services()->widget_embed()->embed_in_page(
					Rest::actor(),
					is_string( $body['service'] ?? null ) ? $body['service'] : null,
					$int( $body['staff'] ?? null ),
					$int( $body['page_id'] ?? null ),
					is_string( $body['new_page_title'] ?? null ) ? $body['new_page_title'] : null,
					true === ( $body['publish'] ?? false )
				);
				return Rest::respond( $result, $result['created'] ? 201 : 200 );
			}
		);
	}

	/**
	 * GET /settings/booking.
	 */
	public function settings(): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Plugin::services()->booking_setup()->get( Rest::actor() ) ) );
	}

	/**
	 * PATCH /settings/booking.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update_settings( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Plugin::services()->booking_setup()->update( Rest::actor(), Rest::body( $request ) ) ) );
	}

	/**
	 * GET /services.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function services( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( array_map( array( Json::class, 'service' ), $this->catalog()->all( Rest::actor(), (bool) $request['include_archived'] ) ) ) );
	}

	/**
	 * POST /services.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create_service( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::service( $this->catalog()->create( Rest::actor(), Rest::body( $request ) ) ), 201 ) );
	}

	/**
	 * GET /services/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function service( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::service( $this->catalog()->get( Rest::actor(), $request['id'] ) ) ) );
	}

	/**
	 * PATCH /services/{id}; archived: false restores.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update_service( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::service( $this->catalog()->update( Rest::actor(), $request['id'], Rest::body( $request ) ) ) ) );
	}

	/**
	 * DELETE /services/{id}: archives (history stays).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function archive_service( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::service( $this->catalog()->archive( Rest::actor(), $request['id'] ) ) ) );
	}

	/**
	 * POST /staff {name, email}: invites a staff member (V7). 201 for a new user, 200 for an existing one.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function invite( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$result = $this->schedules()->invite( Rest::actor(), Rest::body( $request ) );
				return Rest::respond( $result, $result['created'] ? 201 : 200 );
			}
		);
	}

	/**
	 * GET /staff: the team the reader may see, with hours, services and meeting link.
	 */
	public function team(): WP_REST_Response|WP_Error {
		return Rest::handle(
			fn() => Rest::respond(
				$this->schedules()->team( Rest::actor() )
			)
		);
	}

	/**
	 * PATCH /staff/{user} with name, meeting_url and/or services (public ids).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update_staff( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$member = $this->schedules()->update_staff( Rest::actor(), (int) $request['user'], Rest::body( $request ) );
				return Rest::respond( $member );
			}
		);
	}

	/**
	 * PUT /staff/{user}/name with { name }.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function rename_staff( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = Rest::body( $request );
		return Rest::handle( fn() => Rest::respond( $this->schedules()->rename( Rest::actor(), (int) $request['user'], $body['name'] ?? null ) ) );
	}

	/**
	 * POST /invitations/{id}/resend: the invitation again, with a new link (B93).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function resend_invitation( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$this->schedules()->resend_invitation( Rest::actor(), (string) $request['id'] );
				return Rest::respond( null, 204 );
			}
		);
	}

	/**
	 * POST /staff/{user}/invitation: a new account that never signed in gets its mail again (B93).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function resend_account_invitation( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$this->schedules()->resend_account_invitation( Rest::actor(), (int) $request['user'] );
				return Rest::respond( null, 204 );
			}
		);
	}

	/**
	 * GET /invitations: invitations that wait.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function invitations( WP_REST_Request $request ): WP_REST_Response|WP_Error { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Route callback signature.
		return Rest::handle( fn() => Rest::respond( $this->schedules()->invitations( Rest::actor() ) ) );
	}

	/**
	 * DELETE /invitations/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function revoke_invitation( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$this->schedules()->revoke_invitation( Rest::actor(), (string) $request['id'] );
				return Rest::respond( null, 204 );
			}
		);
	}

	/**
	 * PUT /staff/{user}/role with { role: site_admin | kwazi_admin | staff }.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function set_staff_role( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = Rest::body( $request );
		return Rest::handle( fn() => Rest::respond( $this->schedules()->set_role( Rest::actor(), (int) $request['user'], $body['role'] ?? null ) ) );
	}

	/**
	 * DELETE /staff/{user} with { successor: user id }.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function remove_staff( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = Rest::body( $request );
		return Rest::handle( fn() => Rest::respond( $this->schedules()->remove( Rest::actor(), (int) $request['user'], $body['successor'] ?? null ) ) );
	}

	/**
	 * GET /staff/{user}/hours.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function hours( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( $this->schedules()->hours( Rest::actor(), (int) $request['user'] ) ) );
	}

	/**
	 * PUT /staff/{user}/hours with { hours: { "1": [["09:00","12:00"]], … } }.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function set_hours( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( $this->schedules()->set_hours( Rest::actor(), (int) $request['user'], (array) $request['hours'] ) ) );
	}

	/**
	 * GET /staff/{user}/exceptions.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function exceptions( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( array_map( array( Json::class, 'schedule_exception' ), $this->schedules()->exceptions( Rest::actor(), (int) $request['user'] ) ) ) );
	}

	/**
	 * POST /staff/{user}/exceptions.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function add_exception( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::schedule_exception( $this->schedules()->add_exception( Rest::actor(), (int) $request['user'], Rest::body( $request ) ) ), 201 ) );
	}

	/**
	 * DELETE /exceptions/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function delete_exception( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$this->schedules()->delete_exception( Rest::actor(), $request['id'] );
				return Rest::respond( null, 204 );
			}
		);
	}

	/**
	 * GET /closures: closures of the whole business.
	 */
	public function closures(): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( array_map( array( Json::class, 'schedule_exception' ), $this->schedules()->exceptions( Rest::actor(), null ) ) ) );
	}

	/**
	 * POST /closures.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function add_closure( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::schedule_exception( $this->schedules()->add_exception( Rest::actor(), null, Rest::body( $request ) ) ), 201 ) );
	}

	/**
	 * Services.
	 */
	private function catalog(): ServiceCatalog {
		return Plugin::services()->booking_services();
	}

	/**
	 * Schedules.
	 */
	private function schedules(): ScheduleService {
		return Plugin::services()->schedules();
	}
}

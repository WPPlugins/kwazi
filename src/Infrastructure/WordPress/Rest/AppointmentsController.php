<?php
/**
 * /kwazi/v1 slots and appointments for the team. Translation only: every rule lives in AppointmentService.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Booking\Appointment;
use Kwazi\Domain\Booking\AppointmentService;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Appointment routes.
 */
final class AppointmentsController {

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		$id   = Rest::ID;
		$date = array(
			'type'    => 'string',
			'pattern' => '^\d{4}-\d{2}-\d{2}$',
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/slots',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'slots' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				'args'                => array(
					'service'     => array(
						'type'     => 'string',
						'format'   => 'uuid',
						'required' => true,
					),
					'staff'       => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'from'        => $date,
					'to'          => $date,
					// Moving this appointment: its own time counts as free.
					'appointment' => array(
						'type'   => 'string',
						'format' => 'uuid',
					),
				),
			)
		);
		$period = array(
			'from'  => $date,
			'to'    => $date,
			'staff' => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/appointments',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'index' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
					'args'                => $period + array(
						'status'        => array(
							'type'  => 'array',
							'items' => array(
								'type' => 'string',
								'enum' => Appointment::STATUSES,
							),
						),
						'contact'       => array(
							'type'   => 'string',
							'format' => 'uuid',
						),
						'updated_since' => array(
							'type'        => 'string',
							'format'      => 'date-time',
							'description' => 'Polling: appointments changed at or after this moment (ISO 8601), in pages with per_page and cursor.',
						),
						'per_page'      => ContactsController::per_page_arg(),
						'cursor'        => Rest::text_arg( 64 ),
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'book' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_BOOKINGS ) ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			'/calendar',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'calendar' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				'args'                => $period,
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/appointments/$id",
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'show' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'note' ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_BOOKINGS ) ),
				),
			)
		);
		foreach ( array( 'confirm', 'decline', 'complete', 'no-show' ) as $action ) {
			register_rest_route(
				Rest::NAMESPACE,
				"/appointments/$id/$action",
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, str_replace( '-', '_', $action ) ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_BOOKINGS ) ),
				)
			);
		}
		register_rest_route(
			Rest::NAMESPACE,
			"/appointments/$id/cancel",
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'cancel' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_BOOKINGS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/appointments/$id/reschedule",
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'reschedule' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_BOOKINGS ) ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE,
			"/appointments/$id/place",
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'place' ),
				'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::MANAGE_BOOKINGS ) ),
			)
		);
	}

	/**
	 * GET /appointments?from=&to=&staff=&status[]=&contact= (local days; status alone = from now), or
	 * ?updated_since=&per_page=&cursor= for polling. Always a page { items, next_cursor, total }.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function index( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$filters = array_filter( $request->get_params(), static fn( $key ) => in_array( $key, array( 'from', 'to', 'staff', 'status', 'contact', 'cursor' ), true ), ARRAY_FILTER_USE_KEY );
		if ( null !== $request['updated_since'] ) {
			$filters['updated_since'] = Rest::utc( $request['updated_since'] );
		}
		$filters['limit'] = (int) ( $request['per_page'] ?? 25 );
		return Rest::handle( fn() => Rest::respond( Json::page( $this->appointments()->find( Rest::actor(), $filters ), array( Json::class, 'appointment' ) ) ) );
	}

	/**
	 * GET /calendar?from=&to=&staff= (local days; today when omitted).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function calendar( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$from = (string) ( $request['from'] ?? wp_date( 'Y-m-d' ) );
		return Rest::handle(
			function () use ( $request, $from ) {
				$calendar = $this->appointments()->calendar( Rest::actor(), $from, (string) ( $request['to'] ?? $from ), null === $request['staff'] ? null : (int) $request['staff'] );
				return Rest::respond(
					array(
						'timezone'     => wp_timezone_string(),
						'staff'        => $calendar['staff'],
						'appointments' => array_map( array( Json::class, 'appointment' ), $calendar['appointments'] ),
					)
				);
			}
		);
	}

	/**
	 * PATCH /appointments/{id} {notes}: the internal note.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function note( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = Rest::body( $request );
		return Rest::handle(
			function () use ( $request, $body ) {
				$unknown = array_diff( array_keys( $body ), array( 'notes' ) );
				if ( array() !== $unknown ) {
					\Kwazi\Domain\Shared\ValidationException::raise( array_fill_keys( $unknown, 'unknown_field' ) );
				}
				return Rest::respond( Json::appointment( $this->appointments()->note( Rest::actor(), $request['id'], $body['notes'] ?? '' ) ) );
			}
		);
	}

	/**
	 * POST /appointments/{id}/confirm {meeting_url?}: an online appointment without a link needs one.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function confirm( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$meeting_url = Rest::body( $request )['meeting_url'] ?? null;
		return Rest::handle( fn() => Rest::respond( Json::appointment( $this->appointments()->confirm( Rest::actor(), $request['id'], $meeting_url ) ) ) );
	}

	/**
	 * POST /appointments/{id}/decline {reason}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function decline( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$reason = Rest::body( $request )['reason'] ?? null;
		return Rest::handle( fn() => Rest::respond( Json::appointment( $this->appointments()->decline( Rest::actor(), $request['id'], is_string( $reason ) ? $reason : null ) ) ) );
	}

	/**
	 * POST /appointments/{id}/complete.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function complete( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::appointment( $this->appointments()->complete( Rest::actor(), $request['id'] ) ) ) );
	}

	/**
	 * POST /appointments/{id}/no-show.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function no_show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::appointment( $this->appointments()->no_show( Rest::actor(), $request['id'] ) ) ) );
	}

	/**
	 * POST /appointments/{id}/cancel {reason}: the client gets a mail; the reason stays internal.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function cancel( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$reason = Rest::body( $request )['reason'] ?? null;
		return Rest::handle( fn() => Rest::respond( Json::appointment( $this->appointments()->cancel( Rest::actor(), $request['id'], is_string( $reason ) ? $reason : null ) ) ) );
	}

	/**
	 * POST /appointments/{id}/reschedule {starts_at, staff, outside_hours}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function reschedule( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::appointment( $this->appointments()->reschedule( Rest::actor(), $request['id'], Rest::body( $request ) ) ) ) );
	}

	/**
	 * POST /appointments/{id}/place {location_type, location, meeting_url}: the client gets a mail.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function place( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::appointment( $this->appointments()->change_place( Rest::actor(), $request['id'], Rest::body( $request ) ) ) ) );
	}

	/**
	 * GET /slots?service=&staff=&from=&to= (local days; today when omitted).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function slots( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$today = wp_date( 'Y-m-d' );
		$from  = (string) ( $request['from'] ?? $today );
		return Rest::handle(
			fn() => Rest::respond(
				array_map(
					array( Json::class, 'slot' ),
					$this->appointments()->slots( Rest::actor(), (string) $request['service'], null === $request['staff'] ? null : (int) $request['staff'], $from, (string) ( $request['to'] ?? $from ), null === $request['appointment'] ? null : (string) $request['appointment'] )
				)
			)
		);
	}

	/**
	 * POST /appointments: the team books for a contact.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function book( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $request ) {
				$actor       = Rest::actor();
				$appointment = $this->appointments()->book( $actor, Rest::body( $request ) );
				return Rest::respond( Json::appointment( $this->appointments()->get( $actor, $appointment->uuid ) ), 201 );
			}
		);
	}

	/**
	 * GET /appointments/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return Rest::handle( fn() => Rest::respond( Json::appointment( $this->appointments()->get( Rest::actor(), $request['id'] ) ) ) );
	}

	/**
	 * Appointments.
	 */
	private function appointments(): AppointmentService {
		return Plugin::services()->appointments();
	}
}

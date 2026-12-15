<?php
/**
 * /kwazi/v1/me/appointments: a logged-in client and their own appointments (klantportaal K5).
 * The contact always comes from the logged-in user (ClientContact), never from input; another
 * client's appointment is as unknown as a made-up id. Translation only: the rules live in PublicBooking.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Booking\PublicBooking;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\RateLimitedException;
use Kwazi\Infrastructure\WordPress\ClientContact;
use Kwazi\Infrastructure\WordPress\PublicRateLimit;
use Kwazi\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Client routes.
 */
final class ClientController {

	/**
	 * Reads per 10 minutes and client (60 per minute in the spec, as one window).
	 */
	private const READ_LIMIT = 600;

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		$date   = array(
			'type'    => 'string',
			'pattern' => '^\d{4}-\d{2}-\d{2}$',
		);
		$routes = array(
			'/me/details'                                  => array( 'GET', 'details', array() ),
			'/me/appointments'                             => array( 'GET', 'list', array() ),
			'/me/appointments/' . Rest::ID . '/slots'      => array(
				'GET',
				'slots',
				array(
					'from' => $date,
					'to'   => $date,
				),
			),
			'/me/appointments/' . Rest::ID . '/reschedule' => array(
				'POST',
				'reschedule',
				array(
					'starts_at' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			),
			'/me/appointments/' . Rest::ID . '/cancel'     => array( 'POST', 'cancel', array() ),
		);
		foreach ( $routes as $route => [ $method, $callback, $args ] ) {
			register_rest_route(
				Rest::NAMESPACE,
				$route,
				array(
					'methods'             => $method,
					'callback'            => array( $this, $callback ),
					'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::PORTAL_CLIENT ) ),
					'args'                => $args,
				)
			);
		}
	}

	/**
	 * GET /me/details: what a form fills in for the client, by form target.
	 */
	public function details(): WP_REST_Response|WP_Error {
		return $this->run( 'me_read', self::READ_LIMIT, static fn() => (object) ClientContact::details() );
	}

	/**
	 * GET /me/appointments: upcoming first, then the ones that are over.
	 */
	public function list(): WP_REST_Response|WP_Error {
		return $this->run(
			'me_read',
			self::READ_LIMIT,
			fn( int $contact ) => array_map( array( Json::class, 'own_appointment' ), $this->booking()->own( $contact ) )
		);
	}

	/**
	 * GET /me/appointments/{id}/slots?from=&to= (local days; today when omitted).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function slots( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$from = (string) ( $request['from'] ?? wp_date( 'Y-m-d' ) );
		$to   = (string) ( $request['to'] ?? $from );
		return $this->run(
			'me_read',
			self::READ_LIMIT,
			fn( int $contact ) => array(
				'timezone' => wp_timezone_string(),
				'slots'    => array_map( array( Json::class, 'slot' ), $this->booking()->move_slots_own( $contact, (string) $request['id'], $from, $to ) ),
			)
		);
	}

	/**
	 * POST /me/appointments/{id}/reschedule {starts_at}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function reschedule( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$starts_at = $request['starts_at'];
		// Limited per contact in PublicBooking (also for the abilities).
		return $this->run(
			'me_read',
			self::READ_LIMIT,
			fn( int $contact ) => Json::own_appointment( $this->booking()->reschedule_own( $contact, (string) $request['id'], $starts_at ) )
		);
	}

	/**
	 * POST /me/appointments/{id}/cancel.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function cancel( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->run(
			'me_read',
			self::READ_LIMIT,
			fn( int $contact ) => Json::own_appointment( $this->booking()->cancel_own( $contact, (string) $request['id'] ) )
		);
	}

	/**
	 * Runs an action for the client's contact, rate limited per user, never from a cache.
	 *
	 * @param string   $bucket What is limited.
	 * @param int      $max    Requests per window.
	 * @param callable $action fn( int $contact_id ): mixed.
	 */
	private function run( string $bucket, int $max, callable $action ): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () use ( $bucket, $max, $action ) {
				// The right is checked on the route; a client acts only on their own contact.
				if ( ! ClientContact::allowed() ) {
					ForbiddenException::raise( 'no_contact' );
				}
				if ( ! PublicRateLimit::allow( $bucket . '|' . get_current_user_id(), $max ) ) {
					RateLimitedException::raise();
				}
				$response = Rest::respond( $action( ClientContact::current() ) );
				$response->header( 'Cache-Control', 'no-store' );
				return $response;
			}
		);
	}

	/**
	 * Public booking.
	 */
	private function booking(): PublicBooking {
		return Plugin::services()->public_booking();
	}
}

<?php
/**
 * /kwazi/v1/booking: booking by visitors and the manage link. Public on purpose: honeypot, time token,
 * rate limits per hashed IP and validation on the server protect booking; the secret token (in the
 * body, never in the URL) is the authorisation for managing. Translation only: the rules live in PublicBooking.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Booking\PublicBooking;
use Kwazi\Domain\Shared\RateLimitedException;
use Kwazi\Infrastructure\WordPress\ClientIp;
use Kwazi\Infrastructure\WordPress\PublicRateLimit;
use Kwazi\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public booking routes.
 */
final class PublicBookingController {

	/**
	 * Requests per 10 minutes and hashed IP for browsing services and free times.
	 */
	private const BROWSE_LIMIT = 120;

	/**
	 * Registers the routes.
	 */
	public function register(): void {
		$date   = array(
			'type'    => 'string',
			'pattern' => '^\d{4}-\d{2}-\d{2}$',
		);
		$routes = array(
			'/booking/services'          => array( 'GET', 'services', array() ),
			'/booking/slots'             => array(
				'GET',
				'slots',
				array(
					'service' => array(
						'type'     => 'string',
						'format'   => 'uuid',
						'required' => true,
					),
					'staff'   => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'from'    => $date,
					'to'      => $date,
				),
			),
			'/booking/book'              => array( 'POST', 'book', array() ),
			'/booking/manage'            => array( 'POST', 'manage', array() ),
			'/booking/manage/cancel'     => array( 'POST', 'cancel', array() ),
			'/booking/manage/reschedule' => array( 'POST', 'reschedule', array() ),
			'/booking/manage/slots'      => array( 'POST', 'move_slots', array() ),
		);
		foreach ( $routes as $route => [ $method, $callback, $args ] ) {
			register_rest_route(
				Rest::NAMESPACE,
				$route,
				array(
					'methods'             => $method,
					'callback'            => array( $this, $callback ),
					// Public on purpose: website visitors without an account (see the class comment).
					'permission_callback' => '__return_true',
					'args'                => $args,
				)
			);
		}
	}

	/**
	 * GET /booking/services.
	 */
	public function services(): WP_REST_Response|WP_Error {
		return Rest::handle(
			function () {
				self::limit( 'booking_browse', self::BROWSE_LIMIT );
				return Rest::respond( array_map( array( Json::class, 'public_service' ), $this->booking()->services() ) );
			}
		);
	}

	/**
	 * GET /booking/slots?service=&staff=&from=&to= (local days; today when omitted). Never cached.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function slots( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$from = (string) ( $request['from'] ?? wp_date( 'Y-m-d' ) );
		return Rest::handle(
			function () use ( $request, $from ) {
				self::limit( 'booking_browse', self::BROWSE_LIMIT );
				$slots = $this->booking()->slots( (string) $request['service'], null === $request['staff'] ? null : (int) $request['staff'], $from, (string) ( $request['to'] ?? $from ) );
				return self::no_store(
					Rest::respond(
						array(
							'timezone' => wp_timezone_string(),
							'slots'    => array_map( array( Json::class, 'slot' ), $slots ),
						)
					)
				);
			}
		);
	}

	/**
	 * POST /booking/book: service, staff, starts_at, location, fields, consents, honeypot, token, page.
	 * Spam gets the same answer as a booking.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function book( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = Rest::body( $request );
		return Rest::handle(
			function () use ( $request, $body ) {
				self::limit( 'booking' );
				$page   = is_string( $body['page'] ?? null ) ? $body['page'] : (string) $request->get_header( 'referer' );
				$result = $this->booking()->book(
					array_intersect_key( $body, array_flip( array( 'service', 'staff', 'starts_at', 'location', 'fields', 'consents', 'honeypot', 'token' ) ) ),
					array(
						'ip_hash'     => ClientIp::hash(),
						// Only a page of this site, as for a form.
						'page_url'    => wp_validate_redirect( esc_url_raw( $page ), '' ),
						'now'         => time(),
						'attribution' => \Kwazi\Infrastructure\WordPress\Frontend\Attribution::cookie(),
					)
				);
				return self::no_store( Rest::respond( Json::booking_result( $result ), 201 ) );
			}
		);
	}

	/**
	 * POST /booking/manage {token}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function manage( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_token( $request, fn( string $token ) => $this->booking()->manage( $token ) );
	}

	/**
	 * POST /booking/manage/cancel {token}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function cancel( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_token( $request, fn( string $token ) => $this->booking()->cancel( $token ) );
	}

	/**
	 * POST /booking/manage/reschedule {token, starts_at}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function reschedule( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$starts_at = Rest::body( $request )['starts_at'] ?? null;
		return $this->with_token( $request, fn( string $token ) => $this->booking()->reschedule( $token, $starts_at ) );
	}

	/**
	 * POST /booking/manage/slots {token, from, to}: free times to move the appointment of the link to,
	 * its own time counted as free. The token stays in the body, never in an address (logs).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function move_slots( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body  = Rest::body( $request );
		$token = is_string( $body['token'] ?? null ) ? $body['token'] : '';
		$from  = is_string( $body['from'] ?? null ) ? $body['from'] : wp_date( 'Y-m-d' );
		$to    = is_string( $body['to'] ?? null ) ? $body['to'] : $from;
		return Rest::handle(
			function () use ( $token, $from, $to ) {
				self::limit( 'booking_manage' );
				return self::no_store(
					Rest::respond(
						array(
							'timezone' => wp_timezone_string(),
							'slots'    => array_map( array( Json::class, 'slot' ), $this->booking()->move_slots( $token, $from, $to ) ),
						)
					)
				);
			}
		);
	}

	/**
	 * Runs a manage action with the token from the body, rate limited.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param callable        $action  fn( string $token ): array (manage view).
	 */
	private function with_token( WP_REST_Request $request, callable $action ): WP_REST_Response|WP_Error {
		$token = Rest::body( $request )['token'] ?? '';
		return Rest::handle(
			function () use ( $token, $action ) {
				self::limit( 'booking_manage' );
				return self::no_store( Rest::respond( Json::manage_view( $action( is_string( $token ) ? $token : '' ) ) ) );
			}
		);
	}

	/**
	 * Counts this request against a limit per hashed IP.
	 *
	 * @param string $bucket What is limited.
	 * @param int    $max    Requests per window.
	 *
	 * @throws RateLimitedException Over the limit.
	 */
	private static function limit( string $bucket, int $max = PublicRateLimit::MAX ): void {
		if ( ! PublicRateLimit::allow( $bucket, $max ) ) {
			RateLimitedException::raise();
		}
	}

	/**
	 * Never from a cache.
	 *
	 * @param WP_REST_Response $response Response.
	 */
	private static function no_store( WP_REST_Response $response ): WP_REST_Response {
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Public booking.
	 */
	private function booking(): PublicBooking {
		return Plugin::services()->public_booking();
	}
}

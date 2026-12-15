<?php
/**
 * Signs a request in with a Kwazi API key, for Kwazi's own routes only (wp.org review 4.7,
 * docs/specs/kwazi-api-sleutels.md). The owner is the current user from just before Kwazi checks the
 * route's permission until its callback is done, and never for WordPress' own routes or those of
 * other plugins: a key can't manage users, plugins or settings.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Integration\ApiKey;
use Kwazi\Infrastructure\WordPress\PublicRateLimit;
use Kwazi\Plugin;
use WeakMap;
use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * API key authentication.
 */
final class ApiKeyAuth {

	/**
	 * Rate limit bucket for wrong keys (20 per IP per 10 minutes).
	 */
	private const BUCKET = 'api_key';

	/**
	 * Requests signed in with a key: the user before, and the key.
	 *
	 * @var WeakMap<WP_REST_Request, array{0: int, 1: ApiKey}>|null
	 */
	private static ?WeakMap $signed_in = null;

	/**
	 * Keys of the requests being handled, innermost last.
	 *
	 * @var ApiKey[]
	 */
	private static array $stack = array();

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_filter( 'rest_pre_dispatch', array( self::class, 'no_batch' ), 10, 3 );
		add_filter( 'rest_request_before_callbacks', array( self::class, 'sign_in' ), 1, 3 );
		add_filter( 'rest_request_after_callbacks', array( self::class, 'sign_out' ), PHP_INT_MAX, 3 );
		add_action( 'deleted_user', static fn( $user_id ) => Plugin::services()->api_keys()->forget_user( (int) $user_id ) );
	}

	/**
	 * The key of the request being handled, or null.
	 */
	public static function current(): ?ApiKey {
		return array() === self::$stack ? null : self::$stack[ array_key_last( self::$stack ) ];
	}

	/**
	 * The key a request carries: Authorization: Bearer kwz_…, or X-Kwazi-Key (some hosts drop the
	 * Authorization header). '' without one.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function token( WP_REST_Request $request ): string {
		$header = trim( (string) $request->get_header( 'x_kwazi_key' ) );
		if ( '' === $header ) {
			$auth = trim( (string) $request->get_header( 'authorization' ) );
			if ( 1 === preg_match( '/^Bearer\s+(kwz_\S+)$/i', $auth, $match ) ) {
				$header = $match[1];
			}
		}
		return substr( $header, 0, 200 );
	}

	/**
	 * A batch request can run a Kwazi route and a WordPress route together: never with a key.
	 *
	 * @param mixed           $result  Response so far.
	 * @param mixed           $server  REST server.
	 * @param WP_REST_Request $request Request.
	 */
	public static function no_batch( mixed $result, mixed $server, WP_REST_Request $request ): mixed { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Filter signature.
		if ( str_starts_with( $request->get_route(), '/batch/' ) && '' !== self::token( $request ) ) {
			return new WP_Error( 'kwazi_no_batch', __( 'A Kwazi API key can’t be used for batch requests. Send each request on its own.', 'kwazi' ), array( 'status' => 403 ) );
		}
		return $result;
	}

	/**
	 * Before the permission check of a Kwazi route: the key's owner becomes the current user.
	 *
	 * @param mixed           $response Response so far.
	 * @param mixed           $handler  Route handler.
	 * @param WP_REST_Request $request  Request.
	 */
	public static function sign_in( mixed $response, mixed $handler, WP_REST_Request $request ): mixed { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Filter signature.
		if ( is_wp_error( $response ) || ! str_starts_with( $request->get_route(), '/' . Rest::NAMESPACE . '/' ) ) {
			return $response;
		}
		$token = self::token( $request );
		if ( '' === $token ) {
			return $response;
		}
		// A valid key always passes: many apps share one address (Zapier, Make), so someone else's
		// wrong keys must not lock you out. Wrong keys from an address that sent too many get 429.
		$key = Plugin::services()->api_keys()->authenticate( $token, time() );
		if ( null === $key ) {
			if ( PublicRateLimit::over( self::BUCKET ) ) {
				return new WP_Error( 'kwazi_rate_limited', __( 'Too many attempts. Please try again in a few minutes.', 'kwazi' ), array( 'status' => 429 ) );
			}
			PublicRateLimit::count( self::BUCKET );
			return new WP_Error( 'kwazi_invalid_key', __( 'This API key is not valid. Check it, or make a new one in Kwazi → Integrations → API & keys.', 'kwazi' ), array( 'status' => 401 ) );
		}
		self::$signed_in ??= new WeakMap();
		self::$signed_in[ $request ] = array( get_current_user_id(), $key );
		self::$stack[]               = $key;
		wp_set_current_user( $key->user_id );
		return $response;
	}

	/**
	 * After the callback: back to whoever was signed in before (nobody, for a request from outside).
	 *
	 * @param mixed           $response Response.
	 * @param mixed           $handler  Route handler.
	 * @param WP_REST_Request $request  Request.
	 */
	public static function sign_out( mixed $response, mixed $handler, WP_REST_Request $request ): mixed { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Filter signature.
		if ( null === self::$signed_in || ! isset( self::$signed_in[ $request ] ) ) {
			return $response;
		}
		[ $before ] = self::$signed_in[ $request ];
		unset( self::$signed_in[ $request ] );
		array_pop( self::$stack );
		wp_set_current_user( $before );
		return $response;
	}
}

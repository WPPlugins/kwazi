<?php
/**
 * Shared REST plumbing: routes, the actor behind a request, and one error shape.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\KwaziException;
use Kwazi\Domain\Shared\ValidationException;
use Kwazi\Infrastructure\WordPress\AdminTasks;
use Kwazi\Infrastructure\WordPress\Portal\TwoFactor;
use WP_Application_Passwords;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Kwazi REST API under /wp-json/kwazi/v1.
 */
final class Rest {

	public const NAMESPACE = 'kwazi/v1';
	public const ID        = '(?P<id>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})';

	private const STATUS = array(
		'kwazi_invalid'      => 400,
		'kwazi_forbidden'    => 403,
		'kwazi_not_found'    => 404,
		'kwazi_duplicate'    => 409,
		'kwazi_mail_failed'  => 502,
		'kwazi_rate_limited' => 429,
		'kwazi_too_soon'     => 429,
		'kwazi_slot_taken'   => 409,
		'kwazi_changed'      => 409,
		'kwazi_in_use'       => 409,
		'kwazi_unavailable'  => 503,
	);

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		ApiKeyAuth::register();
		add_filter( 'rest_request_before_callbacks', array( self::class, 'path_wins' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( self::class, 'error_shape' ), 10, 3 );
		add_filter( 'rest_post_dispatch', array( self::class, 'no_cache' ), 10, 3 );
		add_filter( 'rest_post_dispatch', array( self::class, 'unmatched_error_shape' ), 10, 3 );
	}

	/**
	 * Registers all routes.
	 */
	public static function routes(): void {
		( new ContactsController() )->register();
		( new OrganizationsController() )->register();
		( new FieldsController() )->register();
		( new ImportsController() )->register();
		( new PrivacyController() )->register();
		( new MarketingController() )->register();
		( new FormsController() )->register();
		( new SubmissionsController() )->register();
		( new BookingSetupController() )->register();
		( new AppointmentsController() )->register();
		( new PublicBookingController() )->register();
		( new ClientController() )->register();
		( new OverviewController() )->register();
		( new WebhooksController() )->register();
		( new AuditController() )->register();
		( new ApiAccessController() )->register();
		( new ApiKeysController() )->register();
		( new PortalController() )->register();
		( new RolesController() )->register();
		( new AppsController() )->register();
		( new GeneralController() )->register();
		( new SetupController() )->register();
		OpenApi::register();
	}

	/**
	 * A route argument that must be a JSON object or list. WordPress takes "" for an empty one, so an
	 * empty field (?hours=, a no-code tool) would count as "nothing" and quietly reset or skip a setting.
	 *
	 * @param array<string, mixed> $schema JSON schema of the argument.
	 * @return array<string, mixed>
	 */
	public static function structure( array $schema ): array {
		return $schema + array(
			'validate_callback' => static fn( $value, WP_REST_Request $request, string $param ) => is_array( $value )
				? rest_validate_request_arg( $value, $request, $param )
				/* translators: %s: name of the argument, such as hours */
				: new WP_Error( 'rest_invalid_param', sprintf( __( '%s must be an object or a list.', 'kwazi' ), $param ), array( 'status' => 400 ) ),
		);
	}

	/**
	 * The Kwazi rules on top of a capability check. Every permission_callback calls
	 * current_user_can() itself and passes the answer here:
	 * 'permission_callback' => static fn() => Rest::allow( current_user_can( Capability::VIEW_CONTACTS ) ).
	 *
	 * @param bool $can     Result of current_user_can() for the route's own capability.
	 * @param bool $explain Explain a refusal with a WP_Error (REST); the
	 *                      Abilities API only accepts true or false.
	 */
	public static function allow( bool $can, bool $explain = true ): bool|WP_Error {
		if ( ! $can ) {
			return false;
		}
		// wp.org review 4.7: Kwazi's routes and abilities take a Kwazi API key, never an application
		// password (which can also manage WordPress itself). WordPress and other plugins are not affected.
		if ( null === ApiKeyAuth::current() && null !== rest_get_authenticated_app_password() ) {
			return ! $explain ? false : new WP_Error(
				'kwazi_use_api_key',
				__( 'Kwazi doesn’t accept application passwords. Make a Kwazi API key under Kwazi → Integrations → API & keys and use that instead.', 'kwazi' ),
				array( 'status' => 403 )
			);
		}
		// "Require two-factor login" (5b): a browser login without active 2FA gets nothing.
		if ( TwoFactor::blocks( wp_get_current_user() ) ) {
			return ! $explain ? false : new WP_Error(
				'kwazi_two_factor_required',
				__( 'Set up two-factor login first.', 'kwazi' ),
				array( 'status' => 403 )
			);
		}
		return true;
	}

	/**
	 * Rest::allow() for a route that only does administration (wp.org review: no remote
	 * administration). Refused on the route itself unless a person does it in Kwazi: an API key or
	 * any other client without the app's nonce gets 403 with the manual steps. The
	 * service checks it again (abilities, other callers).
	 * 'permission_callback' => static fn() => Rest::allow_in_person( current_user_can( Capability::MANAGE_CRM ), 'invite_staff' ).
	 *
	 * @param bool   $can  Result of current_user_can() for the route's own capability.
	 * @param string $task Task key of AdminTasks, e.g. invite_staff.
	 */
	public static function allow_in_person( bool $can, string $task ): bool|WP_Error {
		$allowed = self::allow( $can );
		if ( true !== $allowed ) {
			return $allowed;
		}
		try {
			ForbiddenException::unless_in_person( self::actor(), $task );
		} catch ( ForbiddenException $e ) {
			return self::error( $e );
		}
		return true;
	}

	/**
	 * The current user. Only a browser login with WordPress' REST nonce is the Kwazi app ("app").
	 * Everything else is an integration ("api"): a Kwazi API key (labelled with its name, e.g.
	 * Zapier), but also an application password, a JWT or MCP plugin or rest_do_request() from
	 * another plugin. Decided by what is there, not by what is missing.
	 *
	 * @param string|null $channel Fixed channel (abilities use "ability"); null = detect.
	 */
	public static function actor( ?string $channel = null ): Actor {
		$user_id = get_current_user_id();
		$key     = ApiKeyAuth::current();
		if ( null !== $key && $key->user_id === $user_id ) {
			return Actor::user( $user_id, $channel ?? 'api', mb_substr( $key->name, 0, 100 ) );
		}
		$uuid    = rest_get_authenticated_app_password();
		$label   = '';
		if ( null !== $uuid ) {
			$password = WP_Application_Passwords::get_user_application_password( $user_id, $uuid );
			$label    = mb_substr( sanitize_text_field( $password['name'] ?? '' ), 0, 100 );
		}
		return Actor::user( $user_id, $channel ?? ( null === $uuid && self::browser() ? 'app' : 'api' ), $label );
	}

	/**
	 * Whether the request carries a valid REST nonce, as the Kwazi app does (the same places
	 * WordPress looks in rest_cookie_check_errors()).
	 */
	private static function browser(): bool {
		$nonce = '';
		if ( isset( $_SERVER['HTTP_X_WP_NONCE'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WP_NONCE'] ) );
		} elseif ( isset( $_REQUEST['_wpnonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read here to verify it.
			$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read here to verify it.
		}
		return '' !== $nonce && false !== wp_verify_nonce( $nonce, 'wp_rest' );
	}

	/**
	 * JSON body without control parameters; the services refuse unknown fields.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string[]        $exclude Control parameters, e.g. mode.
	 * @return array<string, mixed>
	 */
	public static function body( WP_REST_Request $request, array $exclude = array() ): array {
		// JSON params are empty for form-encoded requests.
		$body = $request->get_json_params();
		if ( empty( $body ) ) {
			$body = $request->get_body_params();
		}
		return array_diff_key( (array) $body, array_flip( $exclude ) );
	}

	/**
	 * A text parameter of the body for a service that takes a string: an array or object is
	 * refused (400) instead of becoming "Array". Call it inside handle().
	 *
	 * @param array<string, mixed> $body Body.
	 * @param string               $key  Parameter.
	 *
	 * @throws ValidationException Not a string or number.
	 */
	public static function text( array $body, string $key ): string {
		$value = $body[ $key ] ?? '';
		if ( ! is_scalar( $value ) ) {
			ValidationException::raise( array( $key => 'invalid' ) );
		}
		return (string) $value;
	}

	/**
	 * Runs a service call; expected domain errors become REST errors.
	 *
	 * @param callable $callback Returns the response.
	 */
	public static function handle( callable $callback ): WP_REST_Response|WP_Error {
		try {
			return $callback();
		} catch ( KwaziException $e ) {
			return self::error( $e );
		}
	}

	/**
	 * A domain error as WP_Error, with HTTP status and details.
	 *
	 * @param KwaziException $e      Domain error.
	 * @param bool           $inline Also spell the details out in the message (for AI agents, which only see the message).
	 */
	public static function error( KwaziException $e, bool $inline = false ): WP_Error {
		$message = self::message( $e->error_code() );
		$details = $e->details;
		// The daily limit on confirmation emails: say from when, in the site's time zone.
		$retry = 'kwazi_too_soon' === $e->error_code() && is_string( $details['retry_at'] ?? null ) ? strtotime( $details['retry_at'] ) : false;
		if ( false !== $retry ) {
			$message = sprintf(
				/* translators: 1: date, 2: time */
				__( 'A confirmation email already went out in the last 24 hours. You can send another one from %1$s at %2$s.', 'kwazi' ),
				wp_date( (string) get_option( 'date_format' ), $retry ),
				wp_date( (string) get_option( 'time_format' ), $retry )
			);
		}
		// A contact with upcoming appointments (B60): say what to do first.
		if ( 'kwazi_in_use' === $e->error_code() && is_int( $details['appointments'] ?? null ) ) {
			$message = sprintf(
				/* translators: %d: number of appointments */
				_n( 'This contact has %d upcoming appointment. Cancel it first, then delete the contact.', 'This contact has %d upcoming appointments. Cancel them first, then delete the contact.', $details['appointments'], 'kwazi' ),
				$details['appointments']
			);
		}
		// Administration only a person does in Kwazi: say where and how (kwazi/explain-admin-task).
		if ( 'in_person' === ( $details['reason'] ?? null ) ) {
			$help = AdminTasks::explain( (string) ( $details['task'] ?? '' ) );
			if ( null !== $help ) {
				$details['help'] = $help;
				$message        .= ' ' . $help['why'] . ' ' . $help['title'] . ': ' . implode( ' ', $help['steps'] ) . ' ' . $help['url'];
			}
		}
		if ( $inline && array() !== $e->details ) {
			$parts = array();
			foreach ( $e->details as $key => $value ) {
				$parts[] = $key . ': ' . ( null === $value ? 'hidden' : (string) wp_json_encode( $value ) );
			}
			$message .= ' ' . str_replace( '"', '', implode( ', ', $parts ) );
		}
		return new WP_Error(
			$e->error_code(),
			$message,
			array(
				'status'  => self::STATUS[ $e->error_code() ] ?? 400,
				'details' => $details,
			)
		);
	}

	/**
	 * The required id of a second record, e.g. the one to merge.
	 *
	 * @return array<string, mixed>
	 */
	public static function other_id_arg(): array {
		return array(
			'type'     => 'string',
			'required' => true,
			'pattern'  => '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$',
		);
	}

	/**
	 * Query argument for short text, length-capped so filters stay cheap.
	 *
	 * @param int $max Maximum length.
	 * @return array<string, mixed>
	 */
	public static function text_arg( int $max ): array {
		return array(
			'type'      => 'string',
			'maxLength' => $max,
		);
	}

	/**
	 * A response with a status code.
	 *
	 * @param mixed $data   Body.
	 * @param int   $status Status.
	 */
	public static function respond( mixed $data, int $status = 200 ): WP_REST_Response {
		return new WP_REST_Response( $data, $status );
	}

	/**
	 * A CSV file as JSON: { file_name, csv }. The REST server encodes it like every other answer;
	 * the admin app turns it into a download.
	 *
	 * @param string $csv       File contents.
	 * @param string $file_name Download name.
	 */
	public static function csv( string $csv, string $file_name ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'file_name' => sanitize_file_name( $file_name ),
				'csv'       => $csv,
			),
			200
		);
	}

	/**
	 * Kwazi answers are live data (lists, free slots): never let a cache keep them. LiteSpeed Cache
	 * stores REST responses by default and ignores Cache-Control, so it gets its own signal.
	 *
	 * @param mixed           $response Response.
	 * @param mixed           $server   REST server.
	 * @param WP_REST_Request $request  Request.
	 */
	public static function no_cache( mixed $response, mixed $server, WP_REST_Request $request ): mixed { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Filter signature.
		if ( ! $response instanceof WP_REST_Response || ! str_starts_with( $request->get_route(), '/' . self::NAMESPACE . '/' ) ) {
			return $response;
		}
		$response->header( 'Expires', 'Wed, 11 Jan 1984 05:00:00 GMT' );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
		// The public rate limit: the counter lasts one window after the last request.
		if ( 429 === $response->get_status() && 'kwazi_rate_limited' === ( $response->get_data()['code'] ?? null ) ) {
			$response->header( 'Retry-After', (string) \Kwazi\Infrastructure\WordPress\PublicRateLimit::WINDOW );
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook.
		do_action( 'litespeed_control_set_nocache', 'kwazi' );
		return $response;
	}

	/**
	 * The record in the path is the one acted on (B11): WordPress prefers a body parameter over a
	 * path parameter of the same name, so an `id` in the body would point a route at another record.
	 *
	 * @param mixed           $response Response so far.
	 * @param mixed           $handler  Route handler.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function path_wins( mixed $response, mixed $handler, WP_REST_Request $request ): mixed { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Filter signature.
		if ( str_starts_with( $request->get_route(), '/' . self::NAMESPACE . '/' ) ) {
			foreach ( $request->get_url_params() as $key => $value ) {
				$request->set_param( (string) $key, $value );
			}
		}
		return $response;
	}

	/**
	 * A Kwazi address WordPress has no route for (an invalid id, a wrong method) gets the Kwazi error
	 * shape too; error_shape() only sees routes that matched.
	 *
	 * @param mixed           $response Response.
	 * @param mixed           $server   REST server.
	 * @param WP_REST_Request $request  Request.
	 */
	public static function unmatched_error_shape( mixed $response, mixed $server, WP_REST_Request $request ): mixed { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Filter signature.
		if ( ! $response instanceof WP_REST_Response || ! $response->is_error() || ! str_starts_with( $request->get_route(), '/' . self::NAMESPACE . '/' ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( ! is_array( $data ) || ! isset( $data['code'], $data['message'] ) || ! array_key_exists( 'data', $data ) ) {
			return $response;
		}
		$response->set_data(
			array(
				'code'    => $data['code'],
				'message' => $data['message'],
				'details' => new \stdClass(),
			)
		);
		return $response;
	}

	/**
	 * Every error from a Kwazi route, ours or WordPress', becomes { code, message, details }.
	 *
	 * @param mixed           $response Response or error.
	 * @param mixed           $handler  Route handler.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function error_shape( mixed $response, mixed $handler, WP_REST_Request $request ): mixed {
		if ( ! is_wp_error( $response ) || ! str_starts_with( $request->get_route(), '/' . self::NAMESPACE . '/' ) ) {
			return $response;
		}
		$data    = (array) $response->get_error_data();
		$details = (array) ( $data['details'] ?? $data['params'] ?? array() );
		// WordPress lists missing parameters by name; details are per field, always an object.
		if ( 'rest_missing_callback_param' === $response->get_error_code() && array_is_list( $details ) ) {
			$details = array_fill_keys( array_map( 'strval', $details ), 'required' );
		}
		return new WP_REST_Response(
			array(
				'code'    => $response->get_error_code(),
				'message' => $response->get_error_message(),
				// A list (or nothing) would be a JSON array: details are always an object.
				'details' => array_is_list( $details ) ? (object) $details : $details,
			),
			(int) ( $data['status'] ?? 500 )
		);
	}

	/**
	 * UTC datetime from an ISO 8601 parameter.
	 *
	 * @param mixed $value Parameter value.
	 */
	public static function utc( mixed $value ): ?string {
		$time = is_string( $value ) && '' !== $value ? rest_parse_date( $value ) : false;
		return false === $time ? null : gmdate( 'Y-m-d H:i:s', $time );
	}

	/**
	 * Translated message for an error code.
	 *
	 * @param string $code Error code.
	 */
	private static function message( string $code ): string {
		return match ( $code ) {
			'kwazi_invalid'   => __( 'Some fields are not valid.', 'kwazi' ),
			'kwazi_forbidden' => __( 'You are not allowed to do this.', 'kwazi' ),
			'kwazi_not_found' => __( 'Not found.', 'kwazi' ),
			'kwazi_duplicate' => __( 'This already exists.', 'kwazi' ),
			'kwazi_mail_failed' => __( 'The email could not be sent. Check the mail settings of the site and try again.', 'kwazi' ),
			'kwazi_rate_limited' => __( 'Too many attempts. Please try again in a few minutes.', 'kwazi' ),
			'kwazi_too_soon'   => __( 'You can do this again a little later.', 'kwazi' ),
			'kwazi_slot_taken' => __( 'This time is no longer free. Please choose another time.', 'kwazi' ),
			'kwazi_changed'    => __( 'Someone else saved this in the meantime. Reload to see their changes.', 'kwazi' ),
			'kwazi_in_use' => __( 'This is still in use. Change what uses it first.', 'kwazi' ),
			'kwazi_unavailable' => __( 'Kwazi’s service can’t be reached right now. Try again later.', 'kwazi' ),
			default           => __( 'Something went wrong.', 'kwazi' ),
		};
	}
}

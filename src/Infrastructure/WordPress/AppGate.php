<?php
/**
 * What belongs to which app (Fase 6b): the REST routes and abilities of an app that is off do not
 * exist. Booking keeps the parts of Forms it uses: the look of its widget and the answers of a
 * booking (one submission). Routes and abilities of no app (contacts, the overview…) always exist.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Infrastructure\WordPress\Rest\Rest;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Routes and abilities per app.
 */
final class AppGate {

	/**
	 * Route prefixes (after the namespace, with {name} for parameters) and their apps, most
	 * specific first. A route is there while one of its apps is on.
	 */
	private const ROUTES = array(
		'/settings/form-style'     => array( 'forms', 'booking' ),
		'/submissions/{id}'        => array( 'forms', 'booking' ),
		'/forms'                   => array( 'forms' ),
		'/submissions'             => array( 'forms' ),
		'/exports/submissions'     => array( 'forms' ),
		'/appointments'            => array( 'booking' ),
		'/calendar'                => array( 'booking' ),
		'/slots'                   => array( 'booking' ),
		'/services'                => array( 'booking' ),
		// The team itself stays without Booking (B87, Boyd 2026-10-29); its hours and time off go with it.
		'/staff/{user}/hours'      => array( 'booking' ),
		'/staff/{user}/exceptions' => array( 'booking' ),
		'/exceptions'              => array( 'booking' ),
		'/closures'                => array( 'booking' ),
		'/booking-widget'          => array( 'booking' ),
		'/settings/booking'        => array( 'booking' ),
		'/booking'                 => array( 'booking' ),
		'/me/appointments'         => array( 'booking' ),
	);

	/**
	 * Abilities of an app class that belong elsewhere: no app, or more apps (as their routes).
	 */
	private const ABILITIES = array(
		'kwazi/get-overview'             => array(),
		'kwazi/get-own-details'          => array(),
		'kwazi/list-staff'               => array(),
		'kwazi/update-staff'             => array(),
		'kwazi/list-invitations'         => array(),
		'kwazi/get-form-style'           => array( 'forms', 'booking' ),
		'kwazi/update-form-style'        => array( 'forms', 'booking' ),
		'kwazi/get-submission'           => array( 'forms', 'booking' ),
		'kwazi/delete-submission'        => array( 'forms', 'booking' ),
		'kwazi/mark-submission-not-spam' => array( 'forms', 'booking' ),
	);

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_filter( 'rest_endpoints', array( self::class, 'endpoints' ) );
	}

	/**
	 * Whether an app is on.
	 *
	 * @param string $app App id.
	 */
	public static function on( string $app ): bool {
		return Plugin::apps()->is_enabled( $app );
	}

	/**
	 * Whether a route exists, for a path such as /forms/{id} or a route pattern.
	 *
	 * @param string $path Path after the namespace.
	 */
	public static function route_on( string $path ): bool {
		$path = (string) preg_replace( '/\(\?P<(\w+)>[^)]+\)/', '{$1}', $path );
		foreach ( self::ROUTES as $prefix => $apps ) {
			if ( $path === $prefix || str_starts_with( $path, $prefix . '/' ) || str_starts_with( $path, $prefix . '.' ) ) {
				return self::any( $apps );
			}
		}
		return true;
	}

	/**
	 * Whether an ability exists.
	 *
	 * @param string      $name Ability name.
	 * @param string|null $app  App of the class that defines it, or null.
	 */
	public static function ability_on( string $name, ?string $app ): bool {
		return self::any( self::ABILITIES[ $name ] ?? ( null === $app ? array() : array( $app ) ) );
	}

	/**
	 * The definitions of an app class that exist.
	 *
	 * @param string                              $app         App id.
	 * @param array<string, array<string, mixed>> $definitions Definitions by name.
	 * @return array<string, array<string, mixed>>
	 */
	public static function abilities( string $app, array $definitions ): array {
		return array_filter( $definitions, static fn( string $name ): bool => self::ability_on( $name, $app ), ARRAY_FILTER_USE_KEY );
	}

	/**
	 * Drops the routes of apps that are off (rest_endpoints): they answer 404, as if never there,
	 * and the OpenAPI document leaves them out.
	 *
	 * @param array<string, mixed> $endpoints Routes.
	 * @return array<string, mixed>
	 */
	public static function endpoints( array $endpoints ): array {
		$base = '/' . Rest::NAMESPACE;
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( str_starts_with( (string) $route, $base . '/' ) && ! self::route_on( substr( (string) $route, strlen( $base ) ) ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	/**
	 * Whether one of the apps is on; no apps means always.
	 *
	 * @param string[] $apps App ids.
	 */
	private static function any( array $apps ): bool {
		if ( array() === $apps ) {
			return true;
		}
		foreach ( $apps as $app ) {
			if ( self::on( $app ) ) {
				return true;
			}
		}
		return false;
	}
}

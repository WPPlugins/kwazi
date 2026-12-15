<?php
/**
 * "Require two-factor login" (Fase 5b, decision P2): with the setting on and a 2FA plugin active,
 * a Kwazi user without active 2FA cannot use the app, the portal or the REST API through a browser
 * login. Application passwords skip 2FA in WordPress; they follow their own rule per role (4d).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Portal;

use Kwazi\Domain\Shared\Capability;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Two-factor login, from a 2FA plugin.
 */
final class TwoFactor {

	/**
	 * The active 2FA plugin, or null.
	 */
	public static function provider(): ?string {
		$known = array(
			'Two Factor'               => class_exists( 'Two_Factor_Core' ),
			'Wordfence Login Security' => class_exists( '\WordfenceLS\Controller_Users' ),
			'WP 2FA'                   => class_exists( '\WP2FA\WP2FA' ),
		);
		$found = array_search( true, $known, true );
		/**
		 * Name of the active two-factor plugin, or null.
		 *
		 * @param string|null $found Detected plugin.
		 */
		$found = apply_filters( 'kwazi_two_factor_provider', false === $found ? null : $found );
		return is_string( $found ) && '' !== $found ? $found : null;
	}

	/**
	 * Whether a user has active two-factor login.
	 *
	 * @param \WP_User $user User.
	 */
	public static function active( \WP_User $user ): bool {
		$active = false;
		// The plugins are optional: called by name, only when present.
		$two_factor = array( 'Two_Factor_Core', 'is_user_using_two_factor' );
		if ( is_callable( $two_factor ) ) {
			$active = (bool) call_user_func( $two_factor, $user->ID );
		}
		$wordfence = array( '\WordfenceLS\Controller_Users', 'shared' );
		if ( ! $active && is_callable( $wordfence ) ) {
			$users  = call_user_func( $wordfence );
			$active = is_object( $users ) && is_callable( array( $users, 'has_2fa_active' ) ) && (bool) call_user_func( array( $users, 'has_2fa_active' ), $user );
		}
		$wp_2fa = array( '\WP2FA\Admin\Helpers\User_Helper', 'is_user_using_two_factor' );
		if ( ! $active && is_callable( $wp_2fa ) ) {
			$active = (bool) call_user_func( $wp_2fa, $user->ID );
		}
		/**
		 * Whether the user has active two-factor login.
		 *
		 * @param bool $active  As detected.
		 * @param int  $user_id User.
		 */
		return (bool) apply_filters( 'kwazi_user_has_two_factor', $active, $user->ID );
	}

	/**
	 * Whether this user is held back until two-factor login is set up.
	 *
	 * @param \WP_User $user User.
	 */
	public static function blocks( \WP_User $user ): bool {
		return $user->exists()
			&& Portal::settings()['require_2fa']
			&& null === rest_get_authenticated_app_password()
			&& null === \Kwazi\Infrastructure\WordPress\Rest\ApiKeyAuth::current()
			&& self::kwazi_user( $user )
			&& null !== self::provider()
			&& ! self::active( $user );
	}

	/**
	 * Whether the user holds any Kwazi right; not only viewing contacts, since a role editor can give
	 * webhooks or settings without it (security pass 2026-10-16).
	 *
	 * @param \WP_User $user User.
	 */
	public static function kwazi_user( \WP_User $user ): bool {
		foreach ( Capability::ALL as $capability ) {
			if ( user_can( $user, $capability ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Where a user sets up two-factor login.
	 */
	public static function setup_url(): string {
		$url = match ( self::provider() ) {
			'Wordfence Login Security' => admin_url( 'admin.php?page=WFLS' ),
			default => admin_url( 'profile.php' ),
		};
		/**
		 * Where a user sets up two-factor login.
		 *
		 * @param string $url Address.
		 */
		return (string) apply_filters( 'kwazi_two_factor_setup_url', $url );
	}

	/**
	 * The screen instead of the app (mockup Login).
	 */
	public static function setup_message(): string {
		return '<main class="kwazi-portal__message" role="alert"><h1>' . esc_html__( 'Set up two-factor login first', 'kwazi' ) . '</h1><p>'
			. esc_html__( 'This website asks everyone who can see client data for a second login step. Setting it up takes about two minutes: install an authenticator app and scan a code.', 'kwazi' )
			. '</p><p><a class="kwazi-portal__button" href="' . esc_url( self::setup_url() ) . '">' . esc_html__( 'Set up two-factor login', 'kwazi' ) . '</a></p></main>';
	}
}

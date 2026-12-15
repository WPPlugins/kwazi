<?php
/**
 * Limit on failed logins (Fase 5b, decision P1, FFP-port): 20 per 15 minutes per IP address, on the
 * WordPress login. Per address, not per name (as FFP did): a bot that tries a new name each time would
 * otherwise add a row to the database for every attempt. Only when no security plugin with its own login protection
 * is active, so a site never gets two blockades.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Portal;

use Kwazi\Infrastructure\WordPress\ClientIp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Login throttle.
 */
final class LoginThrottle {

	private const MAX = 20;

	private const WINDOW = 15 * MINUTE_IN_SECONDS;

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		// After WordPress checked the password: a blocked name stays blocked, also with the right password.
		add_filter( 'authenticate', array( self::class, 'gate' ), 99, 2 );
		add_action( 'wp_login_failed', array( self::class, 'failed' ) );
	}

	/**
	 * The security plugin that protects the login already, or null.
	 */
	public static function other_protection(): ?string {
		$known = array(
			'Wordfence'                     => defined( 'WORDFENCE_VERSION' ),
			'Solid Security'                => class_exists( 'ITSEC_Core' ),
			'All-In-One Security'           => class_exists( 'AIO_WP_Security' ),
			'Limit Login Attempts Reloaded' => defined( 'LLA_PLUGIN_URL' ),
			'Loginizer'                     => defined( 'LOGINIZER_VERSION' ),
			'WP Cerber'                     => defined( 'CERBER_VER' ),
			'Jetpack Protect'               => is_callable( array( 'Jetpack', 'is_module_active' ) ) && call_user_func( array( 'Jetpack', 'is_module_active' ), 'protect' ),
		);
		$found = array_search( true, $known, true );
		/**
		 * Name of a plugin that already limits failed logins; Kwazi's own limit then stays off.
		 *
		 * @param string|null $found Detected plugin, or null.
		 */
		$found = apply_filters( 'kwazi_login_protection', false === $found ? null : $found );
		return is_string( $found ) && '' !== $found ? $found : null;
	}

	/**
	 * Refuses a login while its address is blocked. A successful login does not reset the count: someone
	 * with an account of their own could otherwise keep guessing another account's password.
	 *
	 * @param \WP_User|\WP_Error|null $user  Result so far.
	 * @param mixed                   $login User name or email.
	 * @return \WP_User|\WP_Error|null
	 */
	public static function gate( $user, $login ) {
		if ( ! is_string( $login ) || '' === $login || null !== self::other_protection() ) {
			return $user;
		}
		if ( (int) get_transient( self::key() ) >= self::MAX ) {
			return new \WP_Error( 'kwazi_too_many_logins', __( 'Too many failed login attempts. Please try again in 15 minutes.', 'kwazi' ) );
		}
		return $user;
	}

	/**
	 * Counts a failed login.
	 *
	 * @param mixed $login User name or email.
	 */
	public static function failed( $login ): void {
		if ( ! is_string( $login ) || '' === $login || null !== self::other_protection() ) {
			return;
		}
		$key = self::key();
		set_transient( $key, (int) get_transient( $key ) + 1, self::WINDOW );
	}

	/**
	 * Transient for this address (a keyed hash: the address is not stored).
	 */
	private static function key(): string {
		return 'kwazi_login_' . substr( ClientIp::hash(), 0, 40 );
	}
}

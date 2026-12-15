<?php
/**
 * Staff stay out of wp-admin (Fase 5b, setting "Keep staff out of wp-admin", default on): users with
 * only the Kwazi staff role go to the portal and see no admin bar. Other users are untouched.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Portal;

use Kwazi\Infrastructure\WordPress\Install\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where staff may go.
 */
final class Access {

	/**
	 * Pages of wp-admin that staff keep: requests of other plugins, uploads, and the profile (2FA setup).
	 */
	private const OPEN = array( 'admin-ajax.php', 'admin-post.php', 'async-upload.php', 'profile.php' );

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'guard' ), 1 );
		add_filter( 'show_admin_bar', array( self::class, 'admin_bar' ) );
		add_filter( 'login_redirect', array( self::class, 'login_redirect' ), 10, 3 );
	}

	/**
	 * Sends staff from wp-admin to the portal.
	 */
	public static function guard(): void {
		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only compared with the page of a 2FA plugin.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$to   = self::redirect( wp_get_current_user(), (string) $pagenow, $page );
		if ( null !== $to ) {
			wp_safe_redirect( $to );
			exit;
		}
	}

	/**
	 * Where a user goes instead of this wp-admin page, or null to stay.
	 *
	 * @param \WP_User $user    User.
	 * @param string   $pagenow wp-admin file, e.g. index.php.
	 * @param string   $page    The page argument of admin.php.
	 */
	public static function redirect( \WP_User $user, string $pagenow, string $page = '' ): ?string {
		if ( ! Portal::settings()['staff_out'] || ! self::staff_only( $user ) || in_array( $pagenow, self::OPEN, true ) ) {
			return null;
		}
		// The setup screen of a 2FA plugin in wp-admin stays reachable: exactly that page (the page
		// argument arrives in lower case through sanitize_key).
		parse_str( (string) wp_parse_url( TwoFactor::setup_url(), PHP_URL_QUERY ), $setup );
		if ( 'admin.php' === $pagenow && '' !== $page && strtolower( (string) ( $setup['page'] ?? '' ) ) === $page ) {
			return null;
		}
		return Portal::url();
	}

	/**
	 * No admin bar for staff on the site.
	 *
	 * @param bool $show Whether WordPress shows it.
	 */
	public static function admin_bar( bool $show ): bool {
		return $show && ! ( Portal::settings()['staff_out'] && self::staff_only( wp_get_current_user() ) );
	}

	/**
	 * After login staff land in the portal, unless they asked for another page.
	 *
	 * @param string                  $to        Where WordPress sends them.
	 * @param string                  $requested The redirect_to of the login.
	 * @param \WP_User|\WP_Error|null $user      User.
	 */
	public static function login_redirect( string $to, string $requested, $user ): string {
		if ( $user instanceof \WP_User && '' === $requested && Portal::settings()['staff_out'] && self::staff_only( $user ) ) {
			return Portal::url();
		}
		return $to;
	}

	/**
	 * Whether the Kwazi staff role is the only role of the user.
	 *
	 * @param \WP_User $user User.
	 */
	private static function staff_only( \WP_User $user ): bool {
		return array( Capabilities::STAFF_ROLE ) === array_values( $user->roles );
	}
}

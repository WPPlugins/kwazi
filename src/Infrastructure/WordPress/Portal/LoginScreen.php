<?php
/**
 * The WordPress login with the business, only when someone comes from the portal (redirect_to
 * points at it). The ordinary login of the site does not change (B12).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Portal;

use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Login screen of the portal.
 */
final class LoginScreen {

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_filter( 'login_headertext', array( self::class, 'header_text' ) );
		add_filter( 'login_headerurl', array( self::class, 'header_url' ) );
		add_filter( 'login_message', array( self::class, 'message' ) );
		add_action( 'login_enqueue_scripts', array( self::class, 'styles' ) );
		add_action( 'login_footer', array( self::class, 'footer' ) );
	}

	/**
	 * Whether this login leads to the portal.
	 */
	public static function for_portal(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only compared with the portal address.
		$to = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';
		return '' !== $to && str_starts_with( $to, Portal::url() );
	}

	/**
	 * The name of the business instead of the WordPress logo.
	 *
	 * @param string $text Text of the logo link.
	 */
	public static function header_text( $text ): string {
		if ( ! self::for_portal() ) {
			return (string) $text;
		}
		// WordPress prints this text unescaped. The logo is an image, not a CSS background: in an
		// attribute esc_url's &#038; is read as &, in CSS it would break the address.
		$name = Plugin::services()->booking_setup()->business()['name'];
		$logo = Portal::logo_url();
		return null === $logo ? esc_html( $name ) : '<img class="kwazi-login__logo" src="' . esc_url( $logo ) . '" alt="' . esc_attr( $name ) . '">';
	}

	/**
	 * The logo link goes to the portal.
	 *
	 * @param string $url Address.
	 */
	public static function header_url( $url ): string {
		return self::for_portal() ? Portal::url() : (string) $url;
	}

	/**
	 * "Team portal" under the name.
	 *
	 * @param string $message Messages above the form.
	 */
	public static function message( $message ): string {
		return self::for_portal() ? '<p class="kwazi-login__team">' . esc_html__( 'Team portal', 'kwazi' ) . '</p>' . $message : (string) $message;
	}

	/**
	 * The name as text instead of the WordPress logo.
	 */
	public static function styles(): void {
		if ( ! self::for_portal() ) {
			return;
		}
		$h1 = '.login h1 a{background:none;width:auto;height:auto;text-indent:0;overflow:visible;font-size:22px;font-weight:800;letter-spacing:.04em;line-height:1.3;color:#1a1a1a;text-decoration:none}'
			. '.login h1 a .kwazi-login__logo{display:block;max-width:220px;max-height:80px;width:auto;height:auto;margin:0 auto}';
		wp_add_inline_style( 'login', wp_strip_all_tags( $h1 . '.login .kwazi-login__team{margin:0 0 16px;text-align:center;color:#4a4a4a}.kwazi-login__powered{text-align:center;font-size:12px;color:#6d6d6d}' ) );
	}

	/**
	 * "Powered by Kwazi" under the form, only when the site turned it on.
	 */
	public static function footer(): void {
		if ( self::for_portal() && Portal::settings()['powered_by'] ) {
			echo '<p class="kwazi-login__powered">' . esc_html__( 'Powered by Kwazi', 'kwazi' ) . '</p>';
		}
	}
}

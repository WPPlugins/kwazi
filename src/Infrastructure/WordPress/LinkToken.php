<?php
/**
 * The secret token of a mail link (manage an appointment, confirm or end a subscription), kept out
 * of the page address: the pages run the theme, and analytics scripts there record the address. A
 * link with ?token= puts it in a short HttpOnly cookie and goes to the same address without it, as
 * WordPress does with password reset links (security pass 2026-10-16). Each link gets its own cookie,
 * named by a key in the address that reveals nothing of the token, so two open links never mix; and
 * since every link now shares one address, no page cache may store the page.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Link token.
 */
final class LinkToken {

	/**
	 * How long the token stays in the cookie; after that the link in the mail still works.
	 */
	private const LIFETIME = HOUR_IN_SECONDS;

	/**
	 * Nonce action of the forms on link pages.
	 */
	private const NONCE = 'kwazi_link';

	/**
	 * Keeps every mail-link page out of page caches. On opening a link with a token: keeps it in a
	 * cookie of that link and returns the address without it.
	 *
	 * @param string $cookie Cookie name.
	 * @return string|null Where to go, or null when the address holds no token.
	 */
	public static function redirect( string $cookie ): ?string {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The shared constant that page cache plugins read.
			define( 'DONOTCACHEPAGE', true );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public link for people without an account: the secret token is the authorisation.
		if ( self::posted() || ! isset( $_GET['token'] ) ) {
			return null;
		}
		$token = sanitize_text_field( wp_unslash( $_GET['token'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
		$key   = self::key( $token );
		if ( ! headers_sent() ) {
			setcookie(
				$cookie . '_' . $key,
				$token,
				array(
					'expires'  => time() + self::LIFETIME,
					'path'     => COOKIEPATH,
					'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
		return add_query_arg( 'k', $key, remove_query_arg( 'token' ) );
	}

	/**
	 * The token of this request: on a form post the token in the form, only with its nonce (never
	 * the cookie for an action, so a post from another site can't act on it); otherwise, and after
	 * a refused post, the token in this link's cookie, so the page shows again and nothing happens.
	 *
	 * @param string $cookie Cookie name.
	 */
	public static function read( string $cookie ): string {
		$token = self::posted_token();
		if ( '' !== $token ) {
			return $token;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks this link's cookie; reading acts on nothing.
		$key = isset( $_GET['k'] ) ? sanitize_key( wp_unslash( $_GET['k'] ) ) : '';
		if ( 1 !== preg_match( '/^[0-9a-f]{12}$/', $key ) || ! isset( $_COOKIE[ $cookie . '_' . $key ] ) ) {
			return '';
		}
		return sanitize_text_field( wp_unslash( $_COOKIE[ $cookie . '_' . $key ] ) );
	}

	/**
	 * Whether this request is a form post with a token and the nonce of that token: only then a
	 * page acts (cancel, confirm, unsubscribe, accept).
	 */
	public static function submitted(): bool {
		return '' !== self::posted_token();
	}

	/**
	 * The hidden fields of a form on a link page: the token and its nonce.
	 *
	 * @param string $token Token of the link.
	 */
	public static function fields( string $token ): string {
		return '<input type="hidden" name="token" value="' . esc_attr( $token ) . '">'
			. '<input type="hidden" name="_kwazi_nonce" value="' . esc_attr( wp_create_nonce( self::NONCE ) ) . '">';
	}

	/**
	 * The key of a token in the address (k=) and in its cookie name.
	 *
	 * @param string $token Token.
	 */
	public static function key( string $token ): string {
		return substr( hash( 'sha256', $token ), 0, 12 );
	}

	/**
	 * The posted token, read only after its nonce is verified; else ''.
	 */
	private static function posted_token(): string {
		if ( ! self::posted() ) {
			return '';
		}
		$nonce = isset( $_POST['_kwazi_nonce'] ) && is_string( $_POST['_kwazi_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_kwazi_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			return '';
		}
		return isset( $_POST['token'] ) && is_string( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
	}

	/**
	 * A notice when a post came without the nonce of its token (a page open too long, or signed in or
	 * out meanwhile): nothing was done, and the page shows its button again.
	 */
	public static function refused_notice(): string {
		return self::posted() && ! self::submitted()
			? '<p class="kwazi-form__error" role="alert">' . esc_html__( 'This page was open for too long, so nothing was done yet. Please try again.', 'kwazi' ) . '</p>'
			: '';
	}

	/**
	 * Whether this is a form post.
	 */
	private static function posted(): bool {
		return isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
	}
}

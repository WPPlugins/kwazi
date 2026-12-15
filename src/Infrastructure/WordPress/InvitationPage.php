<?php
/**
 * Accepting a team invitation that waits (docs/specs/team-rollen.md): ?kwazi_invite=… on the home
 * URL. The key leaves the address at once (LinkToken), and only the button acts, so a mail scanner
 * that opens the link changes nothing. An address with an account needs that account signed in.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The accept page.
 */
final class InvitationPage {

	private const COOKIE = 'kwazi_invite_token';

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'serve' ) );
	}

	/**
	 * Link in the mail.
	 *
	 * @param string $key Single-use key.
	 */
	public static function url( string $key ): string {
		return add_query_arg(
			array(
				'kwazi_invite' => '1',
				'token'        => rawurlencode( $key ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Shows the page when the query asks for it.
	 */
	public static function serve(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public link: the secret key is the authorisation.
		if ( ! isset( $_GET['kwazi_invite'] ) ) {
			return;
		}
		nocache_headers();
		$clean = LinkToken::redirect( self::COOKIE );
		if ( null !== $clean ) {
			wp_safe_redirect( $clean, 303 );
			exit;
		}
		// Only a post with the key and its nonce acts (LinkToken::submitted()); anything else shows the page.
		$post = LinkToken::submitted();
		$key  = LinkToken::read( self::COOKIE );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );

		$business = Plugin::services()->booking_setup()->business()['name'];
		if ( ! $post ) {
			/* translators: %s: business name */
			$html = '<p>' . esc_html( sprintf( __( 'You are invited to the team of %s in Kwazi.', 'kwazi' ), $business ) ) . '</p>'
				. '<form method="post" action="' . esc_url( remove_query_arg( 'token' ) ) . '">'
				. LinkToken::fields( $key )
				. '<p><button type="submit" class="kwazi-form__submit">' . esc_html__( 'Accept invitation', 'kwazi' ) . '</button></p></form>';
		} elseif ( ! PublicRateLimit::allow( 'invitation' ) ) {
			$html = '<p>' . esc_html__( 'Too many attempts. Please try again in a few minutes.', 'kwazi' ) . '</p>';
		} else {
			$current = get_current_user_id();
			$result  = Plugin::services()->schedules()->accept_invitation( $key, $current > 0 ? $current : null );
			if ( 'created' === $result['status'] ) {
				wp_safe_redirect( ( new WpStaffAccounts() )->password_url( (int) $result['user_id'] ), 303 );
				exit;
			}
			if ( 'joined' === $result['status'] ) {
				wp_safe_redirect( Portal\Portal::url(), 303 );
				exit;
			}
			$html = 'needs_account' === $result['status']
				? '<p>' . esc_html__( 'This invitation is for an existing account on this website. Ask the person who invited you to create your account first, then sign in and open the link again.', 'kwazi' ) . '</p>'
				: ( 'sign_in' === $result['status']
				? '<p>' . esc_html__( 'This address already has an account on this website. Sign in with that account, then accept the invitation again.', 'kwazi' ) . '</p>'
					// Back here after signing in: the key stays in this link's cookie for an hour.
					. '<p><a class="kwazi-form__submit" href="' . esc_url( wp_login_url( remove_query_arg( 'token' ) ) ) . '">' . esc_html__( 'Sign in', 'kwazi' ) . '</a></p>'
				: '<p>' . esc_html__( 'This invitation has expired or was already used. Ask for a new one.', 'kwazi' ) . '</p>' );
		}//end if
		status_header( 200 );
		MarketingPages::document( MarketingPages::card( __( 'Invitation', 'kwazi' ), LinkToken::refused_notice() . $html ), __( 'Invitation', 'kwazi' ) );
		exit;
	}
}

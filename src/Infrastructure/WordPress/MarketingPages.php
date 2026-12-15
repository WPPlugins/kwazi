<?php
/**
 * Public pages behind the links in the confirmation mail: confirm a subscription, or unsubscribe.
 * Opening a link only shows a button; the POST of that button acts, so mail scanners that open
 * links do not subscribe or unsubscribe anyone.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Infrastructure\WordPress\Frontend\FormRenderer;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ?kwazi_marketing=confirm|unsubscribe&token=… on the home URL.
 */
final class MarketingPages {

	private const ACTIONS = array( 'confirm', 'unsubscribe' );

	/**
	 * Cookie that holds the token while the page is open.
	 */
	private const COOKIE = 'kwazi_marketing_token';

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'serve' ) );
	}

	/**
	 * Link to a page.
	 *
	 * @param string $action confirm or unsubscribe.
	 * @param string $token  Token.
	 */
	public static function url( string $action, string $token ): string {
		return add_query_arg(
			array(
				'kwazi_marketing' => $action,
				'token'           => rawurlencode( $token ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Shows the page when the query asks for it.
	 */
	public static function serve(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- The query only routes and shows; a post acts only after LinkToken::submitted() verified its nonce and token.
		if ( ! isset( $_GET['kwazi_marketing'] ) ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_GET['kwazi_marketing'] ) );
		// phpcs:enable
		nocache_headers();
		// The token leaves the address before the theme's (analytics) scripts can see it.
		$clean = LinkToken::redirect( self::COOKIE );
		if ( null !== $clean ) {
			wp_safe_redirect( $clean, 303 );
			exit;
		}
		// Only a post with the token and its nonce acts (LinkToken::submitted()); anything else shows the page.
		$post  = LinkToken::submitted();
		$token = LinkToken::read( self::COOKIE );

		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		$html = $post && ! PublicRateLimit::allow( 'marketing' )
			? '<p>' . esc_html__( 'Too many attempts. Please try again in a few minutes.', 'kwazi' ) . '</p>'
			: self::render( $action, $token, $post );
		status_header( 200 );
		self::document( self::card( __( 'Your subscription', 'kwazi' ), LinkToken::refused_notice() . $html ) );
		exit;
	}

	/**
	 * Prints a whole page in the theme: the header and footer template parts of a block theme, or
	 * get_header()/get_footer() of a classic theme, around the content. Not indexed. Escapes late:
	 * the content through wp_kses() (PageHtml), the theme's parts printed by WordPress itself.
	 *
	 * @param string      $html  Content built by Kwazi.
	 * @param string|null $title Page title; "Your subscription" when null.
	 */
	public static function document( string $html, ?string $title = null ): void {
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		// The link opens on the home URL, so WordPress sees the front page: a SEO plugin's title for it
		// (Yoast filters at 15) and the classes of the home page must not reach this page.
		add_filter( 'pre_get_document_title', static fn() => ( $title ?? __( 'Your subscription', 'kwazi' ) ) . ' – ' . get_bloginfo( 'name' ), PHP_INT_MAX );
		add_filter( 'body_class', array( self::class, 'body_class' ), PHP_INT_MAX );
		// The page enqueues Kwazi's styles before the theme enqueues its own: move them to the end of
		// the queue, so a theme's button reset does not win over them.
		add_action( 'wp_enqueue_scripts', array( self::class, 'styles_last' ), PHP_INT_MAX );

		if ( ! wp_is_block_theme() ) {
			get_header();
			self::main( $html );
			get_footer();
			return;
		}
		// Render the parts once first, so their block styles are enqueued before wp_head() (as
		// template-canvas.php does); they are printed below.
		do_blocks( '<!-- wp:template-part {"slug":"header"} /--><!-- wp:template-part {"slug":"footer"} /-->' );
		echo '<!DOCTYPE html><html ';
		language_attributes();
		echo '><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '"><meta name="viewport" content="width=device-width, initial-scale=1">';
		if ( ! current_theme_supports( 'title-tag' ) ) {
			// Core prints a block theme's title from the template loader, which this page skips.
			echo '<title>' . esc_html( wp_get_document_title() ) . '</title>';
		}
		wp_head();
		echo '</head><body class="' . esc_attr( implode( ' ', get_body_class( 'kwazi-page-body' ) ) ) . '">';
		wp_body_open();
		echo '<div class="wp-site-blocks"><header class="wp-block-template-part">';
		block_template_part( 'header' );
		echo '</header>';
		self::main( $html );
		echo '<footer class="wp-block-template-part">';
		block_template_part( 'footer' );
		echo '</footer></div>';
		wp_footer();
		echo '</body></html>';
	}

	/**
	 * The content in Kwazi's main element, and the offset for a floating theme header.
	 *
	 * @param string $html Content built by Kwazi.
	 */
	private static function main( string $html ): void {
		echo '<main class="kwazi-page wp-block-group has-global-padding is-layout-constrained">';
		PageHtml::print( $html );
		echo '</main>';
		self::offset_script();
	}

	/**
	 * Kwazi's pages in the theme (manage an appointment, subscription, invitation) as one card in the
	 * style of the site: a theme's button and link colours stay outside it.
	 *
	 * @param string|null $title Title in the card, or null when the content has its own.
	 * @param string      $html  Escaped content.
	 */
	public static function card( ?string $title, string $html ): string {
		wp_enqueue_style( 'kwazi-booking' );
		return '<div class="' . esc_attr( FormRenderer::classes( 'kwazi-booking', FormRenderer::style() ) ) . ' kwazi-booking--page"' . FormRenderer::style_attribute() . '>'
			. ( null === $title ? '' : '<h1>' . esc_html( $title ) . '</h1>' )
			. $html
			. '</div>';
	}

	/**
	 * Body classes without those of the front page (home, page-id-…, its template), plus our own.
	 *
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public static function body_class( array $classes ): array {
		$classes = array_filter( $classes, static fn( string $name ) => ! in_array( $name, array( 'home', 'page', 'wp-singular', 'blog', 'front-page' ), true ) && ! preg_match( '/^(page-id-|page-template|page-parent|page-child|postid-|single)/', $name ) );
		return array_values( array_unique( array_merge( $classes, array( 'kwazi-page-body' ) ) ) );
	}

	/**
	 * Some themes float their header over the content (position fixed or absolute, e.g. an Elementor
	 * header): move the page below it. Looks just under the admin bar of a logged-in user. Without
	 * such a header nothing changes.
	 */
	private static function offset_script(): void {
		wp_print_inline_script_tag(
			'(function(){var m=document.querySelector(".kwazi-page"),b=document.getElementById("wpadminbar"),e=document.elementFromPoint(innerWidth/2,(b?b.offsetHeight:0)+2);if(!m)return;'
			. 'for(;e&&e!==document.body;e=e.parentElement){var p=getComputedStyle(e).position;if("fixed"===p||"absolute"===p){'
			. 'var gap=e.getBoundingClientRect().bottom-m.getBoundingClientRect().top;if(gap>0){m.style.paddingTop="calc("+gap+"px + 2rem)";}return;}}})();',
			array( 'id' => 'kwazi-page-offset' )
		);
	}

	/**
	 * Re-enqueues Kwazi's page styles at the end of the queue (dependencies print right before).
	 */
	public static function styles_last(): void {
		foreach ( array( 'kwazi-form', 'kwazi-booking' ) as $handle ) {
			if ( wp_style_is( $handle ) ) {
				wp_dequeue_style( $handle );
				wp_enqueue_style( $handle );
			}
		}
	}

	/**
	 * Page content: a button on opening the link, the result after pressing it.
	 *
	 * @param string $action confirm or unsubscribe.
	 * @param string $token  Token.
	 * @param bool   $post   Whether the button was pressed.
	 */
	public static function render( string $action, string $token, bool $post ): string {
		if ( ! in_array( $action, self::ACTIONS, true ) ) {
			return '<p>' . esc_html__( 'This link is not valid.', 'kwazi' ) . '</p>';
		}
		$site = get_bloginfo( 'name' );

		if ( ! $post ) {
			$text = 'confirm' === $action
				/* translators: %s: site name */
				? sprintf( __( 'Do you want to receive news and offers from %s?', 'kwazi' ), $site )
				/* translators: %s: site name */
				: sprintf( __( 'Do you no longer want to receive news and offers from %s?', 'kwazi' ), $site );
			$button = 'confirm' === $action ? __( 'Confirm my subscription', 'kwazi' ) : __( 'Unsubscribe me', 'kwazi' );
			return '<p>' . esc_html( $text ) . '</p>'
				. '<form method="post" action="' . esc_attr( esc_url_raw( add_query_arg( 'k', LinkToken::key( $token ), add_query_arg( 'kwazi_marketing', $action, home_url( '/' ) ) ) ) ) . '">'
				. LinkToken::fields( $token )
				. '<p><button type="submit" class="kwazi-form__submit">' . esc_html( $button ) . '</button></p>'
				. '</form>';
		}

		$marketing = Plugin::services()->marketing();
		if ( 'confirm' === $action ) {
			return $marketing->confirm( $token, ClientIp::hash() )
				/* translators: %s: site name */
				? '<p>' . esc_html( sprintf( __( 'Thank you! You are now subscribed to news and offers from %s.', 'kwazi' ), $site ) ) . '</p>'
				: '<p>' . esc_html__( 'This link has expired or was already used. You can subscribe again on our website.', 'kwazi' ) . '</p>';
		}
		return $marketing->unsubscribe_by_token( $token )
			/* translators: %s: site name */
			? '<p>' . esc_html( sprintf( __( 'You are unsubscribed. You will no longer receive news and offers from %s.', 'kwazi' ), $site ) ) . '</p>'
			: '<p>' . esc_html__( 'This link is not valid.', 'kwazi' ) . '</p>';
	}
}

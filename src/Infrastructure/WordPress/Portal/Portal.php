<?php
/**
 * Staff portal (Fase 5): the Kwazi app on its own page outside wp-admin and the theme, at a path
 * of the site (default /kwazi/). The WordPress login stands in front of it, so 2FA and security
 * plugins keep working. A page or another route with the same name always wins.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Portal;

use Kwazi\Domain\Portal\PortalSettingsService;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Infrastructure\WordPress\Admin\AdminApp;
use Kwazi\Infrastructure\WordPress\Frontend\BookingWidget;
use Kwazi\Infrastructure\WordPress\PageHtml;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Route, access and the page of the portal.
 */
final class Portal {

	/**
	 * Portal settings (array, autoloaded): path, staff_out, require_2fa, idle_hours, logo_id, powered_by.
	 */
	public const OPTION = 'kwazi_portal';

	/**
	 * Transient: hash of the token of the host check that is running.
	 */
	public const PROBE = 'kwazi_portal_probe';

	/**
	 * Version and path the rewrite rules were last flushed for.
	 */
	private const REWRITES = 'kwazi_rewrites';

	private const QUERY_VAR = 'kwazi_portal';

	/**
	 * Query argument with a screen of the app to open (link()).
	 */
	private const GO = 'kwazi_go';

	private const DEFAULT_PATH = 'kwazi';

	/**
	 * Paths of WordPress itself, never a portal.
	 */
	private const RESERVED = array( 'wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'wp-login', 'wp-login-php', 'wp-signup', 'wp-activate', 'wp-cron', 'xmlrpc', 'feed', 'comments', 'search', 'page', 'author', 'category', 'tag', 'type', 'embed', 'trackback', 'attachment', 'sitemap', 'robots', 'favicon', 'login', 'admin', 'dashboard' );

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'rewrite' ) );
		// Last on init, so every rule of the site is known before the rules are written (FFP-port).
		add_action( 'init', array( self::class, 'flush' ), PHP_INT_MAX );
		add_filter( 'query_vars', static fn( array $vars ): array => array_merge( $vars, array( self::QUERY_VAR ) ) );
		add_action( 'parse_request', array( self::class, 'yield_to_content' ) );
		add_action( 'parse_request', array( self::class, 'route_host' ), 9 );
		add_action( 'template_redirect', array( self::class, 'serve' ), 0 );
		add_action( 'init', array( self::class, 'probe_endpoint' ), 0 );
		// On the portal host, login, logout and the REST API stay on that host (cookies are per host).
		add_filter( 'site_url', array( self::class, 'on_host_url' ) );
		add_filter( 'rest_url', array( self::class, 'on_host_url' ) );
		// Styles, scripts and fonts load from the host itself: a browser refuses a font from another
		// domain without CORS headers (the app fell back to a system font on the portal host).
		add_filter( 'plugins_url', array( self::class, 'on_host_url' ) );
		add_filter( 'content_url', array( self::class, 'on_host_url' ) );
		add_filter( 'includes_url', array( self::class, 'on_host_url' ) );
		add_filter( 'allowed_redirect_hosts', static fn( array $hosts ): array => null === self::host() ? $hosts : array_merge( $hosts, array( (string) self::host() ) ) );
	}

	/**
	 * The portal host once its check passed, or null.
	 */
	public static function host(): ?string {
		$settings = self::settings();
		return '' !== $settings['host'] && $settings['host_reachable'] && $settings['host_https'] ? $settings['host'] : null;
	}

	/**
	 * Whether this request came in on the active portal host. Compared with the setting only: the
	 * Host header itself is never used to build an address.
	 */
	public static function on_host(): bool {
		$host = self::host();
		if ( null === $host || ! isset( $_SERVER['HTTP_HOST'] ) ) {
			return false;
		}
		$requested = strtolower( (string) preg_replace( '/:\d+$/', '', sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) ) );
		return $requested === $host;
	}

	/**
	 * An address of the site, on the portal host while the request is there.
	 *
	 * @param string $url Address.
	 */
	public static function on_host_url( $url ): string {
		$url = (string) $url;
		if ( ! self::on_host() ) {
			return $url;
		}
		$site = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return (string) preg_replace( '#^https?://' . preg_quote( $site, '#' ) . '(:\d+)?#i', 'https://' . self::host(), $url );
	}

	/**
	 * The root of the portal host is the portal.
	 *
	 * @param \WP $wp Current request.
	 */
	public static function route_host( \WP $wp ): void {
		if ( self::on_host() && in_array( $wp->request, array( '', 'book' ), true ) && empty( $wp->query_vars['rest_route'] ) ) {
			$wp->query_vars = array( self::QUERY_VAR => '' === $wp->request ? '1' : 'book' );
		}
	}

	/**
	 * The answer to a running host check, or null: only while a check runs and only for its token,
	 * keyed with a secret of this site, so another site on the host cannot give it.
	 *
	 * @param string $token Token of the check.
	 */
	public static function probe_answer( string $token ): ?string {
		$expected = get_transient( self::PROBE );
		if ( ! is_string( $expected ) || '' === $token || ! hash_equals( $expected, hash( 'sha256', $token ) ) ) {
			return null;
		}
		return hash_hmac( 'sha256', 'kwazi-portal-probe|' . $token, wp_salt( 'auth' ) );
	}

	/**
	 * The token of a host check in this request, as sent (letters and digits; not lower-cased).
	 */
	public static function probe_token(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The token is the check itself.
		$raw = isset( $_GET['kwazi_portal_probe'] ) ? sanitize_text_field( wp_unslash( $_GET['kwazi_portal_probe'] ) ) : '';
		return substr( (string) preg_replace( '/[^A-Za-z0-9]/', '', $raw ), 0, 64 );
	}

	/**
	 * Answers the host check (?kwazi_portal_probe=token) and stops.
	 */
	public static function probe_endpoint(): void {
		$token  = self::probe_token();
		$answer = '' === $token ? null : self::probe_answer( $token );
		if ( null === $answer ) {
			return;
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html( $answer );
		exit;
	}

	/**
	 * The path of the portal, e.g. kwazi.
	 */
	public static function path(): string {
		return self::settings()['path'];
	}

	/**
	 * Settings as stored, with the defaults for anything missing or invalid.
	 *
	 * @return array{path: string, staff_out: bool, require_2fa: bool, idle_hours: int, logo_id: int|null, powered_by: bool, booking_page: bool, host: string, host_reachable: bool, host_https: bool, host_checked_at: string|null}
	 */
	public static function settings(): array {
		$stored = get_option( self::OPTION );
		$stored = is_array( $stored ) ? $stored : array();
		$path   = is_string( $stored['path'] ?? null ) ? $stored['path'] : '';
		$idle   = (int) ( $stored['idle_hours'] ?? 8 );
		$logo   = (int) ( $stored['logo_id'] ?? 0 );
		$host   = is_string( $stored['host'] ?? null ) ? strtolower( $stored['host'] ) : '';
		return array(
			'path'            => null === self::invalid( $path ) ? $path : self::DEFAULT_PATH,
			'staff_out'       => ! isset( $stored['staff_out'] ) || (bool) $stored['staff_out'],
			'require_2fa'     => ! empty( $stored['require_2fa'] ),
			'idle_hours'      => in_array( $idle, PortalSettingsService::IDLE_HOURS, true ) ? $idle : 8,
			'logo_id'         => $logo > 0 ? $logo : null,
			'powered_by'      => ! empty( $stored['powered_by'] ),
			'booking_page'    => ! empty( $stored['booking_page'] ),
			'host'            => $host,
			'host_reachable'  => '' !== $host && ! empty( $stored['host_reachable'] ),
			'host_https'      => '' !== $host && ! empty( $stored['host_https'] ),
			'host_checked_at' => is_string( $stored['host_checked_at'] ?? null ) ? $stored['host_checked_at'] : null,
		);
	}

	/**
	 * Address of the logo, or null for the business name.
	 */
	public static function logo_url(): ?string {
		$id = self::settings()['logo_id'];
		return null === $id ? null : ( new WpPortal() )->image_url( $id );
	}

	/**
	 * Address of the portal.
	 */
	public static function url(): string {
		$host = self::host();
		if ( null !== $host ) {
			return 'https://' . $host . '/';
		}
		return get_option( 'permalink_structure' )
			? home_url( '/' . self::path() . '/' )
			: add_query_arg( self::QUERY_VAR, '1', home_url( '/' ) );
	}

	/**
	 * Link to a screen of the app through the portal, e.g. for mails: contacts/<uuid>. The route is a
	 * query argument (a #fragment would not survive the login form); after the login, response()
	 * sends on to the screen. Anything that is not a plain route gives the portal itself.
	 *
	 * @param string $route Route of the app, without # or leading slash.
	 */
	public static function link( string $route ): string {
		return self::route( $route ) ? add_query_arg( self::GO, $route, self::url() ) : self::url();
	}

	/**
	 * Whether a value is a route of the app: letters, digits, -, _ and / between parts. No scheme,
	 * host, query, fragment, dots or line breaks, so it can never lead elsewhere.
	 *
	 * @param string $route Value.
	 */
	private static function route( string $route ): bool {
		return 1 === preg_match( '#^[a-z0-9_-]+(/[a-z0-9_-]+)*$#', $route );
	}

	/**
	 * The route asked for in this request, or ''.
	 */
	private static function requested_route(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only a route of the app, checked by route(); no action.
		$route = isset( $_GET[ self::GO ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ self::GO ] ) ) : '';
		return self::route( $route ) ? $route : '';
	}

	/**
	 * Adds the route of the portal.
	 */
	public static function rewrite(): void {
		add_rewrite_rule( '^' . self::path() . '/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
		add_rewrite_rule( '^' . self::path() . '/book/?$', 'index.php?' . self::QUERY_VAR . '=book', 'top' );
	}

	/**
	 * Address of the booking page on its own (P4).
	 */
	public static function booking_url(): string {
		$host = self::host();
		return null !== $host ? 'https://' . $host . '/book' : ( new WpPortal() )->booking_url( self::path() );
	}

	/**
	 * Writes the rewrite rules again after an update or a new path; at most once a minute for the
	 * same state, so a second new path (a typo fixed) works at once.
	 */
	public static function flush(): void {
		// The last part changes with the routes themselves (r2: the booking page).
		$marker = KWAZI_VERSION . '|' . self::path() . '|r2';
		if ( get_option( self::REWRITES ) === $marker || get_transient( 'kwazi_rewrite_lock' ) === $marker ) {
			return;
		}
		set_transient( 'kwazi_rewrite_lock', $marker, MINUTE_IN_SECONDS );
		// Read on every request: existing and autoloaded, it costs no query.
		add_option( self::OPTION, array( 'path' => self::DEFAULT_PATH ), '', true );
		flush_rewrite_rules( false );
		update_option( self::REWRITES, $marker, true );
	}

	/**
	 * A published page or post with the name of the portal wins: the portal never takes over content.
	 *
	 * @param \WP $wp Current request.
	 */
	public static function yield_to_content( \WP $wp ): void {
		if ( empty( $wp->query_vars[ self::QUERY_VAR ] ) || ! get_option( 'permalink_structure' ) ) {
			return;
		}
		$path = self::path() . ( 'book' === $wp->query_vars[ self::QUERY_VAR ] ? '/book' : '' );
		$post = get_page_by_path( $path, OBJECT, get_post_types( array( 'public' => true ) ) );
		if ( $post instanceof \WP_Post && is_post_publicly_viewable( $post ) ) {
			$wp->query_vars = 'page' === $post->post_type
				? array( 'page_id' => $post->ID )
				: array(
					'p'         => $post->ID,
					'post_type' => $post->post_type,
				);
		}
	}

	/**
	 * Whether this request is for the portal.
	 */
	public static function requested(): bool {
		return '' !== (string) get_query_var( self::QUERY_VAR );
	}

	/**
	 * Sends the portal and stops: the theme never renders it.
	 */
	public static function serve(): void {
		if ( ! self::requested() ) {
			return;
		}
		$book = 'book' === get_query_var( self::QUERY_VAR );
		// With an active host the portal lives there (over HTTPS); the path sends people on.
		if ( null !== self::host() && ( ! self::on_host() || ! is_ssl() ) ) {
			wp_safe_redirect( $book ? self::booking_url() : self::url() );
			exit;
		}
		if ( $book ) {
			$response = self::booking_response();
			foreach ( self::headers( true ) as $name => $value ) {
				header( $name . ': ' . $value );
			}
			status_header( $response['status'] );
			self::render( $response['page'] );
			exit;
		}
		$response = self::response();
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The shared constant that page cache plugins read.
			define( 'DONOTCACHEPAGE', true );
		}
		foreach ( self::headers() as $name => $value ) {
			header( $name . ': ' . $value );
		}
		if ( isset( $response['redirect'] ) ) {
			wp_safe_redirect( $response['redirect'], $response['status'] );
			exit;
		}
		status_header( $response['status'] );
		self::render( $response['page'] );
		exit;
	}

	/**
	 * What the current user gets: the WordPress login, a message, or the app.
	 *
	 * @return array{status: int, redirect?: string, page?: array<string, mixed>}
	 */
	public static function response(): array {
		$route = self::requested_route();
		if ( ! is_user_logged_in() ) {
			return array(
				'status'   => 302,
				'redirect' => wp_login_url( '' === $route ? self::url() : self::link( $route ) ),
			);
		}
		if ( ! current_user_can( Capability::VIEW_CONTACTS ) ) {
			$body = '<main class="kwazi-portal__message"><h1>' . esc_html__( 'No access to Kwazi', 'kwazi' ) . '</h1><p>'
				. esc_html__( 'Your account doesn’t have access to Kwazi. Ask the owner of this website to give you access.', 'kwazi' ) . '</p></main>';
			return array(
				'status' => 403,
				'page'   => self::document( $body, array(), array() ),
			);
		}
		if ( TwoFactor::blocks( wp_get_current_user() ) ) {
			return array(
				'status' => 403,
				'page'   => self::document( TwoFactor::setup_message(), array(), array() ),
			);
		}
		if ( '' !== $route ) {
			return array(
				'status'   => 302,
				'redirect' => self::url() . '#/' . $route,
			);
		}
		$styles = AdminApp::assets( 'dashboard' );
		return array(
			'status' => 200,
			'page'   => self::document( '<div id="kwazi-app" class="kwazi-app"></div>', $styles, array( 'kwazi-admin' ) ),
		);
	}

	/**
	 * The booking page on its own (P4): the widget without the theme, with the business; for every
	 * visitor. Not found while it is off or the booking app is off.
	 *
	 * @return array{status: int, page: array<string, mixed>}
	 */
	public static function booking_response(): array {
		$business = Plugin::services()->booking_setup()->business()['name'];
		if ( ! self::settings()['booking_page'] || ! Plugin::apps()->is_enabled( 'booking' ) ) {
			return array(
				'status' => 404,
				'page'   => self::page( $business, '', '<main class="kwazi-portal__message"><h1>' . esc_html__( 'Page not found', 'kwazi' ) . '</h1></main>', array(), array(), home_url( '/' ) ),
			);
		}
		$widget = BookingWidget::render();
		$ours   = static fn( array $queue ): array => array_values( array_filter( $queue, static fn( string $handle ) => str_starts_with( $handle, 'kwazi-' ) ) );
		return array(
			'status' => 200,
			'page'   => self::page( $business, '', '<main class="kwazi-portal__book">' . $widget . '</main>', $ours( wp_styles()->queue ), $ours( wp_scripts()->queue ), home_url( '/' ) ),
		);
	}

	/**
	 * Headers of the portal: not in a frame, no sniffing, not indexed, never cached. The booking page
	 * on its own gets the same, except never cached (that is for the portal only, spec 5 item 7).
	 *
	 * @param bool $booking_page For the booking page on its own.
	 * @return array<string, string>
	 */
	public static function headers( bool $booking_page = false ): array {
		$headers = array(
			'X-Frame-Options'        => 'SAMEORIGIN',
			'X-Content-Type-Options' => 'nosniff',
			'Referrer-Policy'        => 'strict-origin-when-cross-origin',
			'X-Robots-Tag'           => 'noindex, nofollow',
		);
		return $booking_page ? $headers : $headers + array( 'Cache-Control' => 'no-store, private' );
	}

	/**
	 * Why a path cannot be the portal, or null when it is free.
	 *
	 * @param string $path Path.
	 * @return string|null invalid, reserved or in_use.
	 */
	public static function collision( string $path ): ?string {
		if ( null !== self::invalid( $path ) ) {
			return 'invalid';
		}
		if ( in_array( $path, self::RESERVED, true ) ) {
			return 'reserved';
		}
		// Any status: a draft or private page may be published later.
		$post = get_page_by_path( $path, OBJECT, get_post_types() );
		if ( $post instanceof \WP_Post && 'trash' !== $post->post_status ) {
			return 'in_use';
		}
		foreach ( get_post_types( array(), 'objects' ) as $type ) {
			$slug = is_array( $type->rewrite ) ? (string) ( $type->rewrite['slug'] ?? '' ) : '';
			if ( $path === $slug || ( is_string( $type->has_archive ) && $path === $type->has_archive ) ) {
				return 'in_use';
			}
		}
		// A route of another plugin (or of WordPress) that starts with this path.
		// The portal's own routes (the portal and its booking page) do not count.
		$own = array( '^' . self::path() . '/?$', '^' . self::path() . '/book/?$' );
		foreach ( array_keys( (array) get_option( 'rewrite_rules' ) ) as $regex ) {
			$regex = (string) $regex;
			if ( in_array( $regex, $own, true ) ) {
				continue;
			}
			$plain = ltrim( $regex, '^' );
			if ( str_starts_with( $plain, $path ) && in_array( substr( $plain, strlen( $path ), 1 ), array( '/', '$', '(', '?', '' ), true ) ) {
				return 'in_use';
			}
			// A first segment that is a number pattern, like the year archive ([0-9]{4}).
			// ponytail: only digit groups; the catch-all page and post rules would match any path.
			$first = explode( '/', $plain, 2 )[0];
			if ( 1 === preg_match( '/^\((?:\[0-9\]|\\\\d)[^()|.]*\)$/', $first ) && 1 === preg_match( '#^' . $first . '$#', $path ) ) {
				return 'in_use';
			}
		}
		return null;
	}

	/**
	 * Why a path is not a valid slug, or null.
	 *
	 * @param string $path Path.
	 */
	private static function invalid( string $path ): ?string {
		return 1 === preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $path ) && strlen( $path ) <= 50 ? null : 'invalid';
	}

	/**
	 * The portal page: the header with the signed-in user around the content.
	 *
	 * @param string   $body    Escaped content.
	 * @param string[] $styles  Style handles.
	 * @param string[] $scripts Script handles.
	 * @return array<string, mixed>
	 */
	private static function document( string $body, array $styles, array $scripts ): array {
		$user = wp_get_current_user();
		$name = (string) $user->display_name;
		$who  = '<span class="kwazi-portal__user"><span class="kwazi-portal__avatar" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ) . '</span>'
			. '<span class="kwazi-portal__name">' . esc_html( $name ) . '</span><a href="' . esc_url( wp_logout_url( self::url() ) ) . '">' . esc_html__( 'Sign out', 'kwazi' ) . '</a></span>';
		return self::page( Plugin::services()->booking_setup()->business()['name'], $who, $body, $styles, $scripts );
	}

	/**
	 * A whole page: only Kwazi's own styles and scripts, never the theme's. Printed by render().
	 *
	 * @param string   $business Name of the business.
	 * @param string   $extra    HTML at the end of the header.
	 * @param string   $body     Content.
	 * @param string[] $styles   Style handles.
	 * @param string[] $scripts  Script handles.
	 * @param ?string  $home     Where the logo leads; null for the portal's overview.
	 * @return array<string, mixed>
	 */
	private static function page( string $business, string $extra, string $body, array $styles, array $scripts, ?string $home = null ): array {
		$logo = self::logo_url();
		// The logo or the name, never both (Boyd, 2026-10-18); the logo carries the name for screen
		// readers. A click leads back to the overview; on the booking page to the website.
		$brand = '<a class="kwazi-portal__home" href="' . esc_url( $home ?? self::url() . '#/overview' ) . '">'
			. ( null === $logo
				? esc_html( $business )
				: '<img class="kwazi-portal__logo" src="' . esc_url( $logo ) . '" alt="' . esc_attr( $business ) . '">' )
			. '</a>';
		return array(
			// "Kwazi" only in the signed-in portal: public pages carry no credit unless turned on (wp.org guideline 10).
			'title'   => null === $home ? $business . ' · Kwazi' : $business,
			'header'  => '<span class="kwazi-portal__business">' . $brand . '</span>' . $extra,
			'body'    => $body,
			'styles'  => $styles,
			'scripts' => $scripts,
		);
	}

	/**
	 * Prints a page, escaping late: the content through wp_kses() (PageHtml), the styles and scripts
	 * by WordPress itself.
	 *
	 * @param array<string, mixed> $page From page().
	 */
	public static function render( array $page ): void {
		// The page's own styles as an inline style on a handle without a file.
		wp_register_style( 'kwazi-portal-page', false, array(), KWAZI_VERSION );
		wp_add_inline_style( 'kwazi-portal-page', wp_strip_all_tags( self::css() ) );
		echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '">'
			. '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">'
			. '<title>' . esc_html( (string) $page['title'] ) . '</title>';
		// Only these handles (an empty list would print the whole queue).
		wp_print_styles( array_merge( (array) $page['styles'], array( 'kwazi-portal-page' ) ) );
		echo '</head><body class="kwazi-portal"><header class="kwazi-portal__header">';
		PageHtml::print( (string) $page['header'] );
		echo '</header>';
		PageHtml::print( (string) $page['body'] );
		if ( array() !== $page['scripts'] ) {
			wp_print_scripts( (array) $page['scripts'] );
		}
		echo '</body></html>';
	}

	/**
	 * The page of a response as it is printed (for tests and checks).
	 *
	 * @param array{page?: array<string, mixed>} $response From response() or booking_response().
	 */
	public static function html( array $response ): string {
		ob_start();
		self::render( $response['page'] ?? array() );
		return (string) ob_get_clean();
	}

	/**
	 * The few styles of the page around the app (the app brings its own).
	 */
	private static function css(): string {
		return 'body.kwazi-portal{margin:0;background:#fff;color:#090909;font-family:Montserrat,system-ui,-apple-system,"Segoe UI",sans-serif}'
			. '.kwazi-portal__header{display:flex;align-items:center;gap:15px;min-height:60px;padding:0 30px;border-bottom:1px solid #e3e3e3;box-sizing:border-box}'
			. '.kwazi-portal__business{display:flex;align-items:center;gap:12px;font-weight:700;font-size:14px}.kwazi-portal__logo{display:block;max-height:32px;width:auto}.kwazi-portal__home{color:inherit;text-decoration:none}.kwazi-portal__user{margin-left:auto;display:flex;align-items:center;gap:10px;font-size:13px}'
			. '.kwazi-portal__avatar{display:inline-grid;place-items:center;width:28px;height:28px;border-radius:50%;background:#fdf1e8;color:#7d3d12;font-weight:700;font-size:12px}.kwazi-portal__user a{margin-left:6px}'
			. '.kwazi-portal__user a{color:#A4521B;font-weight:700;text-decoration:none}.kwazi-portal__book{max-width:960px;margin:30px auto;padding:0 20px}.kwazi-portal__message{max-width:560px;margin:60px auto;padding:0 20px;line-height:1.6}'
			. '.kwazi-portal__message .kwazi-portal__button{display:inline-block;padding:12px 18px;border:2px solid #DE7A37;border-radius:5px;color:#A4521B;font-weight:700;text-decoration:none}'
			. '@media (max-width:600px){.kwazi-portal__header{padding:0 15px}.kwazi-portal__name{display:none}}';
	}
}

<?php
/**
 * Where contacts come from (docs/specs/herkomst.md): the script that keeps the first and last source
 * in the kwazi_attr cookie after the visitor's consent, and reading that cookie for a submission.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Frontend;

use Kwazi\Infrastructure\WordPress\WpGeneralSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Attribution on the website.
 */
final class Attribution {

	public const COOKIE = 'kwazi_attr';

	/**
	 * Cookie tools with an adapter in the script, by the start of their plugin folder (free and premium).
	 */
	private const TOOLS = array(
		'complianz-gdpr'     => 'Complianz',
		'cookie-law-info'    => 'CookieYes',
		'cookiebot'          => 'Cookiebot',
		'borlabs-cookie'     => 'Borlabs Cookie',
		'real-cookie-banner' => 'Real Cookie Banner',
	);

	/**
	 * Largest consent cookie of a tool that is read (security: never more).
	 */
	private const MAX_TOOL_COOKIE = 4096;

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'init', array( self::class, 'consent_api' ) );
	}

	/**
	 * URL of the script; the Tag Manager tag loads it from here.
	 */
	public static function script_url(): string {
		return plugin_dir_url( KWAZI_FILE ) . 'assets/public/attribution.js';
	}

	/**
	 * Loads the script on public pages, unless it is off or Google Tag Manager loads it. In auto mode
	 * the script itself finds the consent tool; without one it keeps nothing.
	 */
	public static function enqueue(): void {
		$settings = ( new WpGeneralSettings() )->attribution();
		if ( ! $settings['enabled'] || 'gtm' === $settings['consent'] ) {
			return;
		}
		wp_enqueue_script(
			'kwazi-attribution',
			self::script_url(),
			array(),
			KWAZI_VERSION,
			array(
				'in_footer' => false,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			'kwazi-attribution',
			'window.kwaziAttributionConfig = ' . wp_json_encode(
				array(
					'consent'  => $settings['consent'],
					'category' => $settings['category'],
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Tells the WP Consent API (and the cookie plugins that read it) that Kwazi waits for consent,
	 * and which cookie it sets.
	 */
	public static function consent_api(): void {
		add_filter( 'wp_consent_api_registered_' . plugin_basename( KWAZI_FILE ), '__return_true' );
		$settings = ( new WpGeneralSettings() )->attribution();
		if ( $settings['enabled'] && function_exists( 'wp_add_cookie_info' ) ) {
			wp_add_cookie_info(
				self::COOKIE,
				'Kwazi',
				$settings['category'],
				__( '90 days', 'kwazi' ),
				__( 'Remembers how you found this website (for example a link, an ad or a search engine), so the business knows where its contacts come from.', 'kwazi' ),
				__( 'Source, campaign and landing page of your first and last visit.', 'kwazi' )
			);
		}
	}

	/**
	 * The active cookie tools the script has an adapter for, by name.
	 *
	 * @return string[]
	 */
	public static function cookie_tools(): array {
		$found = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $plugin ) {
			foreach ( self::TOOLS as $folder => $name ) {
				if ( str_starts_with( (string) $plugin, $folder ) ) {
					$found[ $name ] = true;
				}
			}
		}
		return array_keys( $found );
	}

	/**
	 * The raw cookie for a submission, or '' when attribution is off or the visitor's consent is gone:
	 * a cookie from an earlier consent is not enough. Checked in the Domain (Touch). In auto mode the
	 * WP Consent API decides when it is there; else only an explicit "yes" in the cookie of a known tool
	 * (wp.org review 4.6). Consent Mode, TCF, Borlabs and Real Cookie Banner have no readable cookie here,
	 * so without the WP Consent API nothing is kept on the server.
	 */
	public static function cookie(): string {
		$settings = ( new WpGeneralSettings() )->attribution();
		if ( ! $settings['enabled'] ) {
			return '';
		}
		if ( 'auto' === $settings['consent'] ) {
			// With the WP Consent API its answer counts, as in 1.0.5: an expired consent is no consent.
			$gone = function_exists( 'wp_has_consent' )
				? ! wp_has_consent( $settings['category'] )
				: ! self::granted( $settings['category'], self::consent_cookies( $settings['category'] ) );
			if ( $gone ) {
				return '';
			}
		}
		// An array (kwazi_attr[]=…) becomes ''; the Domain checks the rest.
		return isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : ''; // phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE -- Read only for a form submission, never cached.
	}

	/**
	 * Only the consent tools' cookies that granted() reads, each one sanitized (PHP has already decoded
	 * them, Cookiebot's too).
	 *
	 * @param string $category marketing or statistics.
	 * @return array<string, string>
	 */
	private static function consent_cookies( string $category ): array {
		$cookies = array();
		foreach ( array( 'wp_consent_' . $category, 'cmplz_' . $category, 'cmplz_rt_' . $category, 'cookieyes-consent', 'CookieConsent' ) as $name ) {
			// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE -- Read only for a form submission, never cached.
			if ( isset( $_COOKIE[ $name ] ) && is_string( $_COOKIE[ $name ] ) ) {
				$cookies[ $name ] = sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ); // phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE -- Read only for a form submission, never cached.
			}
		}
		return $cookies;
	}

	/**
	 * Whether the visitor gave consent for the category in the cookie of a known consent tool: only an
	 * explicit yes counts, and an explicit no of any tool wins (wp.org review 4.6, 2026-12-04). A
	 * missing, expired, undecided or unreadable cookie is no consent. Values are only read, never
	 * stored or shown.
	 *
	 * @param string               $category marketing or statistics.
	 * @param array<string, mixed> $cookies  Consent cookies, sanitized (consent_cookies()).
	 */
	public static function granted( string $category, array $cookies ): bool {
		$answers = self::answers( $category, $cookies );
		return in_array( true, $answers, true ) && ! in_array( false, $answers, true );
	}

	/**
	 * The answer of each consent tool that has decided: true (yes) or false (no).
	 *
	 * @param string               $category marketing or statistics.
	 * @param array<string, mixed> $cookies  Consent cookies, sanitized (consent_cookies()).
	 * @return bool[]
	 */
	private static function answers( string $category, array $cookies ): array {
		$value   = static function ( string $name ) use ( $cookies ): string {
			$raw = $cookies[ $name ] ?? '';
			return is_string( $raw ) && strlen( $raw ) <= self::MAX_TOOL_COOKIE ? $raw : '';
		};
		$answers = array();
		// The WP Consent API keeps its own cookie per category; Complianz: cmplz_<category> (cmplz_rt_
		// on a multisite main site) is allow, deny or empty.
		foreach ( array( 'wp_consent_' . $category, 'cmplz_' . $category, 'cmplz_rt_' . $category ) as $name ) {
			$answer = $value( $name );
			if ( 'allow' === $answer || 'deny' === $answer ) {
				$answers[] = 'allow' === $answer;
			}
		}
		// CookieYes: "consentid:…,consent:no,action:yes,advertisement:no,analytics:no". Written before any
		// choice too, so only with action:yes.
		$yes = $value( 'cookieyes-consent' );
		if ( '' !== $yes ) {
			$pairs = array();
			foreach ( explode( ',', $yes ) as $pair ) {
				$parts = explode( ':', $pair, 2 );
				if ( 2 === count( $parts ) ) {
					$pairs[ trim( $parts[0] ) ] = trim( $parts[1] );
				}
			}
			$slug = 'marketing' === $category ? 'advertisement' : 'analytics';
			if ( 'yes' === ( $pairs['action'] ?? '' ) && in_array( $pairs[ $slug ] ?? '', array( 'yes', 'no' ), true ) ) {
				$answers[] = 'yes' === $pairs[ $slug ];
			}
		}
		// Cookiebot: CookieConsent is "-1" outside consent regions (Cookiebot itself: no consent needed),
		// else a URL-encoded JS-like object such as {stamp:'…',necessary:true,marketing:false,…}.
		$bot = rawurldecode( $value( 'CookieConsent' ) );
		if ( '-1' === $bot ) {
			$answers[] = true;
		} elseif ( 1 === preg_match( '/[{,]\s*' . $category . '\s*:\s*(true|false)\b/', $bot, $match ) ) {
			$answers[] = 'true' === $match[1];
		}
		return $answers;
	}
}

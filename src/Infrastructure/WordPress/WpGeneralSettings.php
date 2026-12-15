<?php
/**
 * General settings in WordPress: the currency option, the trusted proxy header of ClientIp, and
 * the time zone and week start of WordPress itself.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Settings\GeneralSettingsService;
use Kwazi\Domain\Settings\GeneralStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * General settings store.
 */
final class WpGeneralSettings implements GeneralStore {

	public const CURRENCY_OPTION    = 'kwazi_currency';
	public const COUNTRY_OPTION     = 'kwazi_default_country';
	public const ATTRIBUTION_OPTION = 'kwazi_attribution';

	/**
	 * Settings for where contacts come from; off until switched on.
	 *
	 * @return array{enabled: bool, consent: string, category: string}
	 */
	public function attribution(): array {
		$stored = get_option( self::ATTRIBUTION_OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'enabled'  => true === ( $stored['enabled'] ?? false ),
			// Not stored, or the WP Consent API of 1.0.5: automatic (H5).
			'consent'  => in_array( $stored['consent'] ?? null, GeneralSettingsService::CONSENT_MODES, true ) ? $stored['consent'] : 'auto',
			'category' => in_array( $stored['category'] ?? null, GeneralSettingsService::CONSENT_CATEGORIES, true ) ? $stored['category'] : 'marketing',
		);
	}

	/**
	 * Saves them; every public page reads them, so autoloaded.
	 *
	 * @param array{enabled: bool, consent: string, category: string} $settings Checked settings.
	 */
	public function save_attribution( array $settings ): void {
		update_option( self::ATTRIBUTION_OPTION, $settings, true );
	}

	/**
	 * Whether the WP Consent API is active, which cookie tools Kwazi recognises, and the URL of the
	 * script (for the Tag Manager tag).
	 *
	 * @return array{consent_api: bool, cookie_tools: string[], script_url: string}
	 */
	public function attribution_site(): array {
		return array(
			'consent_api'  => function_exists( 'wp_has_consent' ),
			'cookie_tools' => Frontend\Attribution::cookie_tools(),
			'script_url'   => Frontend\Attribution::script_url(),
		);
	}

	/**
	 * Country for phone numbers; Belgium until chosen.
	 */
	public function country(): string {
		$stored = get_option( self::COUNTRY_OPTION, 'BE' );
		return is_string( $stored ) && ( '' === $stored || 1 === preg_match( '/^[A-Z]{2}$/', $stored ) ) ? $stored : 'BE';
	}

	/**
	 * Saves the country for phone numbers (only imports and forms read it: not autoloaded).
	 *
	 * @param string $country Code, or ''.
	 */
	public function save_country( string $country ): void {
		update_option( self::COUNTRY_OPTION, $country, false );
	}

	/**
	 * Currency of prices; euro until chosen.
	 */
	public function currency(): string {
		$stored = get_option( self::CURRENCY_OPTION, 'EUR' );
		return is_string( $stored ) && 1 === preg_match( '/^[A-Z]{3}$/', $stored ) ? $stored : 'EUR';
	}

	/**
	 * Saves the currency; the booking widget reads it, so autoloaded.
	 *
	 * @param string $currency ISO 4217 code.
	 */
	public function save_currency( string $currency ): void {
		update_option( self::CURRENCY_OPTION, $currency, true );
	}

	/**
	 * The trusted proxy header.
	 */
	public function ip_header(): string {
		$header = get_option( ClientIp::OPTION, '' );
		return is_string( $header ) && in_array( $header, ClientIp::HEADERS, true ) ? $header : '';
	}

	/**
	 * Saves the trusted proxy header.
	 *
	 * @param string $header Header, or ''.
	 */
	public function save_ip_header( string $header ): void {
		update_option( ClientIp::OPTION, $header, true );
	}

	/**
	 * Proxy headers that can be trusted.
	 *
	 * @return string[]
	 */
	public function ip_headers(): array {
		return ClientIp::HEADERS;
	}

	/**
	 * Which of them this request has (names only).
	 *
	 * @return string[]
	 */
	public function ip_headers_seen(): array {
		return array_values( array_filter( ClientIp::HEADERS, static fn( string $header ): bool => ! empty( $_SERVER[ $header ] ) ) );
	}

	/**
	 * Time zone of the site, as WordPress names it (a city or an offset such as +02:00).
	 */
	public function timezone(): string {
		return wp_timezone_string();
	}

	/**
	 * First day of the week.
	 */
	public function week_start(): int {
		return (int) get_option( 'start_of_week', 1 );
	}
}

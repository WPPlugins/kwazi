<?php
/**
 * Port: the general settings and what WordPress decides (time zone, week start).
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * General settings port.
 */
interface GeneralStore {

	/**
	 * Currency of prices (ISO 4217).
	 */
	public function currency(): string;

	/**
	 * Saves the currency.
	 *
	 * @param string $currency ISO 4217 code.
	 */
	public function save_currency( string $currency ): void;

	/**
	 * The trusted proxy header, or ''.
	 */
	public function ip_header(): string;

	/**
	 * Saves the trusted proxy header.
	 *
	 * @param string $header One of ip_headers(), or ''.
	 */
	public function save_ip_header( string $header ): void;

	/**
	 * Proxy headers that can be trusted.
	 *
	 * @return string[]
	 */
	public function ip_headers(): array;

	/**
	 * Which of those headers this request has.
	 *
	 * @return string[]
	 */
	public function ip_headers_seen(): array;

	/**
	 * Country for phone numbers (ISO 3166-1 alpha-2), or '' to keep numbers as typed.
	 */
	public function country(): string;

	/**
	 * Saves the country for phone numbers.
	 *
	 * @param string $country One of PhoneNumber::COUNTRIES, or ''.
	 */
	public function save_country( string $country ): void;

	/**
	 * Time zone of the site.
	 */
	public function timezone(): string;

	/**
	 * First day of the week (0 = Sunday).
	 */
	public function week_start(): int;

	/**
	 * Settings for where contacts come from (docs/specs/herkomst.md).
	 *
	 * @return array{enabled: bool, consent: string, category: string}
	 */
	public function attribution(): array;

	/**
	 * Saves them.
	 *
	 * @param array{enabled: bool, consent: string, category: string} $settings Checked settings.
	 */
	public function save_attribution( array $settings ): void;

	/**
	 * What the site offers for it: whether the WP Consent API is active, the cookie tools Kwazi
	 * recognises and the URL of the script.
	 *
	 * @return array{consent_api: bool, cookie_tools: string[], script_url: string}
	 */
	public function attribution_site(): array;
}

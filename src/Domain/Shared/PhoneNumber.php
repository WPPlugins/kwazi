<?php
/**
 * Phone numbers from imports, forms and the app to international format.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Phone numbers to international format.
 * ponytail: a small heuristic, not libphonenumber. Numbers with a trunk 0 in a known country get
 * the country code; anything unusual stays exactly as typed.
 */
final class PhoneNumber {

	/**
	 * Countries: ISO 3166-1 alpha-2 => [ country code, whether a national number starts with a trunk 0
	 * that falls away after the code ]. Italy keeps its 0; the US, Canada and others have none.
	 * ponytail: a fixed list of Europe and some other countries, not libphonenumber; add countries on request.
	 */
	public const COUNTRIES = array(
		'BE' => array( '32', true ),
		'NL' => array( '31', true ),
		'LU' => array( '352', false ),
		'FR' => array( '33', true ),
		'DE' => array( '49', true ),
		'AT' => array( '43', true ),
		'CH' => array( '41', true ),
		'GB' => array( '44', true ),
		'IE' => array( '353', true ),
		'ES' => array( '34', false ),
		'PT' => array( '351', false ),
		'IT' => array( '39', false ),
		'DK' => array( '45', false ),
		'SE' => array( '46', true ),
		'NO' => array( '47', false ),
		'FI' => array( '358', true ),
		'PL' => array( '48', false ),
		'CZ' => array( '420', false ),
		'SK' => array( '421', true ),
		'HU' => array( '36', false ),
		'GR' => array( '30', false ),
		'RO' => array( '40', true ),
		'BG' => array( '359', true ),
		'HR' => array( '385', true ),
		'SI' => array( '386', true ),
		'LT' => array( '370', false ),
		'LV' => array( '371', false ),
		'EE' => array( '372', false ),
		'CY' => array( '357', false ),
		'MT' => array( '356', false ),
		'IS' => array( '354', false ),
		'TR' => array( '90', true ),
		'US' => array( '1', false ),
		'CA' => array( '1', false ),
		'AU' => array( '61', true ),
		'NZ' => array( '64', true ),
		'ZA' => array( '27', true ),
		'MA' => array( '212', true ),
		'AE' => array( '971', true ),
		'IN' => array( '91', true ),
		'BR' => array( '55', true ),
		'MX' => array( '52', false ),
		'CN' => array( '86', true ),
		'JP' => array( '81', true ),
	);

	/**
	 * "0470 12 34 56" → "+32470123456" (BE). Text with letters is left alone.
	 *
	 * @param string $raw     Number as typed.
	 * @param string $country ISO 3166-1 alpha-2 code of the business (the default).
	 */
	public static function normalize( string $raw, string $country ): string {
		return self::convert( $raw, $country, false );
	}

	/**
	 * A number with the country its owner chose (forms, the app): every national number gets the code,
	 * a trunk 0 falls away where the country has one. A typed + or 00 always wins.
	 *
	 * @param string $raw     Number as typed.
	 * @param string $country ISO 3166-1 alpha-2 code; an unknown code leaves the number as typed.
	 */
	public static function with_country( string $raw, string $country ): string {
		return self::convert( $raw, $country, true );
	}

	/**
	 * Shared rules. Only a chosen country converts a national number without a trunk 0: the default
	 * country of the business must not make "612 34 56 78" Belgian by guessing.
	 *
	 * @param string $raw     Number as typed.
	 * @param string $country ISO code.
	 * @param bool   $chosen  Chosen for this number, or only the default of the business.
	 */
	private static function convert( string $raw, string $country, bool $chosen ): string {
		$raw = trim( $raw );
		if ( '' === $raw || 1 === preg_match( '#[^0-9+\s().\/-]#', $raw ) ) {
			return $raw;
		}
		$digits = (string) preg_replace( '/\D/', '', $raw );
		if ( str_starts_with( $raw, '+' ) ) {
			return '+' . $digits;
		}
		if ( str_starts_with( $digits, '00' ) ) {
			return '+' . substr( $digits, 2 );
		}
		$known = self::COUNTRIES[ strtoupper( $country ) ] ?? null;
		if ( null === $known || '' === $digits ) {
			return $raw;
		}
		[ $code, $trunk ] = $known;
		if ( $trunk && str_starts_with( $digits, '0' ) ) {
			return '+' . $code . substr( $digits, 1 );
		}
		return $chosen ? '+' . $code . $digits : $raw;
	}
}

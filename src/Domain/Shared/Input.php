<?php
/**
 * Normalises raw input. Every method throws \InvalidArgumentException with an error code as message.
 * Values are stored as typed and escaped on output; this only rejects what is never valid.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Input normalisation for services.
 */
final class Input {

	/**
	 * Single-line text: control characters removed, trimmed, length-checked.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Maximum length in characters.
	 *
	 * @throws \InvalidArgumentException Code invalid or too_long.
	 */
	public static function line( mixed $value, int $max ): string {
		$value = preg_replace( '/[\r\n\t]+/', ' ', self::string( $value ) ) ?? '';
		// Bidi controls can make a name or address look like something else (B89); a visitor never needs them.
		return self::text( preg_replace( '/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $value ) ?? $value, $max );
	}

	/**
	 * Multi-line text: keeps line breaks and tabs, drops other control characters.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Maximum length in characters.
	 *
	 * @throws \InvalidArgumentException Code invalid or too_long.
	 */
	public static function text( mixed $value, int $max ): string {
		$value = trim( (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', self::string( $value ) ) );
		if ( mb_strlen( $value ) > $max ) {
			throw new \InvalidArgumentException( 'too_long' );
		}
		return $value;
	}

	/**
	 * Email address, lowercased. Empty stays empty.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @throws \InvalidArgumentException Code invalid_email.
	 */
	public static function email( mixed $value ): string {
		$value = mb_strtolower( self::line( $value, 190 ) );
		// Quoted local parts and IP domains pass PHP's check, but WordPress cannot mail to them (B72).
		if ( '' !== $value && ( false === filter_var( $value, FILTER_VALIDATE_EMAIL ) || 1 === preg_match( '/["\[\]]/', $value ) ) ) {
			throw new \InvalidArgumentException( 'invalid_email' );
		}
		return $value;
	}

	/**
	 * Phone number as typed: digits, spaces and + ( ) . / - only, with at least three digits.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @throws \InvalidArgumentException Code invalid_phone.
	 */
	public static function phone( mixed $value ): string {
		$value = self::line( $value, 50 );
		if ( '' !== $value && ( 1 !== preg_match( '/^\+?[0-9 ().\/-]{3,}$/', $value ) || preg_match_all( '/\d/', $value ) < 3 ) ) {
			throw new \InvalidArgumentException( 'invalid_phone' );
		}
		return $value;
	}

	/**
	 * Web address. "example.com" becomes "https://example.com"; only http(s) is accepted.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Longest address (the column it goes into).
	 *
	 * @throws \InvalidArgumentException Code invalid_url, or too_long.
	 */
	public static function url( mixed $value, int $max = 2048 ): string {
		$value = self::line( $value, $max );
		if ( '' === $value ) {
			return '';
		}
		if ( 1 !== preg_match( '#^[a-z][a-z0-9+.-]*://#i', $value ) ) {
			$value = 'https://' . $value;
		}
		if ( false === filter_var( $value, FILTER_VALIDATE_URL ) || 1 !== preg_match( '#^https?://#i', $value ) ) {
			throw new \InvalidArgumentException( 'invalid_url' );
		}
		return $value;
	}

	/**
	 * Positive integer user id, or null for "nobody".
	 *
	 * @param mixed $value Raw value.
	 *
	 * @throws \InvalidArgumentException Code invalid.
	 */
	public static function user_id( mixed $value ): ?int {
		if ( null === $value || '' === $value ) {
			return null;
		}
		$id = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		if ( false === $id ) {
			throw new \InvalidArgumentException( 'invalid' );
		}
		return $id;
	}

	/**
	 * URL-safe slug: lowercase letters and digits joined by the separator.
	 *
	 * @param string $value     Raw value.
	 * @param string $separator - for tags, _ for field keys.
	 */
	public static function slug( string $value, string $separator = '-' ): string {
		$value = mb_strtolower( trim( $value ) );
		if ( '_' === $separator && function_exists( 'iconv' ) ) {
			// Field keys are ASCII so they work as CSV headers and JSON keys everywhere.
			$value = (string) iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $value );
		}
		$pattern = '_' === $separator ? '/[^a-z0-9]+/' : '/[^\p{L}\p{N}]+/u';
		return mb_substr( trim( (string) preg_replace( $pattern, $separator, $value ), $separator ), 0, 60 );
	}

	/**
	 * Scalar to string; anything else (arrays, objects) or invalid UTF-8 is refused.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @throws \InvalidArgumentException Code invalid.
	 */
	private static function string( mixed $value ): string {
		if ( null === $value ) {
			return '';
		}
		if ( ! is_scalar( $value ) || ! mb_check_encoding( (string) $value, 'UTF-8' ) ) {
			throw new \InvalidArgumentException( 'invalid' );
		}
		return (string) $value;
	}
}

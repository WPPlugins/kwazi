<?php
/**
 * Comparison key for organization names, so "Kwazi", "kwazi bv" and "Kwazi B.V." are one name.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Organization;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure name normalisation; no WordPress (B13).
 */
final class OrganizationName {

	/**
	 * Legal forms that do not make a name different (BE, NL, FR, DE, UK, US).
	 */
	private const LEGAL_FORMS = array( 'bv', 'bvba', 'nv', 'cv', 'cvba', 'vof', 'commv', 'vzw', 'srl', 'sprl', 'sa', 'scrl', 'asbl', 'snc', 'sas', 'sarl', 'eurl', 'gmbh', 'ag', 'kg', 'ug', 'ltd', 'limited', 'llc', 'inc', 'plc', 'corp' );

	private const ACCENTS = array(
		'à' => 'a',
		'á' => 'a',
		'â' => 'a',
		'ã' => 'a',
		'ä' => 'a',
		'å' => 'a',
		'æ' => 'ae',
		'ç' => 'c',
		'è' => 'e',
		'é' => 'e',
		'ê' => 'e',
		'ë' => 'e',
		'ì' => 'i',
		'í' => 'i',
		'î' => 'i',
		'ï' => 'i',
		'ñ' => 'n',
		'ò' => 'o',
		'ó' => 'o',
		'ô' => 'o',
		'õ' => 'o',
		'ö' => 'o',
		'ø' => 'o',
		'œ' => 'oe',
		'ù' => 'u',
		'ú' => 'u',
		'û' => 'u',
		'ü' => 'u',
		'ý' => 'y',
		'ÿ' => 'y',
		'ß' => 'ss',
		'č' => 'c',
		'š' => 's',
		'ž' => 'z',
		'ł' => 'l',
	);

	/**
	 * Lower case, no accents or punctuation, no legal form. Never empty for a non-empty name.
	 *
	 * @param string $name Name as typed.
	 */
	public static function key( string $name ): string {
		$lower = mb_strtolower( trim( $name ) );
		// Dots go without a space so "B.V." becomes "bv"; other punctuation separates words.
		$text  = str_replace( '.', '', strtr( $lower, self::ACCENTS ) );
		$words = preg_split( '/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		$words = false === $words ? array() : $words;
		$kept  = array_diff( $words, self::LEGAL_FORMS );
		$key   = implode( ' ', array() === $kept ? $words : $kept );
		return '' === $key ? $lower : $key;
	}
}

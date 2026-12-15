<?php
/**
 * UUIDv7: public identifiers that sort by creation time (B13); UUIDv4 where nothing may leak.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generates and validates UUIDs.
 */
final class Uuid {

	/**
	 * A new UUIDv7: 48-bit Unix time in milliseconds, then random bits.
	 */
	public static function v7(): string {
		$milliseconds = (int) floor( microtime( true ) * 1000 );
		$bytes        = substr( pack( 'J', $milliseconds ), 2, 6 ) . random_bytes( 10 );

		$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x70 );
		// Version 7.
		$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
		// RFC 4122 variant.

		return self::format( $bytes );
	}

	/**
	 * A new UUIDv4: only random bits, so it says nothing about when or where it was made (the
	 * install id of the usage statistics).
	 */
	public static function v4(): string {
		$bytes    = random_bytes( 16 );
		$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
		$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
		return self::format( $bytes );
	}

	/**
	 * 16 bytes as 8-4-4-4-12 hex.
	 *
	 * @param string $bytes Bytes.
	 */
	private static function format( string $bytes ): string {
		$hex = bin2hex( $bytes );
		return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-' . substr( $hex, 12, 4 ) . '-' . substr( $hex, 16, 4 ) . '-' . substr( $hex, 20, 12 );
	}
}

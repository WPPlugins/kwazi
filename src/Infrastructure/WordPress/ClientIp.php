<?php
/**
 * The visitor's IP address, only ever kept as a keyed hash.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REMOTE_ADDR, or the address a trusted proxy (a CDN such as Cloudflare) passes on.
 * A proxy header is only used when the site owner trusts it (option kwazi_trusted_ip_header):
 * anyone can send these headers to a site that is not behind that proxy.
 */
final class ClientIp {

	public const OPTION  = 'kwazi_trusted_ip_header';
	public const HEADERS = array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_TRUE_CLIENT_IP' );

	/**
	 * Keyed hash of the visitor's IP for this request.
	 */
	public static function hash(): string {
		return self::hash_of( self::address() );
	}

	/**
	 * Keyed hash of an IP address. An IPv6 address counts as its /64: one visitor easily has the
	 * whole block, so per-address limits would not hold.
	 *
	 * @param string $ip IP address.
	 */
	public static function hash_of( string $ip ): string {
		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$bytes = (string) inet_pton( $ip );
			// IPv4 written as IPv6 (::ffff:a.b.c.d) stays one address.
			if ( ! str_starts_with( $bytes, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
				$ip = (string) inet_ntop( substr( $bytes, 0, 8 ) . str_repeat( "\0", 8 ) );
			}
		}
		return hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
	}

	/**
	 * The visitor's address.
	 */
	private static function address(): string {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$header = (string) get_option( self::OPTION, '' );
		if ( in_array( $header, self::HEADERS, true ) && isset( $_SERVER[ $header ] ) ) {
			// The last address is the one the trusted proxy added; earlier ones come from the client.
			$parts     = explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) );
			$candidate = trim( (string) end( $parts ) );
			if ( false !== filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
				return $candidate;
			}
		}
		return $remote;
	}
}

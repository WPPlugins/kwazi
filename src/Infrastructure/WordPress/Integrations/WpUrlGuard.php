<?php
/**
 * SSRF protection for webhooks: https, port 443, no credentials in the address, and every
 * address of the host public. Checked when a webhook is saved and again before every send.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Integrations;

use Kwazi\Domain\Integration\UrlGuard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * URL guard with a replaceable resolver (tests never depend on real DNS).
 */
final class WpUrlGuard implements UrlGuard {

	/**
	 * Address ranges a webhook never goes to: private, loopback, link-local, carrier-grade NAT,
	 * documentation, benchmarking, multicast, reserved, and IPv6 forms that can hide an IPv4
	 * (Teredo, 6to4). IPv6 outside 2000::/3 is refused before this list.
	 */
	private const BLOCKED = array(
		'0.0.0.0/8',
		'10.0.0.0/8',
		'100.64.0.0/10',
		'127.0.0.0/8',
		'169.254.0.0/16',
		'172.16.0.0/12',
		'192.0.0.0/24',
		'192.0.2.0/24',
		'192.88.99.0/24',
		'192.168.0.0/16',
		'198.18.0.0/15',
		'198.51.100.0/24',
		'203.0.113.0/24',
		'224.0.0.0/4',
		'240.0.0.0/4',
		'::/128',
		'::1/128',
		'::ffff:0:0/96',
		'64:ff9b::/96',
		'100::/64',
		'2001::/32',
		'2001:db8::/32',
		'2002::/16',
		'fc00::/7',
		'fe80::/10',
		'ff00::/8',
	);

	/**
	 * Host → its addresses.
	 *
	 * @var callable(string): string[]
	 */
	private $resolver;

	/**
	 * Uses DNS (A and AAAA records) unless a resolver is given.
	 *
	 * @param callable(string): string[]|null $resolver Resolver.
	 */
	public function __construct( ?callable $resolver = null ) {
		$this->resolver = $resolver ?? array( self::class, 'resolve' );
	}

	/**
	 * Whether a webhook may go to this address.
	 *
	 * @param string $url Address.
	 */
	public function allowed( string $url ): bool {
		return null !== $this->address( $url );
	}

	/**
	 * The first address of the host when every address is public; the transport pins the request to
	 * it, so DNS cannot point the request elsewhere after this check (rebinding).
	 *
	 * @param string $url Address.
	 */
	public function address( string $url ): ?string {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || empty( $parts['host'] ) ) {
			return null;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) ) {
			return null;
		}
		$host = strtolower( trim( (string) $parts['host'], '[]' ) );
		// A trailing dot names the same host, but the pin (host:443:address) would not match it.
		if ( 'localhost' === $host || str_ends_with( $host, '.localhost' ) || str_ends_with( $host, '.' ) ) {
			return null;
		}
		$addresses = false !== filter_var( $host, FILTER_VALIDATE_IP ) ? array( $host ) : (array) ( $this->resolver )( $host );
		if ( array() === $addresses ) {
			return null;
		}
		foreach ( $addresses as $address ) {
			if ( ! self::is_public( (string) $address ) ) {
				return null;
			}
		}
		$first = (string) $addresses[0];
		return false !== filter_var( $first, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? '[' . $first . ']' : $first;
	}

	/**
	 * Whether an IP address is outside every blocked range.
	 *
	 * @param string $ip Address.
	 */
	private static function is_public( string $ip ): bool {
		$binary = false === filter_var( $ip, FILTER_VALIDATE_IP ) ? false : inet_pton( $ip );
		if ( false === $binary ) {
			return false;
		}
		// IPv6 only in global unicast (2000::/3): the rest is local, reserved or hides an IPv4 address.
		if ( 16 === strlen( $binary ) && 0x20 !== ( ord( $binary[0] ) & 0xe0 ) ) {
			return false;
		}
		foreach ( self::BLOCKED as $range ) {
			[ $subnet, $bits ] = explode( '/', $range );
			$net               = inet_pton( $subnet );
			if ( false === $net || strlen( $net ) !== strlen( $binary ) ) {
				continue;
			}
			$bytes = intdiv( (int) $bits, 8 );
			$rest  = (int) $bits % 8;
			if ( substr( $binary, 0, $bytes ) !== substr( $net, 0, $bytes ) ) {
				continue;
			}
			if ( 0 === $rest ) {
				return false;
			}
			$mask = ( 0xff << ( 8 - $rest ) ) & 0xff;
			if ( ( ord( $binary[ $bytes ] ) & $mask ) === ( ord( $net[ $bytes ] ) & $mask ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The A and AAAA addresses of a host.
	 *
	 * @param string $host Host.
	 * @return string[]
	 */
	public static function resolve( string $host ): array {
		$addresses = gethostbynamel( $host );
		$addresses = false === $addresses ? array() : $addresses;
		if ( function_exists( 'dns_get_record' ) ) {
			$records = @dns_get_record( $host, DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A host without IPv6 raises a warning; no record is a valid answer.
			foreach ( is_array( $records ) ? $records : array() as $record ) {
				if ( isset( $record['ipv6'] ) ) {
					$addresses[] = (string) $record['ipv6'];
				}
			}
		}
		return $addresses;
	}
}

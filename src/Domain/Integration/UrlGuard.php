<?php
/**
 * SSRF protection: may Kwazi send a request to this address?
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * URL guard port.
 */
interface UrlGuard {

	/**
	 * Whether the address is https on port 443 of a host whose every address is public.
	 *
	 * @param string $url Address.
	 */
	public function allowed( string $url ): bool;

	/**
	 * The checked address to connect to, so the request cannot be sent elsewhere after the check
	 * (DNS rebinding); null when the address is not allowed. IPv6 comes in brackets.
	 *
	 * @param string $url Address.
	 */
	public function address( string $url ): ?string;
}

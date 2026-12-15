<?php
/**
 * Sends one signed request.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTTP port.
 */
interface WebhookTransport {

	/**
	 * Posts a JSON body to exactly the checked address; never follows redirects.
	 *
	 * @param string                $url     Address.
	 * @param string                $address Checked IP address of its host (from UrlGuard::address).
	 * @param array<string, string> $headers Headers.
	 * @param string                $body    JSON.
	 * @return array{code: int|null, error: string, ms: int} Status (null without an answer), short plain-text reason of a failure, duration.
	 */
	public function post( string $url, string $address, array $headers, string $body ): array;
}

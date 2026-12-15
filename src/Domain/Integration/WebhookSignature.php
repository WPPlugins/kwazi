<?php
/**
 * The signature of a webhook (Fase 4b): X-Kwazi-Signature: t=<unix>,v1=<hex HMAC-SHA256 of
 * "<t>.<body>">. The time is signed too, so a receiver can refuse old (replayed) requests.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signing and verifying.
 */
final class WebhookSignature {

	/**
	 * How old a signature may be when verified, in seconds.
	 */
	public const TOLERANCE = 300;

	/**
	 * The header value.
	 *
	 * @param string $secret Secret of the webhook.
	 * @param int    $time   Unix time of sending.
	 * @param string $body   Request body.
	 */
	public static function header( string $secret, int $time, string $body ): string {
		return 't=' . $time . ',v1=' . hash_hmac( 'sha256', $time . '.' . $body, $secret );
	}

	/**
	 * What a receiver does (the docs show the same in PHP, Node and Python).
	 *
	 * @param string $secret Secret of the webhook.
	 * @param string $header X-Kwazi-Signature.
	 * @param string $body   Raw request body.
	 * @param int    $now    Unix time now.
	 */
	public static function verify( string $secret, string $header, string $body, int $now ): bool {
		if ( 1 !== preg_match( '/^t=(\d+),v1=([0-9a-f]{64})$/', $header, $match ) ) {
			return false;
		}
		$time = (int) $match[1];
		if ( abs( $now - $time ) > self::TOLERANCE ) {
			return false;
		}
		return hash_equals( self::header( $secret, $time, $body ), $header );
	}
}

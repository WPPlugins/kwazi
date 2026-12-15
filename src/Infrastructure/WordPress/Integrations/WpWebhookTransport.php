<?php
/**
 * Sends a webhook with the WordPress HTTP API: 5 s timeout, no redirects, unsafe URLs refused, and
 * cURL pinned to the address the guard checked (CURLOPT_RESOLVE), so DNS cannot send the request
 * elsewhere after the check. Without cURL nothing is sent (fail closed).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Integrations;

use Kwazi\Domain\Integration\WebhookTransport;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTTP transport.
 */
final class WpWebhookTransport implements WebhookTransport {

	/**
	 * Pins requests that carry kwazi_pin.
	 */
	public static function register(): void {
		add_action( 'http_api_curl', array( self::class, 'pin' ), 10, 2 );
	}

	/**
	 * Connects cURL to the checked address of the host (http_api_curl).
	 *
	 * @param mixed                $handle cURL handle.
	 * @param array<string, mixed> $args   Request arguments.
	 */
	public static function pin( $handle, array $args ): void {
		if ( isset( $args['kwazi_pin'] ) && is_string( $args['kwazi_pin'] ) && '' !== $args['kwazi_pin'] ) {
			curl_setopt( $handle, CURLOPT_RESOLVE, array( $args['kwazi_pin'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- The WordPress HTTP API has no option to pin an address; this is its documented cURL hook.
		}
	}

	/**
	 * Posts the body; the error is plain text from the receiver or the HTTP client (200 characters).
	 *
	 * @param string                $url     Address.
	 * @param string                $address Checked IP address of its host.
	 * @param array<string, string> $headers Headers.
	 * @param string                $body    JSON.
	 * @return array{code: int|null, error: string, ms: int}
	 */
	public function post( string $url, string $address, array $headers, string $body ): array {
		if ( ! self::can_pin() ) {
			return array(
				'code'  => null,
				'error' => __( 'Not sent: this server needs cURL to send webhooks safely.', 'kwazi' ),
				'ms'    => 0,
			);
		}
		if ( self::through_proxy( $url, new \WP_HTTP_Proxy() ) ) {
			return array(
				'code'  => null,
				'error' => __( 'Not sent: this site sends web requests through a proxy, so Kwazi cannot check where the webhook ends up. Add the host to WP_PROXY_BYPASS_HOSTS to send it directly.', 'kwazi' ),
				'ms'    => 0,
			);
		}
		$host     = strtolower( trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '[]' ) );
		$start    = microtime( true );
		$response = wp_remote_post(
			$url,
			array(
				'kwazi_pin'           => $host . ':443:' . $address,
				'timeout'             => 5,
				'redirection'         => 0,
				'reject_unsafe_urls'  => true,
				// Only the start of an answer is kept: a huge (or compressed) one must not fill the memory.
				'limit_response_size' => 4096,
				'user-agent'          => 'Kwazi/' . KWAZI_VERSION,
				'headers'             => $headers,
				'body'                => $body,
			)
		);
		$ms       = (int) round( ( microtime( true ) - $start ) * 1000 );
		if ( is_wp_error( $response ) ) {
			return array(
				'code'  => null,
				'error' => self::plain( $response->get_error_message() ),
				'ms'    => $ms,
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		return array(
			'code'  => $code,
			'error' => $code >= 200 && $code < 300 ? '' : self::plain( wp_remote_retrieve_body( $response ) ),
			'ms'    => $ms,
		);
	}

	/**
	 * Whether WordPress would send this request through its proxy (WP_PROXY_HOST). The proxy looks
	 * the host up itself, so the pin to the checked address cannot hold: then nothing is sent.
	 *
	 * @param string         $url   Address.
	 * @param \WP_HTTP_Proxy $proxy Proxy settings of the site.
	 */
	public static function through_proxy( string $url, \WP_HTTP_Proxy $proxy ): bool {
		return $proxy->is_enabled() && $proxy->send_through_proxy( $url );
	}

	/**
	 * Whether WordPress sends with cURL (it prefers cURL whenever it works), so the pin applies.
	 */
	public static function can_pin(): bool {
		if ( ! function_exists( 'curl_init' ) || ! defined( 'CURLOPT_RESOLVE' ) ) {
			return false;
		}
		return ! class_exists( '\WpOrg\Requests\Transport\Curl' ) || \WpOrg\Requests\Transport\Curl::test( array( 'ssl' => true ) );
	}

	/**
	 * One line of plain text, at most 200 characters.
	 *
	 * @param string $text Text.
	 */
	private static function plain( string $text ): string {
		// A space before every tag keeps the text of separate elements apart (<title>A</title><h1>B</h1>).
		return mb_substr( trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( str_replace( '<', ' <', $text ) ) ) ), 0, 200 );
	}
}

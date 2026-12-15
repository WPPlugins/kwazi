<?php
/**
 * Sends to Kwazi's statistics service on kwazi.eu (Fase 6e, docs/specs/kwazi-hub.md), only what the
 * site owner agreed to. Requests carry nothing that points to the site: not even WordPress' default
 * user agent, which holds the site address.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Telemetry;

use Kwazi\Domain\Telemetry\TelemetryChannel;
use Kwazi\Infrastructure\WordPress\Maintenance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTTP channel and the weekly cron event.
 */
final class WpTelemetryChannel implements TelemetryChannel {

	/**
	 * Address of Kwazi's statistics service (https); the client adds /v1/<kind>.
	 */
	public const ENDPOINT = 'https://kwazi.eu/wp-json/kwazi-hub';

	/**
	 * Whether there is an address.
	 */
	public function live(): bool {
		return '' !== $this->endpoint();
	}

	/**
	 * Sends a message.
	 *
	 * @param string               $kind Kind.
	 * @param array<string, mixed> $body Body.
	 */
	public function send( string $kind, array $body ): bool {
		return null !== $this->request( $kind, $body );
	}

	/**
	 * Sends a message and returns the answer.
	 *
	 * @param string               $kind Kind.
	 * @param array<string, mixed> $body Body.
	 * @return array<mixed>|null
	 */
	public function request( string $kind, array $body ): ?array {
		$endpoint = $this->endpoint();
		if ( '' === $endpoint ) {
			return null;
		}
		$response = wp_remote_post(
			$endpoint . '/v1/' . rawurlencode( $kind ),
			array(
				'body'                => (string) wp_json_encode( $body ),
				'headers'             => array( 'Content-Type' => 'application/json' ),
				'timeout'             => 5,
				'redirection'         => 0,
				'reject_unsafe_urls'  => true,
				'user-agent'          => 'Kwazi/' . KWAZI_VERSION,
				'cookies'             => array(),
				// An answer is a ticket number at most; never read more.
				'limit_response_size' => 4096,
			)
		);
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( is_wp_error( $response ) || $code < 200 || $code >= 300 ) {
			return null;
		}
		$answer = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $answer ) ? $answer : array();
	}

	/**
	 * Turns the weekly event on or off.
	 *
	 * @param bool $on On.
	 */
	public function weekly( bool $on ): void {
		if ( ! $on ) {
			wp_clear_scheduled_hook( Maintenance::TELEMETRY );
		} elseif ( ! wp_next_scheduled( Maintenance::TELEMETRY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', Maintenance::TELEMETRY );
		}
	}

	/**
	 * The address: the constant, or a filter for tests and staging; only https without a trailing slash.
	 */
	private function endpoint(): string {
		$url = (string) apply_filters( 'kwazi_telemetry_endpoint', self::ENDPOINT );
		// The request itself refuses local and private addresses (reject_unsafe_urls).
		return str_starts_with( $url, 'https://' ) && false !== filter_var( $url, FILTER_VALIDATE_URL ) ? rtrim( $url, '/' ) : '';
	}
}

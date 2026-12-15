<?php
/**
 * Port: the way to Kwazi's statistics service. Without an address nothing goes.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Telemetry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Outgoing channel port.
 */
interface TelemetryChannel {

	/**
	 * Whether Kwazi's service has an address (until it exists, nothing is sent).
	 */
	public function live(): bool;

	/**
	 * Sends a message of a kind (stats, forget, profile, forget-profile, feedback).
	 *
	 * @param string               $kind Kind, part of the address.
	 * @param array<string, mixed> $body Body, sent as JSON exactly like this.
	 * @return bool Accepted.
	 */
	public function send( string $kind, array $body ): bool;

	/**
	 * Sends a message and returns the answer (support: the ticket number).
	 *
	 * @param string               $kind Kind, part of the address.
	 * @param array<string, mixed> $body Body, sent as JSON exactly like this.
	 * @return array<mixed>|null The answer as JSON ([] when it is not JSON); null when not accepted.
	 */
	public function request( string $kind, array $body ): ?array;

	/**
	 * Turns the weekly run on or off.
	 *
	 * @param bool $on On.
	 */
	public function weekly( bool $on ): void;
}

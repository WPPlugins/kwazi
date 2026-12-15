<?php
/**
 * Port: what the site owner agreed to share with Kwazi.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Telemetry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Consent storage port.
 */
interface TelemetryStore {

	/**
	 * The stored consent.
	 *
	 * @return array{stats: bool, profile: bool, profile_data: array<string, string>, install_id: string|null, last_sent: string|null}
	 */
	public function settings(): array;

	/**
	 * Saves the consent.
	 *
	 * @param array{stats: bool, profile: bool, profile_data: array<string, string>, install_id: string|null, last_sent: string|null} $settings Settings.
	 */
	public function save( array $settings ): void;
}

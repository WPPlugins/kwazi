<?php
/**
 * Consent to share with Kwazi, in an option (only read by the settings and the weekly run, so not
 * autoloaded).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Telemetry;

use Kwazi\Domain\Telemetry\TelemetryStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Consent store on an option.
 */
final class WpTelemetry implements TelemetryStore {

	public const OPTION = 'kwazi_telemetry';

	/**
	 * The stored consent.
	 *
	 * @return array{stats: bool, profile: bool, profile_data: array<string, string>, install_id: string|null, last_sent: string|null}
	 */
	public function settings(): array {
		$stored = (array) get_option( self::OPTION, array() );
		return array(
			'stats'        => true === ( $stored['stats'] ?? false ),
			'profile'      => true === ( $stored['profile'] ?? false ),
			'profile_data' => array_filter( (array) ( $stored['profile_data'] ?? array() ), 'is_string' ),
			'install_id'   => is_string( $stored['install_id'] ?? null ) ? $stored['install_id'] : null,
			'last_sent'    => is_string( $stored['last_sent'] ?? null ) ? $stored['last_sent'] : null,
		);
	}

	/**
	 * Saves the consent.
	 *
	 * @param array{stats: bool, profile: bool, profile_data: array<string, string>, install_id: string|null, last_sent: string|null} $settings Settings.
	 */
	public function save( array $settings ): void {
		update_option( self::OPTION, $settings, false );
	}
}

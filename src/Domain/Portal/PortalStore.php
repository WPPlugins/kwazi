<?php
/**
 * Storage of the portal settings.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Portal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Port for the portal settings.
 */
interface PortalStore {

	/**
	 * Settings with the defaults for anything missing.
	 *
	 * @return array{path: string, staff_out: bool, require_2fa: bool, idle_hours: int, logo_id: int|null, powered_by: bool, booking_page: bool, host: string, host_reachable: bool, host_https: bool, host_checked_at: string|null}
	 */
	public function settings(): array;

	/**
	 * Saves the settings.
	 *
	 * @param array{path: string, staff_out: bool, require_2fa: bool, idle_hours: int, logo_id: int|null, powered_by: bool, booking_page: bool, host: string, host_reachable: bool, host_https: bool, host_checked_at: string|null} $settings Settings.
	 */
	public function save( array $settings ): void;
}

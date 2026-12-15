<?php
/**
 * Port: where the booking settings and the details of the business are kept.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings storage.
 */
interface BookingSettingsStore {

	/**
	 * Stored booking settings, as saved (may be anything; BookingSettings::from cleans it up).
	 */
	public function booking(): mixed;

	/**
	 * Stored business details, as saved.
	 */
	public function business(): mixed;

	/**
	 * Saves the booking settings.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	public function save_booking( array $settings ): void;

	/**
	 * Saves the business details.
	 *
	 * @param array<string, string> $business name, address, phone, email.
	 */
	public function save_business( array $business ): void;

	/**
	 * Name of the site, the default name of the business.
	 */
	public function site_name(): string;
}

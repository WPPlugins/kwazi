<?php
/**
 * Booking settings and business details in WordPress options.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Booking\BookingSettingsStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Options kwazi_booking and kwazi_business (V5: the business details move to Settings → General in
 * Fase 6, same option).
 */
final class WpBookingSettingsStore implements BookingSettingsStore {

	/**
	 * Stored booking settings.
	 */
	public function booking(): mixed {
		return get_option( 'kwazi_booking' );
	}

	/**
	 * Stored business details.
	 */
	public function business(): mixed {
		return get_option( 'kwazi_business' );
	}

	/**
	 * Saves the booking settings.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	public function save_booking( array $settings ): void {
		update_option( 'kwazi_booking', $settings );
	}

	/**
	 * Saves the business details.
	 *
	 * @param array<string, string> $business name, address, phone, email.
	 */
	public function save_business( array $business ): void {
		update_option( 'kwazi_business', $business );
	}

	/**
	 * Name of the site.
	 */
	public function site_name(): string {
		return wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}
}

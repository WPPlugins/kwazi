<?php
/**
 * Port: the facts the usage statistics are made of. Raw numbers here; the service turns them into
 * ranges, so nothing exact leaves the site.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Telemetry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Usage facts port.
 */
interface UsageStats {

	/**
	 * Versions and setup.
	 *
	 * @return array<string, string|bool> Versions of Kwazi, WordPress, PHP and the database, the locale, and multisite (yes/no).
	 */
	public function environment(): array;

	/**
	 * Ids of the apps that are on, and of the add-on apps.
	 *
	 * @return array{apps: string[], addons: string[]}
	 */
	public function apps(): array;

	/**
	 * How many: contacts, organizations, forms, bookings (online, last 30 days), staff.
	 *
	 * @return array{contacts: int, organizations: int, forms: int, bookings: int, staff: int}
	 */
	public function counts(): array;

	/**
	 * Which features are in use: custom_fields, webhooks, abilities (last 30 days), portal_host.
	 *
	 * @return array{custom_fields: bool, webhooks: bool, abilities: bool, portal_host: bool}
	 */
	public function features(): array;

	/**
	 * Suggestions for the company profile: company, website, name, email.
	 *
	 * @param int $user_id The user filling it in.
	 * @return array{company: string, website: string, name: string, email: string}
	 */
	public function profile_defaults( int $user_id ): array;
}

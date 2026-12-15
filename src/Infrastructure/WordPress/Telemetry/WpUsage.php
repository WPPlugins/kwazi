<?php
/**
 * The facts for the usage statistics, from WordPress and Kwazi's tables: a handful of counts.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Telemetry;

use Kwazi\Domain\Telemetry\UsageStats;
use Kwazi\Infrastructure\WordPress\Persistence\WpFormRepository;
use Kwazi\Infrastructure\WordPress\Portal\Portal;
use Kwazi\Infrastructure\WordPress\Team;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Usage facts.
 */
final class WpUsage implements UsageStats {

	private const BUILT_IN = array( 'contacts', 'forms', 'booking' );

	/**
	 * Versions and setup.
	 *
	 * @return array<string, string|bool> Versions of Kwazi, WordPress, PHP and the database, the locale, and multisite (yes/no).
	 */
	public function environment(): array {
		global $wpdb;
		$server = (string) $wpdb->db_server_info();
		return array(
			'kwazi'     => KWAZI_VERSION,
			'wordpress' => (string) get_bloginfo( 'version' ),
			'php'       => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
			// Kind and major.minor only, e.g. "MariaDB 10.11" or "MySQL 8.0".
			'database'  => ( str_contains( strtolower( $server ), 'mariadb' ) ? 'MariaDB ' : 'MySQL ' ) . implode( '.', array_slice( explode( '.', (string) $wpdb->db_version() ), 0, 2 ) ),
			'locale'    => get_locale(),
			'multisite' => is_multisite(),
		);
	}

	/**
	 * Apps that are on, and add-on apps.
	 *
	 * @return array{apps: string[], addons: string[]}
	 */
	public function apps(): array {
		$on = array();
		foreach ( array_keys( Plugin::apps()->all() ) as $id ) {
			if ( Plugin::apps()->is_enabled( $id ) ) {
				$on[] = (string) $id;
			}
		}
		return array(
			'apps'   => $on,
			'addons' => array_values( array_diff( array_map( 'strval', array_keys( Plugin::apps()->all() ) ), self::BUILT_IN ) ),
		);
	}

	/**
	 * Counts.
	 *
	 * @return array{contacts: int, organizations: int, forms: int, bookings: int, staff: int}
	 */
	public function counts(): array {
		global $wpdb;
		$p     = $wpdb->prefix . 'kwazi_';
		$since = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Counts of Kwazi's own tables, once a week.
		return array(
			'contacts'      => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE deleted_at IS NULL', $p . 'contacts' ) ),
			'organizations' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE deleted_at IS NULL', $p . 'organizations' ) ),
			'forms'         => (int) ( wp_count_posts( WpFormRepository::POST_TYPE )->publish ?? 0 ),
			'bookings'      => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE source = 'booking' AND created_at >= %s", $p . 'appointments', $since ) ),
			'staff'         => count( Team::members() ),
		);
		// phpcs:enable
	}

	/**
	 * Features in use.
	 *
	 * @return array{custom_fields: bool, webhooks: bool, abilities: bool, portal_host: bool}
	 */
	public function features(): array {
		global $wpdb;
		$p     = $wpdb->prefix . 'kwazi_';
		$since = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Yes/no checks on Kwazi's own tables, once a week.
		return array(
			'custom_fields' => null !== $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE archived_at IS NULL LIMIT 1', $p . 'fields' ) ),
			'webhooks'      => null !== $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE active = 1 LIMIT 1', $p . 'webhooks' ) ),
			'abilities'     => null !== $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE channel = 'ability' AND created_at >= %s LIMIT 1", $p . 'audit_log', $since ) ),
			'portal_host'   => null !== Portal::host(),
		);
		// phpcs:enable
	}

	/**
	 * Suggestions for the company profile.
	 *
	 * @param int $user_id User.
	 * @return array{company: string, website: string, name: string, email: string}
	 */
	public function profile_defaults( int $user_id ): array {
		$user = get_userdata( $user_id );
		return array(
			'company' => Plugin::services()->booking_setup()->business()['name'],
			'website' => home_url(),
			'name'    => $user ? (string) $user->display_name : '',
			'email'   => $user ? (string) $user->user_email : '',
		);
	}
}

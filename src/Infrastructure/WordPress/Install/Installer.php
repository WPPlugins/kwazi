<?php
/**
 * Activation, upgrades and deactivation.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Install;

use Kwazi\Infrastructure\WordPress\ClientIp;
use Kwazi\Infrastructure\WordPress\HashKey;
use Kwazi\Infrastructure\WordPress\Maintenance;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activation, upgrade and deactivation entry points.
 */
final class Installer {

	/**
	 * Runs on activation and after an upgrade.
	 */
	public static function activate(): void {
		$from = (string) get_option( Schema::VERSION_OPTION, '0' );
		Schema::install( $from );
		Capabilities::install( $from );
		HashKey::get();
		// Read on every admin screen and public form: existing and autoloaded, they cost no query.
		add_option( Plugin::DISABLED_APPS_OPTION, array(), '', true );
		add_option( ClientIp::OPTION, '', '', true );
	}

	/**
	 * Runs on every load; only does work after a plugin update raised the schema version.
	 */
	public static function maybe_upgrade(): void {
		if ( version_compare( (string) get_option( Schema::VERSION_OPTION, '0' ), Schema::VERSION, '<' ) ) {
			self::activate();
		}
	}

	/**
	 * Deactivating never touches data, only stops the cron. Removing data is uninstall.php's job, and only on opt-in.
	 */
	public static function deactivate(): void {
		Maintenance::unschedule();
		// WordPress writes the rules again on the next request, without the portal route.
		delete_option( 'rewrite_rules' );
		delete_option( 'kwazi_rewrites' );
	}
}

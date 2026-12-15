<?php
/**
 * Plugin Name:       Kwazi
 * Plugin URI:        https://kwazi.eu
 * Description:       CRM, forms and online booking for your WordPress site. Every action is also available to AI assistants and through an open API.
 * Version:           1.0.16
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * Author:            Kwazi
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kwazi
 *
 * @package Kwazi
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KWAZI_VERSION', '1.0.16' );
define( 'KWAZI_FILE', __FILE__ );
define( 'KWAZI_DIR', __DIR__ );

/*
 * PSR-4 autoloader for the Kwazi\ namespace. No Composer at runtime (B3).
 */
spl_autoload_register(
	static function ( string $class_name ): void {
		if ( ! str_starts_with( $class_name, 'Kwazi\\' ) || str_starts_with( $class_name, 'Kwazi\\Tests\\' ) ) {
			return;
		}
		$file = KWAZI_DIR . '/src/' . str_replace( '\\', '/', substr( $class_name, 6 ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( Kwazi\Infrastructure\WordPress\Install\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Kwazi\Infrastructure\WordPress\Install\Installer::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( Kwazi\Plugin::class, 'boot' ) );

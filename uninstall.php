<?php
/**
 * Removes Kwazi data, but only when the site owner opted in (Settings → Privacy & data).
 * By default everything stays, so a reinstall picks up where it left off. On a network every site
 * is cleaned by its own choice (security pass 2026-10-16).
 *
 * @package Kwazi
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// WordPress does not load the plugin to uninstall it (no autoloader): require every class used here.
require_once __DIR__ . '/src/Domain/Shared/Capability.php';
require_once __DIR__ . '/src/Infrastructure/WordPress/Install/Schema.php';
require_once __DIR__ . '/src/Infrastructure/WordPress/Install/Capabilities.php';

/**
 * Cleans the current site. Caches and scheduled events always go; data only after the opt-in.
 *
 * @return bool Whether the site's data went.
 */
function kwazi_uninstall_site(): bool {
	global $wpdb;
	// Deactivation already cleared the recurring events; this also catches pending import batches.
	delete_transient( 'kwazi_form_usages_v2' );
	delete_transient( 'kwazi_booking_usages_v1' );
	foreach ( (array) _get_cron_array() as $kwazi_events ) {
		foreach ( array_keys( (array) $kwazi_events ) as $kwazi_hook ) {
			if ( str_starts_with( (string) $kwazi_hook, 'kwazi_' ) ) {
				wp_unschedule_hook( $kwazi_hook );
			}
		}
	}
	if ( ! get_option( 'kwazi_delete_data_on_uninstall' ) ) {
		return false;
	}

	Kwazi\Infrastructure\WordPress\Install\Schema::drop();
	Kwazi\Infrastructure\WordPress\Install\Capabilities::remove();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Uninstall only: find everything Kwazi stored by its prefix.
	// Forms (post type kwazi_form) with their meta and revisions, in every status.
	foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'kwazi_form' ) ) as $kwazi_id ) {
		wp_delete_post( (int) $kwazi_id, true );
	}
	// Every option and transient (settings, keys, rate limits, locks), also ones added in later versions.
	foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", 'kwazi\_%', '\_transient\_kwazi\_%', '\_transient\_timeout\_kwazi\_%' ) ) as $kwazi_option ) {
		delete_option( $kwazi_option );
	}
	// phpcs:enable
	return true;
}

if ( is_multisite() ) {
	$kwazi_all = true;
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $kwazi_site ) {
		switch_to_blog( (int) $kwazi_site );
		$kwazi_all = kwazi_uninstall_site() && $kwazi_all;
		restore_current_blog();
	}
} else {
	$kwazi_all = kwazi_uninstall_site();
}

// User meta such as meeting links of staff members is shared by the network: only when every site opted in.
if ( $kwazi_all ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Uninstall only: find user meta by its prefix.
	foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", 'kwazi\_%' ) ) as $kwazi_key ) {
		delete_metadata( 'user', 0, $kwazi_key, '', true );
	}
}

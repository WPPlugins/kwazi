<?php
/**
 * Which apps are off, in an option (autoloaded: read on every request).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\App\AppStore;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * App store on an option.
 */
final class WpApps implements AppStore {

	/**
	 * Ids of the apps that are off.
	 *
	 * @return string[]
	 */
	public function disabled(): array {
		return array_values( array_filter( (array) get_option( Plugin::DISABLED_APPS_OPTION, array() ), 'is_string' ) );
	}

	/**
	 * Saves the apps that are off; the rest of this request sees the change too.
	 *
	 * @param string[] $ids App ids.
	 */
	public function save_disabled( array $ids ): void {
		update_option( Plugin::DISABLED_APPS_OPTION, array_values( $ids ), true );
		Plugin::reset_apps();
	}
}

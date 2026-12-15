<?php
/**
 * The uninstall choice, in the option uninstall.php reads.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Privacy\PrivacySettingsStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy settings on an option.
 */
final class WpPrivacySettings implements PrivacySettingsStore {

	public const OPTION = 'kwazi_delete_data_on_uninstall';

	/**
	 * Whether deleting the plugin deletes the data too.
	 */
	public function delete_on_uninstall(): bool {
		return (bool) get_option( self::OPTION, false );
	}

	/**
	 * Saves the choice; only read when the plugin is deleted, so not autoloaded.
	 *
	 * @param bool $delete Delete.
	 */
	public function save_delete_on_uninstall( bool $delete ): void {
		update_option( self::OPTION, $delete, false );
	}
}

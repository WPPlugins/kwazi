<?php
/**
 * Port: the choice to delete Kwazi's data when the plugin is deleted.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Privacy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy settings port.
 */
interface PrivacySettingsStore {

	/**
	 * Whether deleting the plugin deletes the data too.
	 */
	public function delete_on_uninstall(): bool;

	/**
	 * Saves that choice.
	 *
	 * @param bool $delete Delete.
	 */
	public function save_delete_on_uninstall( bool $delete ): void;
}

<?php
/**
 * The state of the setup guide, in an option (read on every Kwazi screen, so autoloaded).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Setup\SetupStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Setup state on an option.
 */
final class WpSetup implements SetupStore {

	public const OPTION = 'kwazi_setup';

	/**
	 * The state.
	 *
	 * @return array{done: bool, dismissed: bool}
	 */
	public function state(): array {
		$stored = (array) get_option( self::OPTION, array() );
		return array(
			'done'      => ! empty( $stored['done'] ),
			'dismissed' => ! empty( $stored['dismissed'] ),
		);
	}

	/**
	 * Saves the state.
	 *
	 * @param array{done: bool, dismissed: bool} $state State.
	 */
	public function save( array $state ): void {
		update_option( self::OPTION, $state, true );
	}
}

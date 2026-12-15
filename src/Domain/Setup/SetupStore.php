<?php
/**
 * Port: the state of the setup guide.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Setup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Setup state port.
 */
interface SetupStore {

	/**
	 * The state.
	 *
	 * @return array{done: bool, dismissed: bool}
	 */
	public function state(): array;

	/**
	 * Saves the state.
	 *
	 * @param array{done: bool, dismissed: bool} $state State.
	 */
	public function save( array $state ): void;
}

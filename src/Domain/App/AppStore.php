<?php
/**
 * Port: which apps are switched off.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\App;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * App storage port.
 */
interface AppStore {

	/**
	 * Ids of the apps that are off.
	 *
	 * @return string[]
	 */
	public function disabled(): array;

	/**
	 * Saves the apps that are off.
	 *
	 * @param string[] $ids App ids.
	 */
	public function save_disabled( array $ids ): void;
}

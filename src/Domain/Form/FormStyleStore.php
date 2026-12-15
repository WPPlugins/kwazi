<?php
/**
 * Port: where the site style of forms is kept.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Form;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Style storage.
 */
interface FormStyleStore {

	/**
	 * The stored site style, as saved (may be anything; FormStyleService cleans it up).
	 */
	public function get(): mixed;

	/**
	 * Saves the site style.
	 *
	 * @param array<string, int|string> $style Clean style.
	 */
	public function save( array $style ): void;
}

<?php
/**
 * The site style of forms in the option kwazi_form_style.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Form\FormStyleStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress implementation of the FormStyleStore port.
 */
final class WpFormStyleStore implements FormStyleStore {

	/**
	 * Stored site style.
	 */
	public function get(): mixed {
		return get_option( 'kwazi_form_style' );
	}

	/**
	 * Saves the site style.
	 *
	 * @param array<string, int|string> $style Clean style.
	 */
	public function save( array $style ): void {
		update_option( 'kwazi_form_style', $style );
	}
}

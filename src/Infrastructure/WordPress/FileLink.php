<?php
/**
 * A file Kwazi puts on a page to save (the client's own copy, an appointment for the calendar): its
 * content in a data attribute and a small script that saves it. Never echoed as a response (wp.org
 * review round 3), and a data: link would not survive wp_kses.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * File links.
 */
final class FileLink {

	public const SCRIPT = 'kwazi-file-link';

	/**
	 * The link. HTML is escaped here.
	 *
	 * @param string $body  File content.
	 * @param string $type  MIME type.
	 * @param string $name  File name.
	 * @param string $label Link text.
	 * @param string $class CSS classes.
	 * @param bool   $auto  Saved at once (right after the person asked for it).
	 */
	public static function html( string $body, string $type, string $name, string $label, string $class, bool $auto = false ): string {
		wp_enqueue_script( self::SCRIPT );
		return '<a class="' . esc_attr( $class ) . '" href="#" data-kwazi-file="' . esc_attr( base64_encode( $body ) ) . '" data-kwazi-type="' . esc_attr( $type ) . '" data-kwazi-name="' . esc_attr( $name ) . '"' // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- File content for the script, not obfuscation.
			. ( $auto ? ' data-kwazi-auto="1"' : '' ) . '>' . esc_html( $label ) . '</a>';
	}
}

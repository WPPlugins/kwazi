<?php
/**
 * Icons of the submit button (V10), drawn from assets/public/icons.json (made by npm run icons from
 * Lucide, ISC). Only a whitelist of SVG elements and attributes, every value escaped; decorative,
 * so hidden from screen readers.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Icon drawings.
 */
final class Icons {

	private const TAGS = array( 'path', 'circle', 'rect', 'line', 'polyline', 'polygon', 'ellipse' );

	private const ATTRIBUTES = array( 'd', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'width', 'height', 'points' );

	/**
	 * Drawings by icon name, read once.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $icons = null;

	/**
	 * Inline SVG of an icon, or '' for an unknown name.
	 *
	 * @param string $name Icon name (FormStyle::ICONS).
	 */
	public static function svg( string $name ): string {
		$elements = self::all()[ $name ] ?? null;
		if ( ! is_array( $elements ) ) {
			return '';
		}
		$body = '';
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) || ! in_array( $element[0] ?? '', self::TAGS, true ) || ! is_array( $element[1] ?? null ) ) {
				continue;
			}
			$body .= '<' . $element[0];
			foreach ( $element[1] as $key => $value ) {
				if ( in_array( $key, self::ATTRIBUTES, true ) && is_string( $value ) ) {
					$body .= ' ' . $key . '="' . esc_attr( $value ) . '"';
				}
			}
			$body .= '/>';
		}
		return '<svg class="kwazi-icon" aria-hidden="true" focusable="false" width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $body . '</svg>';
	}

	/**
	 * All drawings.
	 *
	 * @return array<string, mixed>
	 */
	private static function all(): array {
		if ( null === self::$icons ) {
			$json        = file_get_contents( dirname( KWAZI_FILE ) . '/assets/public/icons.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the plugin itself.
			$data        = false === $json ? null : json_decode( $json, true );
			self::$icons = is_array( $data ) ? $data : array();
		}
		return self::$icons;
	}
}

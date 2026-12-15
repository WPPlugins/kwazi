<?php
/**
 * The fonts the theme offers (theme.json and the Font Library), to choose for forms (V11). A form
 * only refers to them by slug (var(--wp--preset--font-family--<slug>)); the theme loads them.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Theme fonts.
 */
final class ThemeFonts {

	/**
	 * Fonts of the theme and of the Font Library, each once, as slug and plain-text name.
	 *
	 * @return array<int, array{slug: string, name: string}>
	 */
	public static function all(): array {
		$families = wp_get_global_settings( array( 'typography', 'fontFamilies' ) );
		$out      = array();
		foreach ( is_array( $families ) ? $families : array() as $origin ) {
			foreach ( is_array( $origin ) ? $origin : array() as $family ) {
				$slug = is_array( $family ) && is_string( $family['slug'] ?? null ) ? $family['slug'] : '';
				if ( 1 !== preg_match( '/^[a-z0-9-]{1,60}$/', $slug ) || isset( $out[ $slug ] ) ) {
					continue;
				}
				$name         = wp_strip_all_tags( is_string( $family['name'] ?? null ) ? $family['name'] : $slug );
				$out[ $slug ] = array(
					'slug' => $slug,
					'name' => '' === $name ? $slug : $name,
				);
			}
		}
		return array_values( $out );
	}
}

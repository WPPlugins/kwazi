<?php
/**
 * Escaping for Kwazi's own pages outside wp-admin (staff portal, booking page, manage an
 * appointment, subscription, invitation, form preview): the content is printed through wp_kses()
 * with exactly the HTML these pages use (wp.org review 2026-10-25: escape late, also built HTML).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Allowed HTML of Kwazi's pages.
 */
final class PageHtml {

	/**
	 * Prints page content, escaped for HTML with the tags and attributes below.
	 *
	 * @param string $html Content built by Kwazi.
	 */
	public static function print( string $html ): void {
		echo wp_kses( $html, self::allowed() );
	}

	/**
	 * Post HTML plus forms, fields and the icons of the submit button; every tag may have class, id,
	 * style, role, hidden, data-* and the aria attributes these pages use.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed(): array {
		$field = array(
			'name'          => true,
			'value'         => true,
			'type'          => true,
			'required'      => true,
			'disabled'      => true,
			'readonly'      => true,
			'placeholder'   => true,
			'autocomplete'  => true,
			'tabindex'      => true,
			'checked'       => true,
			'selected'      => true,
			'multiple'      => true,
			'min'           => true,
			'max'           => true,
			'step'          => true,
			'minlength'     => true,
			'maxlength'     => true,
			'pattern'       => true,
			'inputmode'     => true,
			'rows'          => true,
			'for'           => true,
			'form'          => true,
			'aria-required' => true,
			'aria-invalid'  => true,
		);
		$svg   = array(
			'aria-hidden'     => true,
			'focusable'       => true,
			'width'           => true,
			'height'          => true,
			'viewbox'         => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'class'           => true,
		);
		$shape = array_fill_keys( array( 'd', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'width', 'height', 'points' ), true );
		$tags  = array(
			'form'     => array(
				'method'     => true,
				'action'     => true,
				'novalidate' => true,
			),
			'input'    => $field,
			'select'   => $field,
			'option'   => $field,
			'textarea' => $field,
			'label'    => $field,
			'button'   => $field,
			'fieldset' => $field,
			'legend'   => array(),
			'main'     => array(),
			'svg'      => $svg,
		);
		foreach ( array( 'path', 'circle', 'rect', 'line', 'polyline', 'polygon', 'ellipse' ) as $shape_tag ) {
			$tags[ $shape_tag ] = $shape;
		}
		$global  = array_fill_keys( array( 'class', 'id', 'style', 'role', 'hidden', 'title', 'lang', 'dir', 'data-*', 'aria-label', 'aria-labelledby', 'aria-describedby', 'aria-hidden', 'aria-live', 'aria-current', 'aria-expanded', 'aria-controls', 'aria-selected', 'aria-pressed', 'aria-disabled', 'aria-busy' ), true );
		$allowed = wp_kses_allowed_html( 'post' );
		foreach ( $tags as $tag => $attributes ) {
			$allowed[ $tag ] = array_merge( $allowed[ $tag ] ?? array(), $attributes );
		}
		return array_map( static fn( $attributes ) => array_merge( $global, is_array( $attributes ) ? $attributes : array() ), $allowed );
	}
}

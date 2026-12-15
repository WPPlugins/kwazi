<?php
/**
 * Shortcode [kwazi_form id="12"], block kwazi/form and their assets.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Frontend;

use Kwazi\Infrastructure\WordPress\AppGate;
use Kwazi\Domain\Form\FormStyle;
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registration.
 */
final class FormEmbeds {

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'init' ) );
		FormPost::register();
	}

	/**
	 * Assets, shortcode and block.
	 */
	public static function init(): void {
		$url = plugin_dir_url( KWAZI_FILE ) . 'assets/public/';
		wp_register_style( 'kwazi-form', $url . 'form.css', array(), KWAZI_VERSION );
		// Bundled web fonts (V11): local files, enqueued only where a form uses one.
		foreach ( array_keys( FormStyle::KWAZI_FONTS ) as $font ) {
			wp_register_style( 'kwazi-font-' . $font, $url . 'fonts/' . $font . '.css', array(), KWAZI_VERSION );
		}
		wp_register_script(
			'kwazi-form',
			$url . 'form.js',
			array(),
			KWAZI_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_script( \Kwazi\Infrastructure\WordPress\FileLink::SCRIPT, $url . 'file-link.js', array(), KWAZI_VERSION, true );
		wp_register_script( 'kwazi-form-block', $url . 'form-block.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-api-fetch', 'wp-i18n' ), KWAZI_VERSION, true );
		wp_set_script_translations( 'kwazi-form-block', 'kwazi' );

		add_shortcode( 'kwazi_form', array( self::class, 'shortcode' ) );
		register_block_type(
			'kwazi/form',
			array(
				'api_version'           => '3',
				'title'                 => __( 'Kwazi form', 'kwazi' ),
				'category'              => 'widgets',
				'attributes'            => array(
					'id' => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
				'supports'              => array( 'html' => false ),
				'editor_script_handles' => array( 'kwazi-form-block' ),
				'render_callback'       => static fn( array $attributes ) => self::output( (int) ( $attributes['id'] ?? 0 ) ),
			)
		);
	}

	/**
	 * [kwazi_form id="12"].
	 *
	 * @param array<string, string>|string $atts Attributes.
	 */
	public static function shortcode( array|string $atts ): string {
		$atts = shortcode_atts( array( 'id' => '0' ), is_array( $atts ) ? $atts : array(), 'kwazi_form' );
		return ctype_digit( (string) $atts['id'] ) ? self::output( (int) $atts['id'] ) : '';
	}

	/**
	 * The form with the state of a redirect back, if any.
	 *
	 * @param int $form_id Form id.
	 */
	private static function output( int $form_id ): string {
		if ( ! AppGate::on( 'forms' ) ) {
			return '';
		}
		return FormRenderer::render( $form_id, FormPost::for_form( $form_id ) );
	}
}

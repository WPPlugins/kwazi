<?php
/**
 * Styling of forms and the booking widget (V8): a site style, overridden per form; empty means
 * the default design (V13: the mockups, in the font and accent colour of the theme). Only values from fixed lists, whole numbers in a range and hex colours are kept, so
 * no value can ever become free CSS. The output is a list of CSS custom properties.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Form;

use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Style validation, merging and CSS variables.
 */
final class FormStyle {

	/**
	 * System font stacks: on every device, nothing to download.
	 */
	public const SYSTEM_FONTS = array(
		'system-sans'  => 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
		'system-serif' => 'Georgia, "Times New Roman", serif',
		'system-mono'  => 'ui-monospace, Menlo, Consolas, monospace',
	);

	/**
	 * Open-source web fonts that ship with the plugin (V11), loaded locally where used.
	 */
	public const KWAZI_FONTS = array(
		'inter'        => '"Inter", system-ui, sans-serif',
		'lora'         => '"Lora", Georgia, serif',
		'merriweather' => '"Merriweather", Georgia, serif',
		'montserrat'   => '"Montserrat", system-ui, sans-serif',
		'nunito'       => '"Nunito", system-ui, sans-serif',
	);

	/**
	 * Icons for the submit button (V10); the drawings live with the renderer.
	 */
	public const ICONS = array( 'arrow-right', 'chevron-right', 'send', 'check', 'check-circle', 'calendar', 'clock', 'mail', 'phone', 'message', 'user', 'users', 'download', 'heart', 'star', 'sparkles', 'gift', 'ticket', 'lock', 'plus' );

	private const WEIGHTS = array( 400, 500, 600, 700 );

	/**
	 * CSS max-width per form width.
	 */
	private const FORM_WIDTHS = array(
		'normal' => '40rem',
		'wide'   => '60rem',
		'full'   => '100%',
	);

	/**
	 * Every property: kind, then the range or options, then the CSS variable (null: not CSS).
	 *
	 * @var array<string, array{0: string, 1: mixed, 2: mixed, 3: string|null}>
	 */
	private const RULES = array(
		'font'                 => array( 'font', null, null, 'font' ),
		'size'                 => array( 'px', 12, 24, 'size' ),
		'color'                => array( 'color', null, null, 'color' ),
		'label_size'           => array( 'px', 12, 24, 'label-size' ),
		'label_weight'         => array( 'weight', null, null, 'label-weight' ),
		'label_style'          => array( 'option', array( 'normal', 'italic' ), null, 'label-style' ),
		'label_transform'      => array( 'option', array( 'none', 'uppercase' ), null, 'label-transform' ),
		'label_color'          => array( 'color', null, null, 'label-color' ),
		'heading_size'         => array( 'px', 16, 40, 'heading-size' ),
		'heading_weight'       => array( 'weight', null, null, 'heading-weight' ),
		'heading_color'        => array( 'color', null, null, 'heading-color' ),
		'field_background'     => array( 'color', null, null, 'field-background' ),
		'field_border'         => array( 'color', null, null, 'border' ),
		'field_text'           => array( 'color', null, null, 'field-text' ),
		'field_radius'         => array( 'px', 0, 24, 'radius' ),
		'focus_color'          => array( 'color', null, null, 'focus' ),
		'button_background'    => array( 'color', null, null, 'accent' ),
		'button_text'          => array( 'color', null, null, 'accent-text' ),
		'button_radius'        => array( 'px', 0, 40, 'button-radius' ),
		'button_weight'        => array( 'weight', null, null, 'button-weight' ),
		'button_transform'     => array( 'option', array( 'none', 'uppercase' ), null, 'button-transform' ),
		'button_decoration'    => array( 'option', array( 'none', 'underline' ), null, 'button-decoration' ),
		'button_width'         => array( 'option', array( 'auto', 'full' ), null, 'button-width' ),
		'button_icon'          => array( 'option', self::ICONS, null, null ),
		'button_icon_position' => array( 'option', array( 'left', 'right' ), null, null ),
		'error_color'          => array( 'color', null, null, 'error' ),
		'background'           => array( 'color', null, null, 'background' ),
		'container'            => array( 'option', array( 'card', 'plain' ), null, null ),
		// Width of the whole form: normal 640 px (as before), wide, or the full width of its column.
		'form_width'           => array( 'option', array( 'normal', 'wide', 'full' ), null, 'max-width' ),
	);

	/**
	 * The valid, non-empty values of a style; '' and null mean "not set".
	 *
	 * @param mixed $raw Style as received.
	 * @return array<string, int|string>
	 *
	 * @throws ValidationException Errors by key: unknown_key, invalid_color, invalid_option, invalid_number, out_of_range.
	 */
	public static function clean( mixed $raw ): array {
		if ( null === $raw ) {
			return array();
		}
		if ( ! is_array( $raw ) || ( array() !== $raw && array_is_list( $raw ) ) ) {
			ValidationException::raise( array( 'style' => 'invalid' ) );
		}
		$out    = array();
		$errors = array();
		foreach ( $raw as $key => $value ) {
			$key = (string) $key;
			if ( ! isset( self::RULES[ $key ] ) ) {
				$errors[ $key ] = 'unknown_key';
				continue;
			}
			if ( null === $value || '' === $value ) {
				continue;
			}
			[ $kind, $a, $b ] = self::RULES[ $key ];
			$clean            = match ( $kind ) {
				'color' => is_string( $value ) && 1 === preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value ) ? strtolower( $value ) : 'invalid_color',
				'px' => self::number( $value, (int) $a, (int) $b ),
				'weight' => self::weight( $value ),
				'font' => self::is_font( $value ) ? $value : 'invalid_option',
				default => in_array( $value, (array) $a, true ) ? $value : 'invalid_option',
			};
			if ( is_string( $clean ) && in_array( $clean, array( 'invalid_color', 'invalid_option', 'invalid_number', 'out_of_range' ), true ) ) {
				$errors[ $key ] = $clean;
				continue;
			}
			$out[ $key ] = $clean;
		}//end foreach
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
		return $out;
	}

	/**
	 * Layers of style, later ones winning (site, then form).
	 *
	 * @param array<string, int|string> ...$layers Clean styles.
	 * @return array<string, int|string>
	 */
	public static function merge( array ...$layers ): array {
		$out = array();
		foreach ( $layers as $layer ) {
			$out = array_merge( $out, $layer );
		}
		return $out;
	}

	/**
	 * CSS custom properties for a style attribute, in a fixed order; '' when nothing is set.
	 * Every value comes from clean(), so it is a colour, a number of pixels or a fixed word.
	 *
	 * @param array<string, int|string> $style Clean style.
	 */
	public static function css( array $style ): string {
		$out = array();
		foreach ( self::RULES as $key => [ $kind, , , $name ] ) {
			if ( null === $name || ! isset( $style[ $key ] ) ) {
				continue;
			}
			$value = $style[ $key ];
			$out[] = '--kwazi-form-' . $name . ':' . match ( $kind ) {
				'px' => (int) $value . 'px',
				'font' => self::font_stack( (string) $value ),
				default => match ( $key ) {
					'button_width' => 'full' === $value ? '100%' : 'auto',
					'form_width' => self::FORM_WIDTHS[ (string) $value ] ?? '40rem',
					default => (string) $value,
				},
			};
		}
		return implode( ';', $out );
	}

	/**
	 * A whole number within the range, or an error code.
	 *
	 * @param mixed $value Value.
	 * @param int   $min   Minimum.
	 * @param int   $max   Maximum.
	 */
	private static function number( mixed $value, int $min, int $max ): int|string {
		if ( ! is_int( $value ) && ! ( is_string( $value ) && 1 === preg_match( '/^\d{1,4}$/', $value ) ) ) {
			return 'invalid_number';
		}
		$value = (int) $value;
		return $value < $min || $value > $max ? 'out_of_range' : $value;
	}

	/**
	 * A font weight from the fixed list, or an error code.
	 *
	 * @param mixed $value Value.
	 */
	private static function weight( mixed $value ): int|string {
		$number = self::number( $value, 100, 900 );
		if ( is_int( $number ) && ! in_array( $number, self::WEIGHTS, true ) ) {
			return 'invalid_option';
		}
		return is_int( $number ) ? $number : 'invalid_option';
	}

	/**
	 * Whether a font value is known: theme, a system or Kwazi font, or a theme font by slug.
	 *
	 * @param mixed $value Value.
	 */
	private static function is_font( mixed $value ): bool {
		if ( ! is_string( $value ) ) {
			return false;
		}
		return 'theme' === $value
			|| isset( self::SYSTEM_FONTS[ $value ] )
			|| ( str_starts_with( $value, 'kwazi:' ) && isset( self::KWAZI_FONTS[ substr( $value, 6 ) ] ) )
			|| 1 === preg_match( '/^theme:[a-z0-9-]{1,60}$/', $value );
	}

	/**
	 * The CSS font-family of a font value.
	 *
	 * @param string $font Clean font value.
	 */
	private static function font_stack( string $font ): string {
		if ( str_starts_with( $font, 'kwazi:' ) ) {
			return self::KWAZI_FONTS[ substr( $font, 6 ) ];
		}
		if ( str_starts_with( $font, 'theme:' ) ) {
			return 'var(--wp--preset--font-family--' . substr( $font, 6 ) . ')';
		}
		return self::SYSTEM_FONTS[ $font ] ?? 'inherit';
	}
}

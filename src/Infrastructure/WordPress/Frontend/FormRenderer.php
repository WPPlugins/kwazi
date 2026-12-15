<?php
/**
 * The public form, rendered on the server for the shortcode and the block. Works without
 * JavaScript (a normal POST to admin-post.php); form.js submits it without reloading.
 * Every text from the definition is escaped: labels and texts are plain text, never HTML.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Frontend;

use Kwazi\Domain\Field\Field;
use Kwazi\Domain\Form\Form;
use Kwazi\Domain\Form\FormDefinition;
use Kwazi\Domain\Form\FormStyle;
use Kwazi\Domain\Form\FormToken;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\PhoneNumber;
use Kwazi\Infrastructure\WordPress\ClientContact;
use Kwazi\Infrastructure\WordPress\Rest\Rest;
use Kwazi\Infrastructure\WordPress\WpGeneralSettings;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTML of a form.
 */
final class FormRenderer {

	/**
	 * Autocomplete hints for standard fields.
	 */
	private const AUTOCOMPLETE = array(
		'contact.first_name'      => 'given-name',
		'contact.last_name'       => 'family-name',
		'contact.email'           => 'email',
		'contact.phone'           => 'tel',
		'organization.name'       => 'organization',
		'organization.website'    => 'url',
		'organization.email'      => 'email',
		'organization.phone'      => 'tel',
		'organization.vat_number' => 'off',
	);

	/**
	 * Counts forms on the page, for unique element ids.
	 *
	 * @var int
	 */
	private static int $instance = 0;

	/**
	 * How often each form was shown on this page, by form id: a second copy gets its own anchor id.
	 *
	 * @var array<int, int>
	 */
	private static array $shown = array();

	/**
	 * The form script with its messages. The messages are only built on pages that show a form,
	 * not on every request.
	 */
	public static function enqueue_script(): void {
		if ( ! wp_scripts()->get_data( 'kwazi-form', 'before' ) ) {
			$config = array( 'messages' => self::messages() );
			// A logged-in client: the script fills in the known details after loading, from the API. Only a
			// REST nonce sits in the page (useless to anyone else), never the details: pages get cached.
			if ( ClientContact::current() > 0 ) {
				$config['prefill'] = array(
					'url'   => rest_url( Rest::NAMESPACE . '/me/details' ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
				);
			}
			wp_add_inline_script( 'kwazi-form', 'window.kwaziForm = ' . wp_json_encode( $config ) . ';', 'before' );
		}
		wp_enqueue_script( 'kwazi-form' );
	}

	/**
	 * The form, or '' when it is not published (the team sees why).
	 *
	 * @param int                  $form_id Form id.
	 * @param array<string, mixed> $state   After a POST without JavaScript: errors, values, error, sent.
	 * @param bool                 $booking The details step of the booking widget: booking.js sends it with
	 *                                      the chosen time, so it has no action and form.js leaves it alone.
	 * @param string               $terms   Plain text above the button (the booking terms), or ''.
	 */
	public static function render( int $form_id, array $state = array(), bool $booking = false, string $terms = '' ): string {
		$form = Plugin::services()->forms()->published( $form_id );
		if ( null === $form ) {
			return self::draft_notice( $form_id );
		}
		return self::markup( $form, $state, $booking, $terms, false );
	}

	/**
	 * Any form, also a draft, as visitors would see it, with sending off (V9): no script, no token,
	 * the button disabled. Callers check who may see it (FormPreview).
	 *
	 * @param Form $form Form.
	 */
	public static function preview( Form $form ): string {
		return '<p class="kwazi-form__preview" role="note">' . esc_html__( 'Preview: this form doesn’t send anything.', 'kwazi' ) . '</p>'
			. self::markup( $form, array(), false, '', true );
	}

	/**
	 * The form markup.
	 *
	 * @param Form                 $form    Form.
	 * @param array<string, mixed> $state   See render().
	 * @param bool                 $booking See render().
	 * @param string               $terms   See render().
	 * @param bool                 $preview Sending off.
	 */
	private static function markup( Form $form, array $state, bool $booking, string $terms, bool $preview ): string {
		wp_enqueue_style( 'kwazi-form' );
		if ( ! $preview ) {
			self::enqueue_script();
		}

		$copy                           = ( self::$shown[ (int) $form->id ] ?? 0 ) + 1;
		self::$shown[ (int) $form->id ] = $copy;

		$anchor = 'kwazi-form-' . $form->id . ( $copy > 1 ? '-' . $copy : '' );
		$style  = self::style( (array) ( $form->definition['style'] ?? array() ) );
		$css    = FormStyle::css( $style );
		if ( ! empty( $state['sent'] ) ) {
			return '<div class="' . self::classes( 'kwazi-form', $style ) . ' kwazi-form--sent"' . ( '' === $css ? '' : ' style="' . esc_attr( $css ) . '"' ) . ' id="' . esc_attr( $anchor ) . '" role="status" tabindex="-1"><p>'
				. esc_html( self::thanks( $form ) ) . '</p></div>';
		}

		++self::$instance;
		$prefix = 'kwazi-f' . $form->id . '-' . self::$instance;
		$errors = is_array( $state['errors'] ?? null ) ? $state['errors'] : array();
		$values = is_array( $state['values'] ?? null ) ? $state['values'] : array();
		$fields = FormLabels::fields( $form );
		$labels = array();
		$body   = '';
		foreach ( $form->definition['elements'] as $index => $element ) {
			$id = $prefix . '-' . $index;
			if ( 'field' === $element['type'] ) {
				$label                        = '' !== $element['label'] ? $element['label'] : FormLabels::default_label( $element['target'], $fields );
				$labels[ $element['target'] ] = array( $id, $label );
				$body                        .= self::field( $element, $id, $label, $fields[ $element['target'] ] ?? null, $values[ $element['target'] ] ?? null, $errors[ $element['target'] ] ?? null, $values[ $element['target'] . '@country' ] ?? null );
			} elseif ( 'consent' === $element['type'] ) {
				$key            = 'consent.' . $element['purpose'];
				$labels[ $key ] = array( $id, $element['text'] );
				$body          .= self::consent( $element, $id, $errors[ $key ] ?? null );
			} elseif ( 'heading' === $element['type'] ) {
				$body .= '<h3 class="wp-block-heading kwazi-form__heading ' . self::width_class( $element ) . '">' . esc_html( $element['text'] ) . '</h3>';
			} else {
				$body .= '<p class="kwazi-form__text ' . self::width_class( $element ) . '">' . nl2br( esc_html( $element['text'] ) ) . '</p>';
			}
		}

		$submit = '' !== ( $form->definition['submit_label'] ?? '' ) ? $form->definition['submit_label'] : ( $booking ? __( 'Book', 'kwazi' ) : __( 'Send', 'kwazi' ) );
		$token  = ' data-token-endpoint="' . esc_url( rest_url( Rest::NAMESPACE . '/forms/' . $form->id . '/token' ) ) . '"' . ( '' === $css ? '' : ' style="' . esc_attr( $css ) . '"' );
		// Booking: POST without an action, so should booking.js ever fail, personal details never end up in a URL.
		$open = $booking
			? '<form class="' . self::classes( 'kwazi-form', $style ) . ' kwazi-form--booking" method="post" id="' . esc_attr( 'kwazi-form-' . $form->id . '-' . self::$instance ) . '" data-form-id="' . esc_attr( (string) $form->id ) . '"' . $token . '>'
			: '<form class="' . self::classes( 'kwazi-form', $style ) . '" id="' . esc_attr( $anchor ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"'
				. ' data-endpoint="' . esc_url( rest_url( Rest::NAMESPACE . '/forms/' . $form->id . '/submit' ) ) . '"' . $token . '>';
		$post = $booking ? '' : '<input type="hidden" name="action" value="kwazi_form">'
			. '<input type="hidden" name="kwazi_form" value="' . esc_attr( (string) $form->id ) . '">'
			. '<input type="hidden" name="page" value="' . esc_url( self::page_url() ) . '">';
		return $open
			. self::summary( $errors, (string) ( $state['error'] ?? '' ), $labels )
			. '<div class="kwazi-form__grid">' . $body . '</div>'
			. '<div class="kwazi-form__hp" aria-hidden="true"><label for="' . esc_attr( $prefix ) . '-hp">' . esc_html__( 'Leave this field empty', 'kwazi' ) . '</label>'
			. '<input type="text" id="' . esc_attr( $prefix ) . '-hp" name="kwazi_hp" value="" tabindex="-1" autocomplete="off"></div>'
			. $post
			. ( $preview ? '' : '<input type="hidden" name="token" value="' . esc_attr( FormToken::issue( (int) $form->id, time(), Plugin::services()->form_secret() ) ) . '">'
				. '<input type="hidden" name="_kwazi_nonce" value="' . esc_attr( wp_create_nonce( FormPost::NONCE ) ) . '">' )
			. ( '' === $terms ? '' : '<p class="kwazi-booking__terms">' . nl2br( esc_html( $terms ) ) . '</p>' )
			. '<p class="kwazi-form__actions"><button type="submit" class="kwazi-form__submit"' . ( $preview ? ' disabled' : '' ) . '>' . self::button_content( $submit, $style ) . '</button></p>'
			. '</form>';
	}

	/**
	 * The class of a form or the booking widget, with the modifier when it has no card (3e-5).
	 *
	 * @param string                    $base  Base class.
	 * @param array<string, int|string> $style Merged style.
	 */
	public static function classes( string $base, array $style ): string {
		$classes = 'plain' === ( $style['container'] ?? '' ) ? $base . ' ' . $base . '--plain' : $base;
		// Wide and full width also win over the content width of a block theme.
		$width = (string) ( $style['form_width'] ?? '' );
		return in_array( $width, array( 'wide', 'full' ), true ) ? $classes . ' ' . $base . '--' . $width : $classes;
	}

	/**
	 * The site style with the form's own on top, as CSS variables (V8); '' when nothing is set, so
	 * the theme decides. Every value was validated by FormStyle (no free CSS).
	 *
	 * @param array<string, int|string> $own Style of the form.
	 */
	public static function style_attribute( array $own = array() ): string {
		$css = FormStyle::css( self::style( $own ) );
		return '' === $css ? '' : ' style="' . esc_attr( $css ) . '"';
	}

	/**
	 * The site style with the form's own on top; loads a bundled font when it uses one.
	 *
	 * @param array<string, int|string> $own Style of the form.
	 * @return array<string, int|string>
	 */
	public static function style( array $own = array() ): array {
		$style = FormStyle::merge( Plugin::services()->form_style()->site(), $own );
		$font  = (string) ( $style['font'] ?? '' );
		if ( str_starts_with( $font, 'kwazi:' ) ) {
			wp_enqueue_style( 'kwazi-font-' . substr( $font, 6 ) );
		}
		return $style;
	}

	/**
	 * The text of a button with the icon of the style on its side (V10).
	 *
	 * @param string                    $text  Button text (plain).
	 * @param array<string, int|string> $style Merged style.
	 */
	public static function button_content( string $text, array $style ): string {
		$icon = isset( $style['button_icon'] ) ? Icons::svg( (string) $style['button_icon'] ) : '';
		if ( '' === $icon ) {
			return esc_html( $text );
		}
		return 'left' === ( $style['button_icon_position'] ?? 'right' ) ? $icon . esc_html( $text ) : esc_html( $text ) . $icon;
	}

	/**
	 * Message for an error code, as on the server and in form.js.
	 *
	 * @return array<string, string>
	 */
	public static function messages(): array {
		return array(
			'required'         => __( 'This field is required.', 'kwazi' ),
			'invalid_email'    => __( 'Please enter a valid email address.', 'kwazi' ),
			'invalid_phone'    => __( 'Please enter a valid phone number.', 'kwazi' ),
			'invalid_url'      => __( 'Please enter a valid web address.', 'kwazi' ),
			'invalid_number'   => __( 'Please enter a number.', 'kwazi' ),
			'below_minimum'    => __( 'This number is too small.', 'kwazi' ),
			'above_maximum'    => __( 'This number is too large.', 'kwazi' ),
			'invalid_date'     => __( 'Please enter a valid date.', 'kwazi' ),
			'invalid_option'   => __( 'Please choose one of the options.', 'kwazi' ),
			'too_long'         => __( 'This is too long.', 'kwazi' ),
			'invalid'          => __( 'This value is not valid.', 'kwazi' ),
			'summary'          => __( 'Please check the following:', 'kwazi' ),
			'expired'          => __( 'This page was open for too long. Please send the form again.', 'kwazi' ),
			'rate_limited'     => __( 'Too many messages were sent from your connection. Please try again in a few minutes.', 'kwazi' ),
			'not_found'        => __( 'This form is no longer available.', 'kwazi' ),
			'failed'           => __( 'Your message could not be sent. Please try again.', 'kwazi' ),
			'not_online'       => __( 'Booking online is not possible with these details. Please contact us to make an appointment.', 'kwazi' ),
			'sending'          => __( 'Sending…', 'kwazi' ),
			'default_thanks'   => __( 'Thank you! We received your message.', 'kwazi' ),
			'required_hint'    => __( 'required', 'kwazi' ),
			'opens_new_window' => __( '(opens in a new tab)', 'kwazi' ),
		);
	}

	/**
	 * The thank-you text of a form.
	 *
	 * @param Form $form Form.
	 */
	private static function thanks( Form $form ): string {
		$after = $form->definition['after_submit'] ?? array();
		return 'message' === ( $after['type'] ?? '' ) && '' !== ( $after['message'] ?? '' ) ? $after['message'] : self::messages()['default_thanks'];
	}

	/**
	 * One input field, by the type of the field it is linked to.
	 *
	 * @param array<string, mixed> $element Field element.
	 * @param string               $id      Element id.
	 * @param string               $label   Label.
	 * @param Field|null           $field   Custom field, null for a standard field.
	 * @param mixed                $value   Value to show again after an error.
	 * @param string|null          $error   Error code.
	 * @param mixed                $country Country chosen next to a phone number, to show again after an error.
	 */
	private static function field( array $element, string $id, string $label, ?Field $field, mixed $value, ?string $error, mixed $country = null ): string {
		$target   = $element['target'];
		$name     = 'fields[' . $target . ']';
		$type     = null === $field ? self::standard_type( $target ) : $field->type;
		$required = (bool) $element['required'];
		$describe = array();
		$help     = '';
		if ( '' !== $element['help'] ) {
			$describe[] = $id . '-help';
			$help       = '<p class="kwazi-form__help" id="' . esc_attr( $id ) . '-help">' . esc_html( $element['help'] ) . '</p>';
		}
		$error_html = '';
		if ( null !== $error ) {
			$describe[] = $id . '-error';
			$error_html = '<p class="kwazi-form__error" id="' . esc_attr( $id ) . '-error">' . esc_html( self::messages()[ $error ] ?? self::messages()['invalid'] ) . '</p>';
		}
		$aria = ( null !== $error ? ' aria-invalid="true"' : '' ) . ( $describe ? ' aria-describedby="' . esc_attr( implode( ' ', $describe ) ) . '"' : '' );
		$mark = $required ? ' <span class="kwazi-form__required" aria-hidden="true">*</span>' : '';
		$req  = $required ? ' required aria-required="true"' : '';
		$wrap = static fn( string $inner ) => '<div class="kwazi-form__field ' . self::width_class( $element ) . ( null !== $error ? ' has-error' : '' ) . '" data-target="' . esc_attr( $target ) . '" data-label="' . esc_attr( $label ) . '">' . $inner . '</div>';

		if ( 'choices' === $type || 'checkbox' === $type ) {
			$chosen  = array_map( 'strval', (array) $value );
			$options = 'choices' === $type ? (array) $field?->options : array( '1' );
			$boxes   = '';
			foreach ( $options as $n => $option ) {
				$box_id = $id . '-' . $n;
				$text   = 'choices' === $type ? $option : $label;
				$boxes .= '<label class="kwazi-form__check" for="' . esc_attr( $box_id ) . '"><input type="checkbox" id="' . esc_attr( $box_id ) . '" name="' . esc_attr( $name . ( 'choices' === $type ? '[]' : '' ) ) . '" value="' . esc_attr( $option ) . '"'
					. ( in_array( $option, $chosen, true ) ? ' checked' : '' ) . '> ' . esc_html( $text ) . '</label>';
			}
			if ( 'checkbox' === $type ) {
				return $wrap( $boxes . $help . $error_html );
			}
			return $wrap( '<fieldset id="' . esc_attr( $id ) . '"' . $aria . '><legend>' . esc_html( $label ) . $mark . '</legend>' . $boxes . '</fieldset>' . $help . $error_html );
		}

		$text  = is_scalar( $value ) ? (string) $value : '';
		$label = '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . $mark . '</label>';
		$auto  = isset( self::AUTOCOMPLETE[ $target ] ) ? ' autocomplete="' . esc_attr( self::AUTOCOMPLETE[ $target ] ) . '"' : '';
		$hint  = '' !== $element['placeholder'] ? ' placeholder="' . esc_attr( $element['placeholder'] ) . '"' : '';

		if ( 'long_text' === $type ) {
			$input = '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="5"' . $hint . $aria . $req . '>' . esc_textarea( $text ) . '</textarea>';
		} elseif ( 'dropdown' === $type ) {
			$input = '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . $aria . $req . '><option value="">' . esc_html__( 'Choose…', 'kwazi' ) . '</option>';
			foreach ( (array) $field?->options as $option ) {
				$input .= '<option value="' . esc_attr( $option ) . '"' . selected( $option, $text, false ) . '>' . esc_html( $option ) . '</option>';
			}
			$input .= '</select>';
		} else {
			$html_type = array(
				'email'  => 'email',
				'phone'  => 'tel',
				'url'    => 'url',
				'number' => 'number',
				'date'   => 'date',
			)[ $type ] ?? 'text';
			// The server takes decimals: without step the browser refuses 5.5 when there is no JavaScript.
			$limits = 'number' === $html_type ? ' step="any"' : '';
			foreach ( array( 'min', 'max' ) as $bound ) {
				if ( null !== ( $element[ $bound ] ?? null ) ) {
					$limits .= ' ' . $bound . '="' . esc_attr( (string) $element[ $bound ] ) . '"';
				}
			}
			$input = '<input type="' . $html_type . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $text ) . '"' . $hint . $auto . $limits . $aria . $req . '>';
			if ( str_ends_with( $target, '.phone' ) ) {
				$input = '<span class="kwazi-form__phone">' . self::country_picker( $target, is_string( $country ) ? $country : '' ) . $input . '</span>';
			}
		}//end if
		return $wrap( $label . $input . $help . $error_html );
	}

	/**
	 * A consent checkbox with its text and optional link.
	 *
	 * @param array<string, mixed> $element Consent element.
	 * @param string               $id      Element id.
	 * @param string|null          $error   Error code.
	 */
	private static function consent( array $element, string $id, ?string $error ): string {
		$link = 'privacy_policy' === $element['link'] ? get_privacy_policy_url() : (string) $element['link'];
		$more = '' === $link ? '' : ' <a href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Read more', 'kwazi' ) . '<span class="screen-reader-text"> ' . esc_html( self::messages()['opens_new_window'] ) . '</span></a>';
		$req  = $element['required'] ? ' required aria-required="true"' : '';
		$err  = null === $error ? '' : '<p class="kwazi-form__error" id="' . esc_attr( $id ) . '-error">' . esc_html( self::messages()[ $error ] ?? self::messages()['invalid'] ) . '</p>';
		$aria = null === $error ? '' : ' aria-invalid="true" aria-describedby="' . esc_attr( $id ) . '-error"';
		return '<div class="kwazi-form__field kwazi-form__consent ' . self::width_class( $element ) . ( null !== $error ? ' has-error' : '' ) . '" data-target="consent.' . esc_attr( $element['purpose'] ) . '" data-label="' . esc_attr( $element['text'] ) . '">'
			. '<label class="kwazi-form__check" for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="consents[]" value="' . esc_attr( $element['purpose'] ) . '"' . $aria . $req . '> '
			. esc_html( $element['text'] ) . ( $element['required'] ? ' <span class="kwazi-form__required" aria-hidden="true">*</span>' : '' ) . '</label>' . $more . $err . '</div>';
	}

	/**
	 * Error summary with links to the fields; focused by form.js, announced by screen readers.
	 *
	 * @param array<string, string>                      $errors Error codes by target.
	 * @param string                                     $error  General error code.
	 * @param array<string, array{0: string, 1: string}> $labels Element id and label by target.
	 */
	private static function summary( array $errors, string $error, array $labels ): string {
		$messages = self::messages();
		if ( array() === $errors && '' === $error ) {
			return '<div class="kwazi-form__summary" role="alert" tabindex="-1" hidden></div>';
		}
		// In the order of the form, like the fields themselves.
		$items = '';
		foreach ( $labels as $target => [ $id, $label ] ) {
			if ( isset( $errors[ $target ] ) ) {
				$items .= '<li><a href="#' . esc_attr( $id ) . '">' . esc_html( rtrim( $label, ' .:' ) . ': ' . ( $messages[ $errors[ $target ] ] ?? $messages['invalid'] ) ) . '</a></li>';
			}
		}
		return '<div class="kwazi-form__summary" role="alert" tabindex="-1">'
			. ( '' !== $error ? '<p>' . esc_html( $messages[ $error ] ?? $messages['failed'] ) . '</p>' : '' )
			. ( '' !== $items ? '<p>' . esc_html( $messages['summary'] ) . '</p><ul>' . $items . '</ul>' : '' )
			. '</div>';
	}

	/**
	 * Input type of a standard field.
	 *
	 * @param string $target Target.
	 */
	private static function standard_type( string $target ): string {
		return match ( true ) {
			str_ends_with( $target, '.email' ) => 'email',
			str_ends_with( $target, '.phone' ) => 'phone',
			str_ends_with( $target, '.website' ) => 'url',
			default => 'text',
		};
	}

	/**
	 * Where the visitor is, to come back after a POST without JavaScript.
	 */
	private static function page_url(): string {
		$permalink = is_singular() ? get_permalink() : false;
		return false !== $permalink ? (string) $permalink : home_url( '/' );
	}

	/**
	 * Visitors see nothing for a draft or unknown form; the team sees why.
	 *
	 * @param int $form_id Form id.
	 */
	private static function draft_notice( int $form_id ): string {
		if ( $form_id <= 0 || ! current_user_can( Capability::MANAGE_FORMS ) ) {
			return '';
		}
		try {
			Plugin::services()->forms()->get( Rest::actor(), $form_id );
		} catch ( \Kwazi\Domain\Shared\KwaziException $e ) {
			return '';
		}
		return '<p class="kwazi-form-notice">' . esc_html__( 'This form is a draft. Publish it in Kwazi to show it to visitors.', 'kwazi' ) . '</p>';
	}

	/**
	 * Grid class for the width of an element (fields, headings, text, consents), full width when unset.
	 *
	 * @param array<string, mixed> $element Element.
	 */
	private static function width_class( array $element ): string {
		$width = (int) ( $element['width'] ?? 100 );
		return 'kwazi-form__w-' . ( in_array( $width, FormDefinition::WIDTHS, true ) ? $width : 100 );
	}

	/**
	 * Country of a phone number, next to the field: the default country of the business is chosen,
	 * the visitor can pick another. Flag and code only, so it needs no translation.
	 *
	 * @param string $target contact.phone or organization.phone.
	 * @param string $chosen Country the visitor chose before (after an error), or ''.
	 */
	private static function country_picker( string $target, string $chosen ): string {
		$default = isset( PhoneNumber::COUNTRIES[ $chosen ] ) ? $chosen : ( new WpGeneralSettings() )->country();
		$options = '' === $default ? '<option value="">+</option>' : '';
		foreach ( PhoneNumber::COUNTRIES as $iso => [ $code ] ) {
			// Regional indicators A–Z are U+1F1E6–U+1F1FF: in UTF-8 F0 9F 87 A6–BF, so no mbstring needed.
			$flag     = "\xF0\x9F\x87" . chr( 0xA6 + ord( $iso[0] ) - 65 ) . "\xF0\x9F\x87" . chr( 0xA6 + ord( $iso[1] ) - 65 );
			$options .= '<option value="' . esc_attr( $iso ) . '"' . selected( $iso, $default, false ) . '>' . esc_html( $flag . ' +' . $code ) . '</option>';
		}
		return '<select class="kwazi-form__country" name="' . esc_attr( 'fields[' . $target . '@country]' ) . '" aria-label="' . esc_attr__( 'Country code', 'kwazi' ) . '">' . $options . '</select>';
	}
}

<?php
/**
 * The one JSON format of a form. The builder, REST, AI agents and templates all write it,
 * and everything goes through normalize(): unknown keys are refused, texts are plain and capped.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Form;

use Kwazi\Domain\Contact\Contact;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validation and defaults for form definitions.
 */
final class FormDefinition {

	public const MAX_ELEMENTS = 50;

	/**
	 * Width of a field in percent; fields side by side fill a row up to 100 (33 + 67 too).
	 */
	public const WIDTHS = array( 25, 33, 50, 67, 75, 100 );

	/**
	 * Standard targets per entity; custom fields add <entity>.fields.<key>.
	 */
	public const STANDARD_TARGETS = array(
		'contact.first_name',
		'contact.last_name',
		'contact.email',
		'contact.phone',
		'organization.name',
		'organization.vat_number',
		'organization.website',
		'organization.email',
		'organization.phone',
	);

	private const KEYS = array(
		'field'     => array( 'type', 'target', 'label', 'placeholder', 'help', 'required', 'width', 'min', 'max' ),
		'heading'   => array( 'type', 'text', 'width' ),
		'paragraph' => array( 'type', 'text', 'width' ),
		'consent'   => array( 'type', 'purpose', 'text', 'required', 'link', 'marketing', 'width' ),
	);

	/**
	 * A clean definition with every default filled in.
	 *
	 * @param array<string, mixed> $raw       Definition as received.
	 * @param array<string, mixed> $targets   Available targets (keys) for field elements.
	 * @param string               $site_host Host of the site; redirects must stay on it.
	 * @return array<string, mixed>
	 *
	 * @throws ValidationException Details per path, e.g. elements.2.target.
	 */
	public static function normalize( array $raw, array $targets, string $site_host ): array {
		$errors = array();
		$known  = array( 'elements', 'submit_label', 'after_submit', 'notify', 'new_contacts', 'style' );
		foreach ( array_diff( array_keys( $raw ), $known ) as $key ) {
			$errors[ (string) $key ] = 'unknown_key';
		}

		$elements = self::elements( $raw['elements'] ?? null, $targets, $errors );
		$clean    = array(
			'elements'     => $elements,
			'submit_label' => self::line( $raw['submit_label'] ?? '', 100, 'submit_label', $errors ),
			'after_submit' => self::after_submit( $raw['after_submit'] ?? array(), $site_host, $errors ),
			'notify'       => self::notify( $raw['notify'] ?? array(), $errors ),
			'new_contacts' => self::new_contacts( $raw['new_contacts'] ?? array(), $errors ),
		);
		// Own styling of this form over the site style (V8); empty = the site style.
		try {
			$clean['style'] = FormStyle::clean( $raw['style'] ?? array() );
		} catch ( ValidationException $e ) {
			$clean['style'] = array();
			foreach ( $e->details as $key => $code ) {
				$errors[ 'style.' . $key ] = $code;
			}
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
		return $clean;
	}

	/**
	 * Elements.
	 *
	 * @param mixed                 $raw     Elements.
	 * @param array<string, mixed>  $targets Available targets.
	 * @param array<string, string> $errors  Errors, by reference.
	 * @return array<int, array<string, mixed>>
	 */
	private static function elements( mixed $raw, array $targets, array &$errors ): array {
		if ( ! is_array( $raw ) || ! array_is_list( $raw ) ) {
			$errors['elements'] = 'required';
			return array();
		}
		if ( count( $raw ) > self::MAX_ELEMENTS ) {
			$errors['elements'] = 'too_many';
			return array();
		}

		$clean    = array();
		$used     = array();
		$purposes = array();
		foreach ( $raw as $index => $element ) {
			$path = 'elements.' . $index;
			$type = is_array( $element ) ? ( $element['type'] ?? null ) : null;
			if ( ! is_string( $type ) || ! isset( self::KEYS[ $type ] ) ) {
				$errors[ $path . '.type' ] = 'invalid';
				continue;
			}
			foreach ( array_diff( array_keys( $element ), self::KEYS[ $type ] ) as $key ) {
				$errors[ $path . '.' . $key ] = 'unknown_key';
			}

			if ( 'field' === $type ) {
				$target = is_string( $element['target'] ?? null ) ? $element['target'] : '';
				if ( ! array_key_exists( $target, $targets ) ) {
					$errors[ $path . '.target' ] = 'unknown_field';
				} elseif ( isset( $used[ $target ] ) ) {
					$errors[ $path . '.target' ] = 'duplicate';
				}
				$used[ $target ] = true;
				$clean[]         = array(
					'type'        => 'field',
					'target'      => $target,
					'label'       => self::line( $element['label'] ?? '', 190, $path . '.label', $errors ),
					'placeholder' => self::line( $element['placeholder'] ?? '', 190, $path . '.placeholder', $errors ),
					'help'        => self::line( $element['help'] ?? '', 300, $path . '.help', $errors ),
					'required'    => self::flag( $element['required'] ?? false, $path . '.required', $errors ),
					'width'       => self::width( $element['width'] ?? 100, $path . '.width', $errors ),
				);
				$min             = self::limit( $element['min'] ?? null, $path . '.min', $errors );
				$max             = self::limit( $element['max'] ?? null, $path . '.max', $errors );
				if ( 'number' === ( $targets[ $target ] ?? null ) ) {
					$clean[ count( $clean ) - 1 ] += array(
						'min' => $min,
						'max' => $max,
					);
					if ( null !== $min && null !== $max && $max < $min ) {
						$errors[ $path . '.max' ] = 'below_min';
					}
				} elseif ( null !== $min || null !== $max ) {
					$errors[ $path . ( null !== $min ? '.min' : '.max' ) ] = 'not_a_number_field';
				}
			} elseif ( 'consent' === $type ) {
				$purpose = Input::slug( is_string( $element['purpose'] ?? null ) ? $element['purpose'] : '' );
				if ( '' === $purpose || strlen( $purpose ) > 50 ) {
					$errors[ $path . '.purpose' ] = 'required';
				} elseif ( isset( $purposes[ $purpose ] ) ) {
					$errors[ $path . '.purpose' ] = 'duplicate';
				}
				$purposes[ $purpose ] = true;
				$text                 = self::text( $element['text'] ?? '', 1000, $path . '.text', $errors );
				if ( '' === $text ) {
					$errors[ $path . '.text' ] = 'required';
				}
				$clean[] = array(
					'type'      => 'consent',
					'purpose'   => $purpose,
					'text'      => $text,
					'required'  => self::flag( $element['required'] ?? false, $path . '.required', $errors ),
					'link'      => self::link( $element['link'] ?? '', $path . '.link', $errors ),
					// Marketing consent is confirmed by mail before it counts (double opt-in).
					'marketing' => self::flag( $element['marketing'] ?? false, $path . '.marketing', $errors ),
					'width'     => self::width( $element['width'] ?? 100, $path . '.width', $errors ),
				);
			} else {
				$text = 'heading' === $type
					? self::line( $element['text'] ?? '', 190, $path . '.text', $errors )
					: self::text( $element['text'] ?? '', 1000, $path . '.text', $errors );
				if ( '' === $text ) {
					$errors[ $path . '.text' ] = 'required';
				}
				$clean[] = array(
					'type'  => $type,
					'text'  => $text,
					'width' => self::width( $element['width'] ?? 100, $path . '.width', $errors ),
				);
			}//end if
		}//end foreach

		if ( ! isset( $errors['elements'] ) && array() === array_filter( $clean, static fn( array $e ) => 'field' === $e['type'] ) ) {
			$errors['elements'] = 'required';
		}
		return $clean;
	}

	/**
	 * A yes/no setting: true or false (null for false); "true" or 1 is refused, not read as false.
	 *
	 * @param mixed                 $raw    Value.
	 * @param string                $path   Error key.
	 * @param array<string, string> $errors Errors, by reference.
	 */
	private static function flag( mixed $raw, string $path, array &$errors ): bool {
		if ( null !== $raw && ! is_bool( $raw ) ) {
			$errors[ $path ] = 'invalid';
		}
		return true === $raw;
	}

	/**
	 * A limit of a number field: a number, or null (empty) for none.
	 *
	 * @param mixed                 $raw    Value.
	 * @param string                $path   Error key.
	 * @param array<string, string> $errors Errors, by reference.
	 */
	private static function limit( mixed $raw, string $path, array &$errors ): int|float|null {
		if ( null === $raw || '' === $raw ) {
			return null;
		}
		if ( ( ! is_int( $raw ) && ! is_float( $raw ) && ! is_string( $raw ) ) || ! is_numeric( $raw ) || ! is_finite( (float) $raw ) ) {
			$errors[ $path ] = 'invalid_number';
			return null;
		}
		return $raw + 0;
	}

	/**
	 * A width from the fixed list.
	 *
	 * @param mixed                 $raw    Width.
	 * @param string                $path   Error path.
	 * @param array<string, string> $errors Errors, by reference.
	 */
	private static function width( mixed $raw, string $path, array &$errors ): int {
		$width = is_int( $raw ) || ( is_string( $raw ) && ctype_digit( $raw ) ) ? (int) $raw : 0;
		if ( ! in_array( $width, self::WIDTHS, true ) ) {
			$errors[ $path ] = 'invalid_option';
			return 100;
		}
		return $width;
	}

	/**
	 * What the visitor sees after sending: a message, or a page on this site.
	 *
	 * @param mixed                 $raw       Setting.
	 * @param string                $site_host Site host.
	 * @param array<string, string> $errors    Errors, by reference.
	 * @return array<string, string>
	 */
	private static function after_submit( mixed $raw, string $site_host, array &$errors ): array {
		$raw  = is_array( $raw ) ? $raw : array();
		$type = $raw['type'] ?? 'message';
		if ( 'redirect' === $type ) {
			$url = '';
			try {
				$url = Input::url( $raw['url'] ?? '' );
			} catch ( \InvalidArgumentException $e ) {
				$url = '';
			}
			$host = '' === $url ? null : parse_url( $url, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Domain code has no WordPress (B13).
			if ( ! is_string( $host ) || strtolower( $host ) !== strtolower( $site_host ) ) {
				$errors['after_submit.url'] = 'invalid_url';
			}
			return array(
				'type' => 'redirect',
				'url'  => $url,
			);
		}
		if ( 'message' !== $type ) {
			$errors['after_submit.type'] = 'invalid_option';
		}
		return array(
			'type'    => 'message',
			'message' => self::text( $raw['message'] ?? '', 1000, 'after_submit.message', $errors ),
		);
	}

	/**
	 * Who hears about a submission.
	 *
	 * @param mixed                 $raw    Setting.
	 * @param array<string, string> $errors Errors, by reference.
	 * @return array{emails: string[], owner: bool}
	 */
	private static function notify( mixed $raw, array &$errors ): array {
		$raw    = is_array( $raw ) ? $raw : array();
		$emails = array();
		$list   = is_array( $raw['emails'] ?? null ) ? $raw['emails'] : array();
		if ( count( $list ) > 10 ) {
			$errors['notify.emails'] = 'too_many';
			$list                    = array();
		}
		foreach ( array_values( $list ) as $index => $email ) {
			// Line breaks would let an address smuggle in extra mail headers.
			if ( ! is_string( $email ) || 1 === preg_match( '/[\r\n]/', $email ) ) {
				$errors[ 'notify.emails.' . $index ] = 'invalid_email';
				continue;
			}
			try {
				$clean = Input::email( $email );
				if ( '' !== $clean ) {
					$emails[] = $clean;
				}
			} catch ( \InvalidArgumentException $e ) {
				$errors[ 'notify.emails.' . $index ] = 'invalid_email';
			}
		}
		return array(
			'emails' => array_values( array_unique( $emails ) ),
			'owner'  => true === ( $raw['owner'] ?? false ),
		);
	}

	/**
	 * Settings for contacts that a submission creates.
	 *
	 * @param mixed                 $raw    Setting.
	 * @param array<string, string> $errors Errors, by reference.
	 * @return array{status: string, tags: string[], owner_user_id: int|null, source: string}
	 */
	private static function new_contacts( mixed $raw, array &$errors ): array {
		$raw    = is_array( $raw ) ? $raw : array();
		$status = $raw['status'] ?? 'lead';
		if ( ! in_array( $status, Contact::STATUSES, true ) ) {
			$errors['new_contacts.status'] = 'invalid_option';
			$status                        = 'lead';
		}
		$tags = array();
		foreach ( array_slice( is_array( $raw['tags'] ?? null ) ? $raw['tags'] : array(), 0, 10 ) as $index => $tag ) {
			$tag = self::line( $tag, 100, 'new_contacts.tags.' . $index, $errors );
			if ( '' !== $tag ) {
				$tags[] = $tag;
			}
		}
		$owner = null;
		try {
			$owner = Input::user_id( $raw['owner_user_id'] ?? null );
		} catch ( \InvalidArgumentException $e ) {
			$errors['new_contacts.owner_user_id'] = $e->getMessage();
		}
		return array(
			'status'        => (string) $status,
			'tags'          => array_values( array_unique( $tags ) ),
			'owner_user_id' => $owner,
			'source'        => self::line( $raw['source'] ?? '', 50, 'new_contacts.source', $errors ),
		);
	}

	/**
	 * Consent link: the site's privacy page, or an http(s) address.
	 *
	 * @param mixed                 $raw    Link.
	 * @param string                $path   Error path.
	 * @param array<string, string> $errors Errors, by reference.
	 */
	private static function link( mixed $raw, string $path, array &$errors ): string {
		if ( 'privacy_policy' === $raw || '' === $raw || null === $raw ) {
			return (string) $raw;
		}
		try {
			return Input::url( $raw );
		} catch ( \InvalidArgumentException $e ) {
			$errors[ $path ] = $e->getMessage();
			return '';
		}
	}

	/**
	 * One line of plain text.
	 *
	 * @param mixed                 $raw    Value.
	 * @param int                   $max    Maximum length.
	 * @param string                $path   Error path.
	 * @param array<string, string> $errors Errors, by reference.
	 */
	private static function line( mixed $raw, int $max, string $path, array &$errors ): string {
		try {
			return Input::line( $raw, $max );
		} catch ( \InvalidArgumentException $e ) {
			$errors[ $path ] = $e->getMessage();
			return '';
		}
	}

	/**
	 * Plain text, line breaks allowed.
	 *
	 * @param mixed                 $raw    Value.
	 * @param int                   $max    Maximum length.
	 * @param string                $path   Error path.
	 * @param array<string, string> $errors Errors, by reference.
	 */
	private static function text( mixed $raw, int $max, string $path, array &$errors ): string {
		try {
			return Input::text( $raw, $max );
		} catch ( \InvalidArgumentException $e ) {
			$errors[ $path ] = $e->getMessage();
			return '';
		}
	}
}

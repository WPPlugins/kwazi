<?php
/**
 * A form: name, status and its definition (one JSON format, see FormDefinition).
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Form;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Form entity. The id is the WordPress post id (WP objects keep their id).
 */
final class Form {

	public const STATUSES = array( 'draft', 'publish' );

	public ?int $id           = null;
	public string $name       = '';
	public string $status     = 'draft';
	public string $created_at = '';
	public string $updated_at = '';

	/**
	 * Normalised definition.
	 *
	 * @var array<string, mixed>
	 */
	public array $definition = array();

	/**
	 * Pages that show the form and that the reader may know about (set by FormService for its readers).
	 *
	 * @var array<int, array{id: int, title: string, status: string, url: string|null, edit_url: string|null}>
	 */
	public array $used_on = array();

	/**
	 * What booking does with the form (set by FormService), or null when booking does not use it.
	 *
	 * @var array{default: bool, services: array<int, array{id: string, name: string}>}|null
	 */
	public ?array $booking = null;

	/**
	 * Field elements of the definition.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function fields(): array {
		return array_values( array_filter( $this->definition['elements'] ?? array(), static fn( array $e ) => 'field' === $e['type'] ) );
	}

	/**
	 * Whether the form has a required email field, so every submission can become a contact to mail.
	 */
	public function asks_email(): bool {
		foreach ( $this->fields() as $element ) {
			if ( 'contact.email' === $element['target'] && ! empty( $element['required'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the form has a phone field (a phone appointment needs one, B13).
	 */
	public function asks_phone(): bool {
		return in_array( 'contact.phone', array_column( $this->fields(), 'target' ), true );
	}

	/**
	 * Consent elements of the definition.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function consents(): array {
		return array_values( array_filter( $this->definition['elements'] ?? array(), static fn( array $e ) => 'consent' === $e['type'] ) );
	}
}

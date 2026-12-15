<?php
/**
 * The field library: define custom fields and validate their values.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Field;

use Kwazi\Domain\Contact\Contact;
use Kwazi\Domain\Organization\Organization;
use Kwazi\Domain\Submission\Submission;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Form\FormRepository;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\DuplicateException;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\InUseException;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\NotFoundException;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\Uuid;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom fields for contacts and organizations.
 */
final class FieldService {

	public const ENTITIES = array(
		'contact'      => Contact::class,
		'organization' => Organization::class,
		'submission'   => Submission::class,
	);

	public const TYPES = array( 'text', 'long_text', 'email', 'phone', 'url', 'number', 'date', 'dropdown', 'choices', 'checkbox' );

	/**
	 * Wires the service.
	 *
	 * @param FieldRepository $fields      Storage.
	 * @param Permissions     $permissions Permission checks.
	 * @param Events          $events      Event bus.
	 * @param FormRepository  $forms       Forms, to see which use a field.
	 */
	public function __construct(
		private readonly FieldRepository $fields,
		private readonly Permissions $permissions,
		private readonly Events $events,
		private readonly FormRepository $forms
	) {
	}

	/**
	 * Fields of an entity, in display order.
	 *
	 * @param Actor  $actor            Actor; needs kwazi_view_contacts.
	 * @param string $entity           contact or organization.
	 * @param bool   $include_archived Include archived fields.
	 * @return Field[]
	 */
	public function for_entity( Actor $actor, string $entity, bool $include_archived = false ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		$this->assert_entity( $entity );
		return $this->fields->all( $entity, $include_archived );
	}

	/**
	 * Adds a field. The key is derived from the label, made unique, and never changes.
	 *
	 * @param Actor                $actor    Actor; needs kwazi_manage_crm.
	 * @param string               $entity   contact or organization.
	 * @param string               $label    Label shown in screens.
	 * @param string               $type     One of TYPES.
	 * @param array<string, mixed> $settings options (choices), group (group id), show_in_list, source.
	 */
	public function create_field( Actor $actor, string $entity, string $label, string $type, array $settings = array() ): Field {
		$this->require( $actor, Capability::MANAGE_CRM );
		$this->assert_entity( $entity );

		$field         = new Field();
		$field->entity = $entity;
		$field->type   = $type;
		$errors        = array();
		if ( ! in_array( $type, self::TYPES, true ) ) {
			$errors['type'] = 'invalid';
		}
		$errors += $this->apply_settings( $field, array( 'label' => $label ) + $settings );
		if ( $this->has_choices( $field ) && array() === $field->options && ! isset( $errors['options'] ) ) {
			$errors['options'] = 'required';
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}

		$existing = $this->fields->all( $entity, true );
		$this->assert_free_label( $field, $existing );
		$field->uuid       = Uuid::v7();
		$field->field_key  = $this->unique_key( $entity, $field->label, $existing );
		$field->sort_order = count( $existing );
		$field->created_at = gmdate( 'Y-m-d H:i:s' );
		if ( isset( $settings['source'] ) ) {
			$field->source = Input::slug( (string) $settings['source'] );
		}

		try {
			$this->fields->insert( $field );
		} catch ( \RuntimeException $e ) {
			// A parallel request took this key in the meantime (same label). For a field of a form
			// template it made the very same field: use that one, or the answers would split over two.
			$now = $this->fields->all( $entity, true );
			foreach ( 'core' === $field->source ? array() : $now as $made ) {
				if ( $made->source === $field->source ) {
					return $made;
				}
			}
			$this->assert_free_label( $field, $now );
			$field->field_key = $this->unique_key( $entity, $field->label, $now );
			$this->fields->insert( $field );
		}
		$this->events->dispatch( 'field_created', array( $field, $actor ) );
		return $field;
	}

	/**
	 * Changes label, choices, group, order, list visibility or archived state. Key, type and entity are fixed.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_crm.
	 * @param string               $uuid  Field id.
	 * @param array<string, mixed> $data  label, options, group, sort_order, show_in_list, archived.
	 */
	public function update_field( Actor $actor, string $uuid, array $data ): Field {
		$this->require( $actor, Capability::MANAGE_CRM );
		$field = $this->field( $uuid );
		if ( ! empty( $data['archived'] ) && null === $field->archived_at ) {
			$this->assert_unused( $field );
		}
		$before = $field->options;
		$errors = $this->apply_settings( $field, $data );
		if ( array_key_exists( 'options', $data ) && $this->has_choices( $field ) && array() === $field->options ) {
			$errors['options'] = 'required';
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
		// A removed option that records still hold could never be saved back (B32).
		$removed = array_values( array_diff( $before, $field->options ) );
		$count   = array() === $removed ? 0 : $this->fields->count_using( $field, $removed );
		if ( $count > 0 ) {
			InUseException::raise(
				array(
					'options' => $removed,
					'count'   => $count,
				)
			);
		}
		if ( array_key_exists( 'label', $data ) ) {
			$this->assert_free_label( $field, $this->fields->all( $field->entity, true ) );
		}

		$this->fields->update( $field );
		$this->events->dispatch( 'field_updated', array( $field, $actor ) );
		return $field;
	}

	/**
	 * Hides a field everywhere. Its values stay, so nothing is lost and it can come back.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_crm.
	 * @param string $uuid  Field id.
	 */
	public function archive_field( Actor $actor, string $uuid ): Field {
		return $this->update_field( $actor, $uuid, array( 'archived' => true ) );
	}

	/**
	 * Two fields with the same label cannot be told apart in lists, the export or the import (B27).
	 * Archived fields count too: bringing one back would make the pair again.
	 *
	 * @param Field   $field    Field with its new label.
	 * @param Field[] $existing Fields of the entity, archived included.
	 *
	 * @throws DuplicateException The field that has the label.
	 */
	private function assert_free_label( Field $field, array $existing ): void {
		foreach ( $existing as $other ) {
			if ( $other->uuid !== $field->uuid && self::same_label( $other->label, $field->label ) ) {
				DuplicateException::raise( $other->uuid );
			}
		}
	}

	/**
	 * Whether two labels are the same to a person: case does not count.
	 *
	 * @param string $a Label.
	 * @param string $b Label.
	 */
	public static function same_label( string $a, string $b ): bool {
		return mb_strtolower( $a ) === mb_strtolower( $b );
	}

	/**
	 * A published form that asks for the field would refuse every submission once it is archived
	 * (and online booking with it, on the booking form; security pass 2026-10-16).
	 *
	 * @param Field $field Field.
	 *
	 * @throws InUseException Published forms that use it (forms: id, name).
	 */
	private function assert_unused( Field $field ): void {
		$target = $field->entity . '.fields.' . $field->field_key;
		$forms  = array();
		foreach ( $this->forms->all() as $form ) {
			if ( 'publish' === $form->status && in_array( $target, array_column( $form->fields(), 'target' ), true ) ) {
				$forms[] = array(
					'id'   => $form->id,
					'name' => $form->name,
				);
			}
		}
		if ( array() !== $forms ) {
			InUseException::raise( array( 'forms' => $forms ) );
		}
	}

	/**
	 * Field groups of an entity, in display order.
	 *
	 * @param Actor  $actor  Actor; needs kwazi_view_contacts.
	 * @param string $entity contact or organization.
	 * @return FieldGroup[]
	 */
	public function groups( Actor $actor, string $entity ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		$this->assert_entity( $entity );
		return $this->fields->groups( $entity );
	}

	/**
	 * Adds a group, e.g. "Billing", to organise fields on screens.
	 *
	 * @param Actor  $actor  Actor; needs kwazi_manage_crm.
	 * @param string $entity contact or organization.
	 * @param string $label  Label.
	 */
	public function create_group( Actor $actor, string $entity, string $label ): FieldGroup {
		$this->require( $actor, Capability::MANAGE_CRM );
		$this->assert_entity( $entity );

		$group             = new FieldGroup();
		$group->uuid       = Uuid::v7();
		$group->entity     = $entity;
		$group->label      = $this->label( $label );
		$group->sort_order = count( $this->fields->groups( $entity ) );
		$this->fields->insert_group( $group );
		$this->events->dispatch( 'field_group_created', array( $group, $actor ) );
		return $group;
	}

	/**
	 * Renames or reorders a group.
	 *
	 * @param Actor                $actor Actor; needs kwazi_manage_crm.
	 * @param string               $uuid  Group id.
	 * @param array<string, mixed> $data  label, sort_order.
	 */
	public function update_group( Actor $actor, string $uuid, array $data ): FieldGroup {
		$this->require( $actor, Capability::MANAGE_CRM );
		$group  = $this->group( $uuid );
		$errors = array();
		foreach ( $data as $name => $value ) {
			if ( 'label' === $name ) {
				$group->label = $this->label( $value );
			} elseif ( 'sort_order' === $name ) {
				$order = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
				if ( false === $order ) {
					$errors['sort_order'] = 'invalid';
				} else {
					$group->sort_order = $order;
				}
			} else {
				$errors[ $name ] = 'entity' === $name ? 'immutable' : 'unknown_field';
			}
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}

		$this->fields->update_group( $group );
		$this->events->dispatch( 'field_group_updated', array( $group, $actor ) );
		return $group;
	}

	/**
	 * Removes a group. Its fields stay and lose their group.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_crm.
	 * @param string $uuid  Group id.
	 */
	public function delete_group( Actor $actor, string $uuid ): void {
		$this->require( $actor, Capability::MANAGE_CRM );
		$group = $this->group( $uuid );
		$this->fields->delete_group( (int) $group->id );
		$this->events->dispatch( 'field_group_deleted', array( $group, $actor ) );
	}

	/**
	 * Active fields of an entity, for internal use (forms, imports).
	 *
	 * @param string $entity contact or organization.
	 * @return Field[]
	 */
	public function fields( string $entity ): array {
		return $this->fields->all( $entity, false );
	}

	/**
	 * Values by field key, including archived fields. Choices come back as arrays.
	 *
	 * @param string $entity contact or organization.
	 * @param int[]  $ids    Internal entity ids.
	 * @return array<int, array<string, mixed>>
	 */
	public function values_for( string $entity, array $ids ): array {
		if ( array() === $ids ) {
			return array();
		}
		$by_id = array();
		foreach ( $this->fields->all( $entity, true ) as $field ) {
			$by_id[ (int) $field->id ] = $field;
		}

		$out = array();
		foreach ( $this->fields->values( $entity, $ids ) as $entity_id => $values ) {
			foreach ( $values as $field_id => $value ) {
				if ( isset( $by_id[ $field_id ] ) ) {
					$field                                  = $by_id[ $field_id ];
					$out[ $entity_id ][ $field->field_key ] = 'choices' === $field->type ? json_decode( $value, true ) : $value;
				}
			}
		}
		return $out;
	}

	/**
	 * Validates custom field input before anything is written.
	 *
	 * @param string $entity contact or organization.
	 * @param mixed  $input  Field key => raw value.
	 * @return array<string, array{0: Field, 1: string|null}> Field key => [field, clean value or null to clear].
	 *
	 * @throws ValidationException On unknown keys or invalid values.
	 */
	public function validate( string $entity, mixed $input ): array {
		if ( ! is_array( $input ) ) {
			ValidationException::raise( array( 'fields' => 'invalid' ) );
		}

		$by_key = array();
		foreach ( $this->fields->all( $entity, false ) as $field ) {
			$by_key[ $field->field_key ] = $field;
		}

		$clean  = array();
		$errors = array();
		foreach ( $input as $key => $value ) {
			if ( ! isset( $by_key[ $key ] ) ) {
				$errors[ 'fields.' . $key ] = 'unknown_field';
				continue;
			}
			try {
				$clean[ $key ] = array( $by_key[ $key ], $this->clean( $by_key[ $key ], $value ) );
			} catch ( \InvalidArgumentException $e ) {
				$errors[ 'fields.' . $key ] = $e->getMessage();
			}
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}
		return $clean;
	}

	/**
	 * Writes validated values in the given mode.
	 *
	 * @param string                                         $entity    contact or organization.
	 * @param int                                            $entity_id Internal entity id.
	 * @param array<string, array{0: Field, 1: string|null}> $validated From validate().
	 * @param string                                         $mode      fill_empty or overwrite.
	 * @return array<string, array{0: mixed, 1: mixed}> Changes as "fields.key" => [old, new].
	 */
	public function apply( string $entity, int $entity_id, array $validated, string $mode ): array {
		if ( array() === $validated ) {
			return array();
		}
		$current = $this->fields->values( $entity, array( $entity_id ) )[ $entity_id ] ?? array();
		$write   = array();
		$changes = array();
		foreach ( $validated as $key => [ $field, $new ] ) {
			$old = $current[ (int) $field->id ] ?? null;
			if ( 'choices' === $field->type && 'fill_empty' === $mode && null !== $old && '' !== $old ) {
				// Choices are added, never replaced: someone who fills in a form again keeps the earlier ones.
				$new = (string) json_encode( array_values( array_unique( array_merge( self::choices( $old ), self::choices( $new ) ) ) ), JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Domain layer is WordPress-free (B13).
			} elseif ( 'fill_empty' === $mode && null !== $old && '' !== $old ) {
				continue;
			}
			if ( $old === $new ) {
				continue;
			}
			$write[ (int) $field->id ] = $new;
			// Choices as lists, as the REST API shows them, not as the JSON text they are stored as.
			$changes[ 'fields.' . $key ] = 'choices' === $field->type
				? array( null === $old ? null : self::choices( $old ), null === $new ? null : self::choices( $new ) )
				: array( $old, $new );
		}
		$this->fields->save_values( $entity, $entity_id, $write );
		return $changes;
	}

	/**
	 * Stored choices (JSON text) as a list.
	 *
	 * @param string|null $stored Stored value.
	 * @return string[]
	 */
	private static function choices( ?string $stored ): array {
		$list = json_decode( (string) $stored, true );
		return is_array( $list ) ? array_values( array_map( 'strval', $list ) ) : array();
	}

	/**
	 * Throws when the actor lacks a capability.
	 *
	 * @param Actor  $actor      Actor.
	 * @param string $capability Capability.
	 */
	private function require( Actor $actor, string $capability ): void {
		if ( ! $this->permissions->can( $actor, $capability ) ) {
			ForbiddenException::raise( $capability );
		}
	}

	/**
	 * Throws on an entity without custom fields.
	 *
	 * @param string $entity Entity name.
	 */
	private function assert_entity( string $entity ): void {
		if ( ! isset( self::ENTITIES[ $entity ] ) ) {
			ValidationException::raise( array( 'entity' => 'invalid' ) );
		}
	}

	/**
	 * A field by public id.
	 *
	 * @param string $uuid Field id.
	 */
	private function field( string $uuid ): Field {
		return $this->fields->by_uuid( $uuid ) ?? NotFoundException::raise( 'field' );
	}

	/**
	 * A group by public id.
	 *
	 * @param string $uuid Group id.
	 */
	private function group( string $uuid ): FieldGroup {
		return $this->fields->group_by_uuid( $uuid ) ?? NotFoundException::raise( 'field_group' );
	}

	/**
	 * A required single-line label.
	 *
	 * @param mixed $value Raw label.
	 */
	private function label( mixed $value ): string {
		try {
			$label = Input::line( $value, 190 );
		} catch ( \InvalidArgumentException $e ) {
			ValidationException::raise( array( 'label' => $e->getMessage() ) );
		}
		if ( '' === $label ) {
			ValidationException::raise( array( 'label' => 'required' ) );
		}
		return $label;
	}

	/**
	 * Whether the field type has a list of choices.
	 *
	 * @param Field $field Field.
	 */
	private function has_choices( Field $field ): bool {
		return in_array( $field->type, array( 'dropdown', 'choices' ), true );
	}

	/**
	 * Writes editable settings onto a field.
	 *
	 * @param Field                $field Field.
	 * @param array<string, mixed> $data  Raw settings.
	 * @return array<string, string> Errors by setting.
	 */
	private function apply_settings( Field $field, array $data ): array {
		$errors = array();
		foreach ( $data as $name => $value ) {
			switch ( $name ) {
				case 'label':
					try {
						$field->label = $this->label( $value );
					} catch ( ValidationException $e ) {
						$errors['label'] = (string) $e->details['label'];
					}
					break;
				case 'options':
					try {
						$field->options = $this->has_choices( $field ) ? $this->clean_options( $value ) : array();
					} catch ( ValidationException $e ) {
						$errors['options'] = (string) $e->details['options'];
					}
					break;
				case 'group':
					$group = ( null === $value || '' === $value ) ? null : $this->fields->group_by_uuid( (string) $value );
					if ( null !== $value && '' !== $value && ( null === $group || $group->entity !== $field->entity ) ) {
						$errors['group'] = 'invalid';
						break;
					}
					$field->group_id   = $group?->id;
					$field->group_uuid = $group?->uuid;
					break;
				case 'sort_order':
					$order = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
					if ( false === $order ) {
						$errors['sort_order'] = 'invalid';
					} else {
						$field->sort_order = $order;
					}
					break;
				case 'show_in_list':
				case 'archived':
					$bool = is_bool( $value ) ? $value : filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
					if ( null === $bool ) {
						$errors[ $name ] = 'invalid';
					} elseif ( 'show_in_list' === $name ) {
						$field->show_in_list = $bool;
					} else {
						$field->archived_at = $bool ? ( $field->archived_at ?? gmdate( 'Y-m-d H:i:s' ) ) : null;
					}
					break;
				case 'source':
				case 'type':
				case 'entity':
				case 'key':
				case 'field_key':
					if ( null !== $field->id ) {
						$errors[ $name ] = 'immutable';
						// Set once, on create.
					}
					break;
				default:
					$errors[ $name ] = 'unknown_field';
			}//end switch
		}//end foreach
		return $errors;
	}

	/**
	 * One value, normalised for its type. Empty input means "clear".
	 *
	 * @param Field $field Field definition.
	 * @param mixed $value Raw value.
	 *
	 * @throws \InvalidArgumentException With an error code.
	 */
	private function clean( Field $field, mixed $value ): ?string {
		if ( null === $value || '' === $value || array() === $value ) {
			return null;
		}

		switch ( $field->type ) {
			case 'long_text':
				return Input::text( $value, 65535 );
			case 'email':
				return Input::email( $value );
			case 'phone':
				return Input::phone( $value );
			case 'url':
				return Input::url( $value );
			case 'number':
				$value = Input::line( $value, 50 );
				if ( ! is_numeric( $value ) ) {
					throw new \InvalidArgumentException( 'invalid_number' );
				}
				return $value;
			case 'date':
				$value = Input::line( $value, 10 );
				$date  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
				if ( false === $date || $date->format( 'Y-m-d' ) !== $value ) {
					throw new \InvalidArgumentException( 'invalid_date' );
				}
				return $value;
			case 'dropdown':
				$value = Input::line( $value, 190 );
				if ( ! in_array( $value, $field->options, true ) ) {
					throw new \InvalidArgumentException( 'invalid_option' );
				}
				return $value;
			case 'choices':
				$values = array_values( array_unique( array_map( static fn( $v ) => Input::line( $v, 190 ), (array) $value ) ) );
				if ( array_diff( $values, $field->options ) ) {
					throw new \InvalidArgumentException( 'invalid_option' );
				}
				return (string) json_encode( $values, JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Domain layer is WordPress-free (B13).
			case 'checkbox':
				$bool = filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
				if ( null === $bool ) {
					throw new \InvalidArgumentException( 'invalid_checkbox' );
				}
				return $bool ? '1' : '0';
			default:
				return Input::line( $value, 255 );
		}//end switch
	}

	/**
	 * Unique, non-empty list of choices.
	 *
	 * @param mixed $options Raw options.
	 * @return string[]
	 *
	 * @throws ValidationException On invalid options.
	 */
	private function clean_options( mixed $options ): array {
		try {
			$clean = array_map( static fn( $option ) => Input::line( $option, 190 ), is_array( $options ) ? $options : array() );
		} catch ( \InvalidArgumentException $e ) {
			ValidationException::raise( array( 'options' => $e->getMessage() ) );
		}
		return array_values( array_unique( array_filter( $clean, static fn( string $option ) => '' !== $option ) ) );
	}

	/**
	 * Key from the label, never equal to a built-in property or another field (archived included).
	 *
	 * @param string  $entity   contact or organization.
	 * @param string  $label    Label.
	 * @param Field[] $existing All fields of the entity.
	 */
	private function unique_key( string $entity, string $label, array $existing ): string {
		$taken = array_merge(
			array_keys( get_class_vars( self::ENTITIES[ $entity ] ) ),
			array_map( static fn( Field $field ) => $field->field_key, $existing )
		);
		$base  = Input::slug( $label, '_' );
		$base  = '' === $base ? 'field' : $base;
		$key   = $base;
		$n     = 1;
		while ( in_array( $key, $taken, true ) ) {
			$key = $base . '_' . ( ++$n );
		}
		return $key;
	}
}

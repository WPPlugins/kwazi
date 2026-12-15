<?php
/**
 * Port: field definitions and values.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Field;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores fields and their values.
 */
interface FieldRepository {

	/**
	 * Inserts and sets the id.
	 *
	 * @param Field $field New field.
	 */
	public function insert( Field $field ): Field;

	/**
	 * Saves a definition.
	 *
	 * @param Field $field Existing field.
	 */
	public function update( Field $field ): void;

	/**
	 * By public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function by_uuid( string $uuid ): ?Field;

	/**
	 * Fields of an entity in display order.
	 *
	 * @param string $entity           contact or organization.
	 * @param bool   $include_archived Include archived fields.
	 * @return Field[]
	 */
	public function all( string $entity, bool $include_archived ): array;

	/**
	 * Stored values.
	 *
	 * @param string $entity contact or organization.
	 * @param int[]  $ids    Internal entity ids.
	 * @return array<int, array<int, string>> Entity id => field id => value.
	 */
	public function values( string $entity, array $ids ): array;

	/**
	 * How many records hold at least one of these options (a dropdown value or one of the choices).
	 *
	 * @param Field    $field   Dropdown or choices field.
	 * @param string[] $options Options.
	 */
	public function count_using( Field $field, array $options ): int;

	/**
	 * Writes values; null removes a value.
	 *
	 * @param string                  $entity    contact or organization.
	 * @param int                     $entity_id Internal entity id.
	 * @param array<int, string|null> $values    Field id => value.
	 */
	public function save_values( string $entity, int $entity_id, array $values ): void;

	/**
	 * Groups of an entity in display order.
	 *
	 * @param string $entity contact or organization.
	 * @return FieldGroup[]
	 */
	public function groups( string $entity ): array;

	/**
	 * Group by public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function group_by_uuid( string $uuid ): ?FieldGroup;

	/**
	 * Inserts a group and sets its id.
	 *
	 * @param FieldGroup $group New group.
	 */
	public function insert_group( FieldGroup $group ): FieldGroup;

	/**
	 * Saves a group.
	 *
	 * @param FieldGroup $group Existing group.
	 */
	public function update_group( FieldGroup $group ): void;

	/**
	 * Deletes a group; its fields lose their group.
	 *
	 * @param int $id Internal id.
	 */
	public function delete_group( int $id ): void;
}

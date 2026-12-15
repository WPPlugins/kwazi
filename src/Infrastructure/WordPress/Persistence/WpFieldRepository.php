<?php
/**
 * Field library and field values in the Kwazi tables.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Field\Field;
use Kwazi\Domain\Field\FieldGroup;
use Kwazi\Domain\Field\FieldRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables; there is no WordPress API or object cache for them.
// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN() lists and WHERE clauses: placeholders and arguments are built together (covered by integration tests).

/**
 * WordPress implementation of the FieldRepository port.
 */
final class WpFieldRepository implements FieldRepository {

	/**
	 * Inserts and sets the id.
	 *
	 * @param Field $field New field.
	 *
	 * @throws \RuntimeException When the database refuses the row.
	 */
	public function insert( Field $field ): Field {
		global $wpdb;
		if ( false === $wpdb->insert( $wpdb->prefix . 'kwazi_fields', $this->row( $field ) ) ) {
			throw new \RuntimeException( 'Could not save the field.' );
		}
		$field->id = (int) $wpdb->insert_id;
		return $field;
	}

	/**
	 * Saves a definition.
	 *
	 * @param Field $field Existing field.
	 *
	 * @throws \RuntimeException When the database refuses the row.
	 */
	public function update( Field $field ): void {
		global $wpdb;
		if ( false === $wpdb->update( $wpdb->prefix . 'kwazi_fields', $this->row( $field ), array( 'id' => $field->id ) ) ) {
			throw new \RuntimeException( 'Could not save the field.' );
		}
	}

	/**
	 * By public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function by_uuid( string $uuid ): ?Field {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT f.*, g.uuid AS group_uuid FROM %i f LEFT JOIN %i g ON g.id = f.group_id WHERE f.uuid = %s', $wpdb->prefix . 'kwazi_fields', $wpdb->prefix . 'kwazi_field_groups', $uuid ), ARRAY_A );
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Fields of an entity in display order.
	 *
	 * @param string $entity           contact or organization.
	 * @param bool   $include_archived Include archived fields.
	 * @return Field[]
	 */
	public function all( string $entity, bool $include_archived ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT f.*, g.uuid AS group_uuid FROM %i f LEFT JOIN %i g ON g.id = f.group_id WHERE f.entity = %s AND (%d = 1 OR f.archived_at IS NULL) ORDER BY f.sort_order, f.id',
				$wpdb->prefix . 'kwazi_fields',
				$wpdb->prefix . 'kwazi_field_groups',
				$entity,
				$include_archived ? 1 : 0
			),
			ARRAY_A
		);
		return array_map( array( $this, 'hydrate' ), $rows );
	}

	/**
	 * Stored values.
	 *
	 * @param string $entity contact or organization.
	 * @param int[]  $ids    Internal entity ids.
	 * @return array<int, array<int, string>>
	 */
	public function values( string $entity, array $ids ): array {
		global $wpdb;
		if ( array() === $ids ) {
			return array();
		}
		$ids  = array_map( 'intval', $ids );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT entity_id, field_id, value FROM %i WHERE entity = %s AND entity_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders only.
				$wpdb->prefix . 'kwazi_field_values',
				$entity,
				...$ids
			)
		);

		$values = array();
		foreach ( $rows as $row ) {
			$values[ (int) $row->entity_id ][ (int) $row->field_id ] = (string) $row->value;
		}
		return $values;
	}

	/**
	 * Moves the values of one record to another when they merge: empty values of the kept record are filled,
	 * the other values of the disappearing record are dropped. Part of a merge transaction.
	 *
	 * @param string $entity   contact or organization.
	 * @param int    $keep_id  Internal id of the kept record.
	 * @param int    $other_id Internal id of the record that disappears.
	 */
	public static function merge_values( string $entity, int $keep_id, int $other_id ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'kwazi_field_values';
		// The derived table names the incoming value "v", so "value" below can only mean the kept one.
		Transaction::check( $wpdb->query( $wpdb->prepare( "INSERT INTO %i (entity, entity_id, field_id, value) SELECT * FROM (SELECT entity, %d AS entity_id, field_id, value AS v FROM %i WHERE entity = %s AND entity_id = %d) AS src ON DUPLICATE KEY UPDATE value = IF(value IS NULL OR value = '', src.v, value)", $table, $keep_id, $table, $entity, $other_id ) ) );
		Transaction::check(
			$wpdb->delete(
				$table,
				array(
					'entity'    => $entity,
					'entity_id' => $other_id,
				)
			)
		);
	}

	/**
	 * How many records hold at least one of these options (a dropdown value or one of the choices).
	 *
	 * @param Field    $field   Dropdown or choices field.
	 * @param string[] $options Options.
	 */
	public function count_using( Field $field, array $options ): int {
		global $wpdb;
		// ponytail: reads every value of the field once; a JSON query when fields reach six-figure records.
		$values = $wpdb->get_col( $wpdb->prepare( "SELECT value FROM %i WHERE field_id = %d AND value <> ''", $wpdb->prefix . 'kwazi_field_values', $field->id ) );
		$count  = 0;
		foreach ( $values as $value ) {
			$held   = 'choices' === $field->type ? array_map( 'strval', (array) json_decode( (string) $value, true ) ) : array( (string) $value );
			$count += array() === array_intersect( $held, $options ) ? 0 : 1;
		}
		return $count;
	}

	/**
	 * Writes values; null removes a value.
	 *
	 * @param string                  $entity    contact or organization.
	 * @param int                     $entity_id Internal entity id.
	 * @param array<int, string|null> $values    Field id => value.
	 */
	public function save_values( string $entity, int $entity_id, array $values ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'kwazi_field_values';
		foreach ( $values as $field_id => $value ) {
			$key = array(
				'entity'    => $entity,
				'entity_id' => $entity_id,
				'field_id'  => $field_id,
			);
			if ( null === $value ) {
				$wpdb->delete( $table, $key );
			} else {
				$wpdb->replace( $table, $key + array( 'value' => $value ) );
			}
		}
	}

	/**
	 * Groups of an entity in display order.
	 *
	 * @param string $entity contact or organization.
	 * @return FieldGroup[]
	 */
	public function groups( string $entity ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE entity = %s ORDER BY sort_order, id', $wpdb->prefix . 'kwazi_field_groups', $entity ), ARRAY_A );
		return array_map( array( $this, 'hydrate_group' ), $rows );
	}

	/**
	 * Group by public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function group_by_uuid( string $uuid ): ?FieldGroup {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE uuid = %s', $wpdb->prefix . 'kwazi_field_groups', $uuid ), ARRAY_A );
		return $row ? $this->hydrate_group( $row ) : null;
	}

	/**
	 * Inserts a group and sets its id.
	 *
	 * @param FieldGroup $group New group.
	 *
	 * @throws \RuntimeException When the database refuses the row.
	 */
	public function insert_group( FieldGroup $group ): FieldGroup {
		global $wpdb;
		if ( false === $wpdb->insert( $wpdb->prefix . 'kwazi_field_groups', $this->group_row( $group ) ) ) {
			throw new \RuntimeException( 'Could not save the field group.' );
		}
		$group->id = (int) $wpdb->insert_id;
		return $group;
	}

	/**
	 * Saves a group.
	 *
	 * @param FieldGroup $group Existing group.
	 *
	 * @throws \RuntimeException When the database refuses the row.
	 */
	public function update_group( FieldGroup $group ): void {
		global $wpdb;
		if ( false === $wpdb->update( $wpdb->prefix . 'kwazi_field_groups', $this->group_row( $group ), array( 'id' => $group->id ) ) ) {
			throw new \RuntimeException( 'Could not save the field group.' );
		}
	}

	/**
	 * Deletes a group; its fields lose their group.
	 *
	 * @param int $id Internal id.
	 */
	public function delete_group( int $id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET group_id = NULL WHERE group_id = %d', $wpdb->prefix . 'kwazi_fields', $id ) );
		$wpdb->delete( $wpdb->prefix . 'kwazi_field_groups', array( 'id' => $id ) );
	}

	/**
	 * Column values of a group.
	 *
	 * @param FieldGroup $group Group.
	 * @return array<string, mixed>
	 */
	private function group_row( FieldGroup $group ): array {
		return array(
			'uuid'       => $group->uuid,
			'entity'     => $group->entity,
			'label'      => $group->label,
			'sort_order' => $group->sort_order,
		);
	}

	/**
	 * Row to group.
	 *
	 * @param array<string, mixed> $row Database row.
	 */
	private function hydrate_group( array $row ): FieldGroup {
		$group             = new FieldGroup();
		$group->id         = (int) $row['id'];
		$group->uuid       = $row['uuid'];
		$group->entity     = $row['entity'];
		$group->label      = $row['label'];
		$group->sort_order = (int) $row['sort_order'];
		return $group;
	}

	/**
	 * Column values of a field.
	 *
	 * @param Field $field Field.
	 * @return array<string, mixed>
	 */
	private function row( Field $field ): array {
		return array(
			'uuid'         => $field->uuid,
			'entity'       => $field->entity,
			'field_key'    => $field->field_key,
			'label'        => $field->label,
			'type'         => $field->type,
			'options'      => wp_json_encode( $field->options ),
			'group_id'     => $field->group_id,
			'sort_order'   => $field->sort_order,
			'source'       => $field->source,
			'show_in_list' => $field->show_in_list ? 1 : 0,
			'archived_at'  => $field->archived_at,
			'created_at'   => $field->created_at,
		);
	}

	/**
	 * Row to field.
	 *
	 * @param array<string, mixed> $row Database row.
	 */
	private function hydrate( array $row ): Field {
		$field               = new Field();
		$field->id           = (int) $row['id'];
		$field->uuid         = $row['uuid'];
		$field->entity       = $row['entity'];
		$field->field_key    = $row['field_key'];
		$field->label        = $row['label'];
		$field->type         = $row['type'];
		$field->options      = (array) json_decode( (string) $row['options'], true );
		$field->group_id     = null === $row['group_id'] ? null : (int) $row['group_id'];
		$field->group_uuid   = $row['group_uuid'] ?? null;
		$field->sort_order   = (int) $row['sort_order'];
		$field->source       = $row['source'];
		$field->show_in_list = (bool) $row['show_in_list'];
		$field->archived_at  = $row['archived_at'];
		$field->created_at   = $row['created_at'];
		return $field;
	}
}

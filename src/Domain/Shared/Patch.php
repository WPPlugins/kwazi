<?php
/**
 * Applies validated values to an entity in one of the two update modes.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Update modes: fill_empty (default, never overwrites) and overwrite.
 */
final class Patch {

	public const MODES = array( 'fill_empty', 'overwrite' );

	/**
	 * Which values would change, as name => [old, new].
	 *
	 * @param object               $entity Entity with public properties.
	 * @param array<string, mixed> $values Validated new values.
	 * @param string               $mode   fill_empty or overwrite.
	 * @return array<string, array{0: mixed, 1: mixed}>
	 */
	public static function changes( object $entity, array $values, string $mode ): array {
		$changes = array();
		foreach ( $values as $name => $new ) {
			$old = $entity->$name;
			if ( $old === $new || ( 'fill_empty' === $mode && ! self::is_empty( $old ) ) ) {
				continue;
			}
			$changes[ $name ] = array( $old, $new );
		}
		return $changes;
	}

	/**
	 * Values of another record that differ from a filled-in value of this one: what a merge does not take over.
	 * Custom fields come back as "fields.key".
	 *
	 * @param object               $entity       Kept entity.
	 * @param array<string, mixed> $values       Standard values of the other record.
	 * @param array<string, mixed> $fields       Custom field values of the kept entity, by key.
	 * @param array<string, mixed> $other_fields Custom field values of the other record, by key.
	 * @return array<string, mixed>
	 */
	public static function differences( object $entity, array $values, array $fields, array $other_fields ): array {
		$out = array();
		foreach ( $values as $name => $value ) {
			if ( ! self::is_empty( $value ) && ! self::is_empty( $entity->$name ) && $value !== $entity->$name ) {
				$out[ $name ] = $value;
			}
		}
		foreach ( $other_fields as $key => $value ) {
			if ( ! self::is_empty( $value ) && ! self::is_empty( $fields[ $key ] ?? null ) && $value !== $fields[ $key ] ) {
				$out[ 'fields.' . $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Writes the new side of each change onto the entity.
	 *
	 * @param object                                   $entity  Entity.
	 * @param array<string, array{0: mixed, 1: mixed}> $changes From changes().
	 */
	public static function write( object $entity, array $changes ): void {
		foreach ( $changes as $name => $change ) {
			$entity->$name = $change[1];
		}
	}

	/**
	 * Throws on an unknown mode.
	 *
	 * @param string $mode Mode from the client.
	 *
	 * @throws ValidationException On an unknown mode.
	 */
	public static function assert_mode( string $mode ): void {
		if ( ! in_array( $mode, self::MODES, true ) ) {
			ValidationException::raise( array( 'mode' => 'invalid' ) );
		}
	}

	/**
	 * Null, '' and [] count as empty.
	 *
	 * @param mixed $value Value.
	 */
	public static function is_empty( mixed $value ): bool {
		return null === $value || '' === $value || array() === $value;
	}
}

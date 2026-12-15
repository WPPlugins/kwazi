<?php
/**
 * Import jobs in the Kwazi imports table.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Import\Import;
use Kwazi\Domain\Import\ImportRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables; there is no WordPress API or object cache for them.

/**
 * WordPress implementation of the ImportRepository port.
 * Headers and preview are kept in the mapping and options JSON columns.
 */
final class WpImportRepository implements ImportRepository {

	/**
	 * Inserts and sets the id.
	 *
	 * @param Import $import New import.
	 *
	 * @throws \RuntimeException When the database refuses the row.
	 */
	public function insert( Import $import ): Import {
		global $wpdb;
		if ( false === $wpdb->insert( $wpdb->prefix . 'kwazi_imports', $this->row( $import ) ) ) {
			throw new \RuntimeException( 'Could not save the import.' );
		}
		$import->id = (int) $wpdb->insert_id;
		return $import;
	}

	/**
	 * Saves an import.
	 *
	 * @param Import $import Existing import.
	 *
	 * @throws \RuntimeException When the database refuses the row.
	 */
	public function update( Import $import ): void {
		global $wpdb;
		// The file is stored once, on insert; a save only removes it, when the import is done.
		$row = $this->row( $import );
		unset( $row['csv'] );
		if ( 'done' === $import->status ) {
			$row['csv'] = null;
		}
		if ( false === $wpdb->update( $wpdb->prefix . 'kwazi_imports', $row, array( 'id' => $import->id ) ) ) {
			throw new \RuntimeException( 'Could not save the import.' );
		}
	}

	/**
	 * By public id.
	 *
	 * @param string $uuid      Public id.
	 * @param bool   $with_file Load the file into $csv.
	 */
	public function by_uuid( string $uuid, bool $with_file = false ): ?Import {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, uuid, user_id, status, file_name, IF( %d, csv, NULL ) AS csv, mapping, options, totals, errors, created_at, finished_at FROM %i WHERE uuid = %s', (int) $with_file, $wpdb->prefix . 'kwazi_imports', $uuid ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$mapping = (array) json_decode( (string) $row['mapping'], true );
		$options = (array) json_decode( (string) $row['options'], true );

		$import              = new Import();
		$import->id          = (int) $row['id'];
		$import->uuid        = $row['uuid'];
		$import->user_id     = (int) $row['user_id'];
		$import->status      = $row['status'];
		$import->file_name   = $row['file_name'];
		$import->csv         = $row['csv'];
		$import->headers     = $mapping['headers'] ?? array();
		$import->mapping     = $mapping['targets'] ?? array();
		$import->preview     = $options['preview'] ?? array();
		$import->options     = $options['settings'] ?? array();
		$import->totals      = (array) json_decode( (string) $row['totals'], true );
		$import->errors      = (array) json_decode( (string) $row['errors'], true );
		$import->created_at  = $row['created_at'];
		$import->finished_at = $row['finished_at'];
		return $import;
	}

	/**
	 * Deletes imports uploaded before a moment, and unfinished ones uploaded before an earlier cut-off.
	 *
	 * @param string $before            UTC datetime.
	 * @param string $unfinished_before UTC datetime.
	 */
	public function purge( string $before, string $unfinished_before ): int {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE created_at < %s OR ( status <> 'done' AND created_at < %s )", $wpdb->prefix . 'kwazi_imports', $before, $unfinished_before ) );
	}

	/**
	 * Deletes imports whose file, preview or error report contains a text.
	 *
	 * @param string $text Text to look for.
	 */
	public function delete_mentioning( string $text ): int {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $text ) . '%';
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE csv LIKE %s OR options LIKE %s OR errors LIKE %s', $wpdb->prefix . 'kwazi_imports', $like, $like, $like ) );
	}

	/**
	 * Column values of an import.
	 *
	 * @param Import $import Import.
	 * @return array<string, mixed>
	 */
	private function row( Import $import ): array {
		return array(
			'uuid'        => $import->uuid,
			'user_id'     => $import->user_id,
			'status'      => $import->status,
			'file_name'   => $import->file_name,
			'csv'         => $import->csv,
			'mapping'     => wp_json_encode(
				array(
					'headers' => $import->headers,
					'targets' => $import->mapping,
				)
			),
			'options'     => wp_json_encode(
				array(
					'settings' => $import->options,
					'preview'  => $import->preview,
				)
			),
			'totals'      => wp_json_encode( $import->totals ),
			'errors'      => wp_json_encode( $import->errors ),
			'created_at'  => $import->created_at,
			'finished_at' => $import->finished_at,
		);
	}
}

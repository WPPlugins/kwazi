<?php
/**
 * CSV import and export abilities.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Abilities;

use Kwazi\Domain\Contact\ContactQuery;
use Kwazi\Domain\Organization\OrganizationQuery;
use Kwazi\Domain\Import\ImportService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Infrastructure\WordPress\ImportRunner;
use Kwazi\Infrastructure\WordPress\Rest\Json;
use Kwazi\Infrastructure\WordPress\Rest\JsonSchema as S;
use Kwazi\Infrastructure\WordPress\Rest\Rest;
use Kwazi\Infrastructure\WordPress\Team;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Definitions for Abilities::add().
 */
final class ImportAbilities {

	/**
	 * Seconds start-import keeps processing before it returns and leaves the rest to the background.
	 */
	private const TIME_BUDGET = 20;

	/**
	 * Ability definitions by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		$id     = array( 'id' => S::id() );
		$import = S::import();

		return array(
			'kwazi/export-contacts'      => array(
				'label'       => __( 'Export contacts', 'kwazi' ),
				'description' => __( 'Exports the contacts matching the filters as CSV text (UTF-8, header row first), with the same filters as kwazi/find-contacts. Only contacts the user may see are included.', 'kwazi' ),
				'capability'  => Capability::EXPORT_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input(
					array(
						'search'        => S::string( 100 ),
						'status'        => S::contact()['properties']['status'],
						'marketing'     => S::contact()['properties']['marketing'],
						'tag'           => S::string( 100 ),
						'owner_user_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'organization'  => S::id(),
						'created_since' => array(
							'type'   => 'string',
							'format' => 'date-time',
						),
						'ids'           => array(
							'type'        => 'array',
							'items'       => S::id(),
							'maxItems'    => 100,
							'description' => 'Only these contacts (ids), e.g. a selection.',
						),
						'separator'     => array(
							'type'    => 'string',
							'enum'    => array( ',', ';' ),
							'default' => ',',
						),
					)
				),
				'output'      => S::object(
					array(
						'csv'   => S::string(),
						'count' => array( 'type' => 'integer' ),
					)
				),
				'run'         => static function ( array $in, Actor $actor ) {
					$query                = new ContactQuery();
					$query->search        = $in['search'] ?? null;
					$query->status        = $in['status'] ?? null;
					$query->marketing     = $in['marketing'] ?? null;
					$query->tag           = $in['tag'] ?? null;
					$query->owner_user_id = $in['owner_user_id'] ?? null;
					$query->organization  = $in['organization'] ?? null;
					$query->created_since = Rest::utc( $in['created_since'] ?? null );
					$query->ids           = $in['ids'] ?? null;
					return Plugin::services()->exporter()->csv( $actor, $query, (string) ( $in['separator'] ?? ',' ), array_column( Team::members(), 'name', 'id' ) );
				},
			),
			'kwazi/export-organizations' => array(
				'label'       => __( 'Export organizations', 'kwazi' ),
				'description' => __( 'Exports the organizations matching the filters as CSV text (UTF-8, header row first): name, VAT number, contact details, address, owner, number of linked contacts and custom fields.', 'kwazi' ),
				'capability'  => Capability::EXPORT_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input(
					array(
						'search'        => S::string( 100 ),
						'owner_user_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'separator'     => array(
							'type'    => 'string',
							'enum'    => array( ',', ';' ),
							'default' => ',',
						),
					)
				),
				'output'      => S::object(
					array(
						'csv'   => S::string(),
						'count' => array( 'type' => 'integer' ),
					)
				),
				'run'         => static function ( array $in, Actor $actor ) {
					$query                = new OrganizationQuery();
					$query->search        = $in['search'] ?? null;
					$query->owner_user_id = $in['owner_user_id'] ?? null;
					return Plugin::services()->organization_exporter()->csv( $actor, $query, (string) ( $in['separator'] ?? ',' ), array_column( Team::members(), 'name', 'id' ) );
				},
			),
			'kwazi/create-import'        => array(
				'label'       => __( 'Upload a CSV import', 'kwazi' ),
				'description' => __( 'Uploads CSV text (max. 5 MB, header row first) to import contacts. Nothing is imported yet: the result shows the columns, a guessed mapping and a preview. Check the mapping with the user, then call kwazi/start-import.', 'kwazi' ),
				'capability'  => Capability::IMPORT_CONTACTS,
				'kind'        => 'write',
				'input'       => S::input(
					array(
						'file_name' => S::string( 190 ),
						'csv'       => S::string( ImportService::MAX_BYTES ),
					),
					array( 'csv' )
				),
				'output'      => $import,
				'run'         => static fn( array $in, Actor $actor ) => Json::import( self::imports()->create( $actor, (string) ( $in['file_name'] ?? 'import.csv' ), $in['csv'] ) ),
			),
			'kwazi/get-import'           => array(
				'label'       => __( 'Get an import', 'kwazi' ),
				'description' => __( 'Returns the status, totals and first errors of a CSV import.', 'kwazi' ),
				'capability'  => Capability::IMPORT_CONTACTS,
				'kind'        => 'read',
				'input'       => S::input( $id, array( 'id' ) ),
				'output'      => $import,
				'run'         => static fn( array $in, Actor $actor ) => Json::import( self::imports()->get( $actor, $in['id'] ) ),
			),
			'kwazi/start-import'         => array(
				'label'       => __( 'Start an import', 'kwazi' ),
				'description' => __( 'Imports the rows of an uploaded CSV, optionally with a corrected mapping and options. duplicates: fill_empty (default; only fills empty values of an existing contact with the same email address), skip or overwrite. tag is added to every imported contact. Large files continue in the background; check with kwazi/get-import.', 'kwazi' ),
				'capability'  => Capability::IMPORT_CONTACTS,
				'kind'        => 'write',
				'input'       => S::input(
					$id + array(
						'mapping' => $import['properties']['mapping'],
						// As input: only the options that are given (the output always has both).
						'options' => S::input( $import['properties']['options']['properties'] ),
					),
					array( 'id' )
				),
				'output'      => $import,
				'run'         => static function ( array $in, Actor $actor ) {
					self::imports()->start( $actor, $in['id'], $in['mapping'] ?? null, $in['options'] ?? null );
					$until = time() + self::TIME_BUDGET;
					do {
						// Another request holds the import (a background batch): leave the rest to it.
						$ran     = ImportRunner::step( $in['id'] );
						$current = self::imports()->get( $actor, $in['id'] );
					} while ( $ran && 'running' === $current->status && time() < $until );
					return Json::import( $current );
				},
			),
		);
	}

	/**
	 * Import service.
	 */
	private static function imports(): ImportService {
		return Plugin::services()->imports();
	}
}

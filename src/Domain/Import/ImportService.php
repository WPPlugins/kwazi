<?php
/**
 * CSV import of contacts: upload, map columns, choose how to treat duplicates, process in batches.
 * Every row goes through ContactService with the importer's own rights and visibility.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Import;

use Kwazi\Domain\Contact\ContactService;
use Kwazi\Domain\Field\FieldService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\KwaziException;
use Kwazi\Domain\Shared\NotFoundException;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\PhoneNumber;
use Kwazi\Domain\Shared\Uuid;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Import use cases.
 */
final class ImportService {

	public const MAX_BYTES   = 5242880;
	public const BATCH_SIZE  = 200;
	private const MAX_ERRORS = 1000;
	private const STANDARD   = array( 'first_name', 'last_name', 'email', 'phone', 'status', 'source', 'tags', 'attribution.first.source', 'attribution.first.medium', 'attribution.first.campaign', 'attribution.last.source', 'attribution.last.medium', 'attribution.last.campaign' );
	private const DUPLICATES = array( 'fill_empty', 'skip', 'overwrite' );

	/**
	 * Wires the service.
	 *
	 * @param ImportRepository $imports     Storage.
	 * @param ContactService   $contacts    Contacts.
	 * @param FieldService     $fields      Custom fields.
	 * @param Permissions      $permissions Permission checks.
	 * @param Events           $events      Event bus.
	 * @param string           $country     Country of the business, for phone numbers.
	 */
	public function __construct(
		private readonly ImportRepository $imports,
		private readonly ContactService $contacts,
		private readonly FieldService $fields,
		private readonly Permissions $permissions,
		private readonly Events $events,
		private readonly string $country
	) {
	}

	/**
	 * Stores an uploaded CSV and guesses the column mapping.
	 *
	 * @param Actor  $actor     Actor; needs kwazi_import_contacts.
	 * @param string $file_name Original file name.
	 * @param string $csv       File contents (max. 5 MB).
	 */
	public function create( Actor $actor, string $file_name, string $csv ): Import {
		$this->require( $actor );
		if ( strlen( $csv ) > self::MAX_BYTES ) {
			ValidationException::raise( array( 'csv' => 'too_large' ) );
		}
		try {
			$parsed = Csv::parse( $csv );
		} catch ( \InvalidArgumentException $e ) {
			ValidationException::raise( array( 'csv' => $e->getMessage() ) );
		}
		if ( array() === $parsed['rows'] ) {
			ValidationException::raise( array( 'csv' => 'empty' ) );
		}

		$labels = array();
		foreach ( $this->fields->fields( 'contact' ) as $field ) {
			$labels[ $field->field_key ] = $field->label;
		}

		$import             = new Import();
		$import->uuid       = Uuid::v7();
		$import->user_id    = (int) $actor->user_id;
		$import->file_name  = $this->file_name( $file_name );
		$import->csv        = $csv;
		$import->headers    = $parsed['headers'];
		$import->mapping    = ColumnGuesser::guess( $parsed['headers'], $labels );
		$import->options    = array(
			'duplicates' => 'fill_empty',
			'tag'        => '',
			'delimiter'  => $parsed['delimiter'],
		);
		$import->preview    = array_slice( $parsed['rows'], 0, 5 );
		$import->totals     = array(
			'rows'      => count( $parsed['rows'] ),
			'processed' => 0,
			'created'   => 0,
			'updated'   => 0,
			'skipped'   => 0,
			'failed'    => 0,
		);
		$import->created_at = gmdate( 'Y-m-d H:i:s' );
		$this->imports->insert( $import );
		$this->events->dispatch( 'import_created', array( $import, $actor ) );
		return $import;
	}

	/**
	 * Sets the column mapping and options, before the import starts.
	 *
	 * @param Actor                 $actor   Actor; owner of the import or kwazi_manage_crm.
	 * @param string                $uuid    Import id.
	 * @param string[]              $mapping Target per column.
	 * @param array<string, string> $options duplicates (fill_empty, skip, overwrite), tag.
	 */
	public function configure( Actor $actor, string $uuid, array $mapping, array $options ): Import {
		$import = $this->owned( $actor, $uuid );
		if ( 'uploaded' !== $import->status ) {
			ValidationException::raise( array( 'status' => 'already_started' ) );
		}

		$allowed = array_merge( self::STANDARD, array_map( static fn( $field ) => 'fields.' . $field->field_key, $this->fields->fields( 'contact' ) ) );
		$mapping = array_values( array_map( 'strval', $mapping ) );
		$errors  = array();
		if ( count( $mapping ) !== count( $import->headers ) ) {
			$errors['mapping'] = 'invalid';
		}
		$targets = array_filter( $mapping, static fn( $target ) => '' !== $target );
		if ( array_diff( $targets, $allowed ) || count( $targets ) !== count( array_unique( $targets ) ) ) {
			$errors['mapping'] = 'invalid';
		}
		if ( isset( $options['duplicates'] ) && ! in_array( $options['duplicates'], self::DUPLICATES, true ) ) {
			$errors['duplicates'] = 'invalid';
		}
		$tag = $import->options['tag'];
		try {
			$tag = Input::line( $options['tag'] ?? $tag, 100 );
		} catch ( \InvalidArgumentException $e ) {
			$errors['tag'] = $e->getMessage();
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}

		$import->mapping               = $mapping;
		$import->options['duplicates'] = $options['duplicates'] ?? $import->options['duplicates'];
		$import->options['tag']        = $tag;
		$this->imports->update( $import );
		return $import;
	}

	/**
	 * Removes imports after 30 days, or after 7 when they never finished: file and error report hold personal data.
	 * Runs from cron.
	 *
	 * @param int $now Unix time.
	 * @return int Number of imports removed.
	 */
	public function purge( int $now ): int {
		return $this->imports->purge( gmdate( 'Y-m-d H:i:s', $now - 30 * 86400 ), gmdate( 'Y-m-d H:i:s', $now - 7 * 86400 ) );
	}

	/**
	 * Starts processing, with a corrected mapping or options first when given (as configure()).
	 * The platform runs the batches (process_batch) in the background.
	 *
	 * @param Actor                      $actor   Actor; owner of the import or kwazi_manage_crm.
	 * @param string                     $uuid    Import id.
	 * @param string[]|null              $mapping Target per column; null keeps the current one.
	 * @param array<string, string>|null $options duplicates, tag; null keeps the current ones.
	 */
	public function start( Actor $actor, string $uuid, ?array $mapping = null, ?array $options = null ): Import {
		$import = $this->owned( $actor, $uuid );
		if ( null !== $mapping || null !== $options ) {
			$import = $this->configure( $actor, $uuid, $mapping ?? $import->mapping, $options ?? array() );
		}
		if ( 'uploaded' === $import->status ) {
			if ( array() === array_filter( $import->mapping ) ) {
				ValidationException::raise( array( 'mapping' => 'required' ) );
			}
			$import->status = 'running';
			$this->imports->update( $import );
			$this->events->dispatch( 'import_started', array( $import, $actor ) );
		}
		return $import;
	}

	/**
	 * Processes the next batch of a running import, as the person who started it.
	 *
	 * @param string $uuid Import id.
	 * @param int    $size Rows per batch.
	 * @return bool Whether rows remain.
	 */
	public function process_batch( string $uuid, int $size = self::BATCH_SIZE ): bool {
		$import = $this->imports->by_uuid( $uuid, true );
		if ( null === $import || 'running' !== $import->status || null === $import->csv ) {
			return false;
		}
		// ponytail: re-parses the file per batch; fine for 5 MB, store parsed rows if files grow.
		$csv   = Csv::parse( $import->csv );
		$rows  = $csv['rows'];
		$actor = Actor::user( $import->user_id, 'import', mb_substr( $import->file_name, 0, 100 ) );
		$start = $import->totals['processed'];

		foreach ( array_slice( $rows, $start, $size ) as $offset => $row ) {
			$this->process_row( $import, $actor, $row, $csv['lines'][ $start + $offset ] );
			++$import->totals['processed'];
		}

		$more = $import->totals['processed'] < count( $rows );
		if ( ! $more ) {
			$import->status      = 'done';
			$import->finished_at = gmdate( 'Y-m-d H:i:s' );
			$import->csv         = null;
			$import->preview     = array();
		}
		$this->imports->update( $import );
		if ( ! $more ) {
			$this->events->dispatch( 'import_finished', array( $import ) );
		}
		return $more;
	}

	/**
	 * One import, for its owner or a manager.
	 *
	 * @param Actor  $actor Actor.
	 * @param string $uuid  Import id.
	 */
	public function get( Actor $actor, string $uuid ): Import {
		return $this->owned( $actor, $uuid );
	}

	/**
	 * Failed rows as CSV: line number, the original values, the reason.
	 *
	 * @param Actor  $actor Actor.
	 * @param string $uuid  Import id.
	 */
	public function error_report( Actor $actor, string $uuid ): string {
		$import = $this->owned( $actor, $uuid );
		$rows   = array( array_merge( array( 'Row' ), $import->headers, array( 'Error' ) ) );
		foreach ( $import->errors as $error ) {
			$rows[] = array_merge( array( $error['row'] ), $error['values'], array( $error['error'] ) );
		}
		return Csv::write( $rows, $import->options['delimiter'] ?? ',' );
	}

	/**
	 * Creates, updates or skips one row.
	 *
	 * @param Import   $import Import (totals and errors are updated).
	 * @param Actor    $actor  The importer, on the import channel.
	 * @param string[] $row    Values.
	 * @param int      $line   Line number in the file.
	 */
	private function process_row( Import $import, Actor $actor, array $row, int $line ): void {
		$data = $this->row_data( $import, $row );
		if ( array() === $data ) {
			++$import->totals['skipped'];
			return;
		}
		try {
			$match = $this->contacts->find_duplicates( $actor, $data['email'] ?? null )[0] ?? null;
			if ( null === $match ) {
				$this->contacts->create( $actor, $data );
				++$import->totals['created'];
			} elseif ( ! $match['visible'] ) {
				$this->fail( $import, $line, $row, 'exists_not_visible' );
			} elseif ( 'skip' === $import->options['duplicates'] ) {
				++$import->totals['skipped'];
			} else {
				$this->contacts->update( $actor, (string) $match['id'], $data, $import->options['duplicates'] );
				++$import->totals['updated'];
			}
		} catch ( KwaziException $e ) {
			$this->fail( $import, $line, $row, $this->describe( $e ) );
		}
	}

	/**
	 * Contact data from a row, following the mapping.
	 *
	 * @param Import   $import Import.
	 * @param string[] $row    Values.
	 * @return array<string, mixed>
	 */
	private function row_data( Import $import, array $row ): array {
		$data = array();
		foreach ( $import->mapping as $index => $target ) {
			$value = trim( (string) ( $row[ $index ] ?? '' ) );
			if ( '' === $target || '' === $value ) {
				continue;
			}
			if ( 'tags' === $target ) {
				$data['tags'] = array_values( array_filter( array_map( 'trim', (array) preg_split( '/[,;|]/', $value ) ) ) );
			} elseif ( str_starts_with( $target, 'fields.' ) ) {
				$data['fields'][ substr( $target, 7 ) ] = $value;
			} elseif ( str_starts_with( $target, 'attribution.' ) ) {
				// Origin (herkomst): the contact service checks it as any touch; a first one is never overwritten.
				[ , $touch, $key ]                     = explode( '.', $target, 3 );
				$data['attribution'][ $touch ][ $key ] = $value;
			} elseif ( 'phone' === $target ) {
				$data['phone'] = PhoneNumber::normalize( $value, $this->country );
			} elseif ( 'status' === $target ) {
				$data['status'] = strtolower( $value );
			} else {
				$data[ $target ] = $value;
			}
		}//end foreach
		if ( array() !== $data && '' !== $import->options['tag'] ) {
			$data['tags'][] = $import->options['tag'];
		}
		return $data;
	}

	/**
	 * Records a failed row (the first 1,000 are kept for the report).
	 *
	 * @param Import   $import Import.
	 * @param int      $line   Line number.
	 * @param string[] $row    Values.
	 * @param string   $error  Reason.
	 */
	private function fail( Import $import, int $line, array $row, string $error ): void {
		++$import->totals['failed'];
		if ( count( $import->errors ) < self::MAX_ERRORS ) {
			$import->errors[] = array(
				'row'    => $line,
				'error'  => $error,
				'values' => $row,
			);
		}
	}

	/**
	 * "email: invalid_email, phone: invalid_phone", or the error code.
	 *
	 * @param KwaziException $e Error.
	 */
	private function describe( KwaziException $e ): string {
		if ( ! $e instanceof ValidationException ) {
			return str_replace( 'kwazi_', '', $e->error_code() );
		}
		$parts = array();
		foreach ( $e->details as $field => $code ) {
			$parts[] = $field . ': ' . ( is_string( $code ) ? $code : 'invalid' );
		}
		return implode( ', ', $parts );
	}

	/**
	 * An import the actor may see: their own, or any for managers.
	 *
	 * @param Actor  $actor Actor.
	 * @param string $uuid  Import id.
	 */
	private function owned( Actor $actor, string $uuid ): Import {
		$this->require( $actor );
		$import = $this->imports->by_uuid( $uuid );
		if ( null === $import || ( $import->user_id !== $actor->user_id && ! $this->permissions->can( $actor, Capability::MANAGE_CRM ) ) ) {
			NotFoundException::raise( 'import' );
		}
		return $import;
	}

	/**
	 * Importing needs its own capability.
	 *
	 * @param Actor $actor Actor.
	 */
	private function require( Actor $actor ): void {
		if ( ! $this->permissions->can( $actor, Capability::IMPORT_CONTACTS ) ) {
			ForbiddenException::raise( Capability::IMPORT_CONTACTS );
		}
	}

	/**
	 * A safe file name for display: base name, no paths.
	 *
	 * @param string $name Original name.
	 */
	private function file_name( string $name ): string {
		try {
			$name = Input::line( basename( str_replace( '\\', '/', $name ) ), 190 );
		} catch ( \InvalidArgumentException $e ) {
			$name = '';
		}
		return '' === $name ? 'import.csv' : $name;
	}
}

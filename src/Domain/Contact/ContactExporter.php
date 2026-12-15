<?php
/**
 * Contacts as CSV, with the same filters and visibility as the list.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Contact;

use Kwazi\Domain\Field\FieldService;
use Kwazi\Domain\Import\Csv;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contact export.
 */
final class ContactExporter {

	/**
	 * Wires the exporter.
	 *
	 * @param ContactService $contacts    Contacts (visibility applies).
	 * @param FieldService   $fields      Custom fields.
	 * @param Permissions    $permissions Permission checks.
	 * @param Events         $events      Event bus.
	 */
	public function __construct(
		private readonly ContactService $contacts,
		private readonly FieldService $fields,
		private readonly Permissions $permissions,
		private readonly Events $events
	) {
	}

	/**
	 * Every contact matching the filters, formula-safe. Headers are English and import back as-is.
	 * ponytail: built in memory; stream it when exports pass ~50,000 contacts.
	 *
	 * @param Actor              $actor       Actor; needs kwazi_export_contacts.
	 * @param ContactQuery       $query       Filters (limit and cursor are ignored).
	 * @param string             $delimiter   , or ;.
	 * @param array<int, string> $owner_names User names by id.
	 * @return array{csv: string, count: int}
	 */
	public function csv( Actor $actor, ContactQuery $query, string $delimiter = ',', array $owner_names = array() ): array {
		if ( ! $this->permissions->can( $actor, Capability::EXPORT_CONTACTS ) ) {
			ForbiddenException::raise( Capability::EXPORT_CONTACTS );
		}
		$fields = $this->fields->fields( 'contact' );
		$rows   = array(
			array_merge(
				array( 'ID', 'First name', 'Last name', 'Email', 'Phone', 'Status', 'Marketing', 'Source', 'Owner', 'Organization', 'Tags' ),
				array_map( static fn( $field ) => $field->label, $fields ),
				array( 'First source', 'First medium', 'First campaign', 'Last source', 'Last medium', 'Last campaign', 'Created at', 'Updated at' )
			),
		);

		$query         = clone $query;
		$query->limit  = 100;
		$query->cursor = null;
		do {
			$page = $this->contacts->find( $actor, $query );
			foreach ( $page->items as $contact ) {
				$rows[] = array_merge(
					array(
						$contact->uuid,
						$contact->first_name,
						$contact->last_name,
						$contact->email ?? '',
						$contact->phone,
						$contact->status,
						$contact->marketing,
						$contact->source,
						$owner_names[ $contact->owner_user_id ?? 0 ] ?? '',
						$contact->organization['name'] ?? '',
						implode( ', ', $contact->tags ),
					),
					array_map( static fn( $field ) => implode( ', ', (array) ( $contact->fields[ $field->field_key ] ?? '' ) ), $fields ),
					self::touch( $contact->attribution['first'] ),
					self::touch( $contact->attribution['last'] ),
					array( self::iso( $contact->created_at ), self::iso( $contact->updated_at ) )
				);
			}//end foreach
			$query->cursor = $page->next_cursor;
		} while ( null !== $query->cursor );

		$count = count( $rows ) - 1;
		$this->events->dispatch( 'contacts_exported', array( $count, $actor ) );
		return array(
			'csv'   => Csv::write( $rows, ';' === $delimiter ? ';' : ',' ),
			'count' => $count,
		);
	}

	/**
	 * Source, medium and campaign of a touch, or three empty cells.
	 *
	 * @param Touch|null $touch Touch.
	 * @return string[]
	 */
	private static function touch( ?Touch $touch ): array {
		return null === $touch ? array( '', '', '' ) : array( $touch->source, $touch->medium, $touch->campaign );
	}

	/**
	 * UTC database time to ISO 8601.
	 *
	 * @param string $time Y-m-d H:i:s.
	 */
	private static function iso( string $time ): string {
		return '' === $time ? '' : str_replace( ' ', 'T', $time ) . 'Z';
	}
}

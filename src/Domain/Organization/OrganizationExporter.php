<?php
/**
 * Organizations as CSV, with the same filters as the list.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Organization;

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
 * Organization export.
 */
final class OrganizationExporter {

	/**
	 * Wires the exporter.
	 *
	 * @param OrganizationService $organizations Organizations (the people count follows visibility).
	 * @param FieldService        $fields        Custom fields.
	 * @param Permissions         $permissions   Permission checks.
	 * @param Events              $events        Event bus.
	 */
	public function __construct(
		private readonly OrganizationService $organizations,
		private readonly FieldService $fields,
		private readonly Permissions $permissions,
		private readonly Events $events
	) {
	}

	/**
	 * Every organization matching the filters, formula-safe. Headers are English.
	 * ponytail: built in memory, like the contact export; stream it when exports grow large.
	 *
	 * @param Actor              $actor       Actor; needs kwazi_export_contacts.
	 * @param OrganizationQuery  $query       Filters (limit and cursor are ignored).
	 * @param string             $delimiter   , or ;.
	 * @param array<int, string> $owner_names User names by id.
	 * @return array{csv: string, count: int}
	 */
	public function csv( Actor $actor, OrganizationQuery $query, string $delimiter = ',', array $owner_names = array() ): array {
		if ( ! $this->permissions->can( $actor, Capability::EXPORT_CONTACTS ) ) {
			ForbiddenException::raise( Capability::EXPORT_CONTACTS );
		}
		$fields = $this->fields->fields( 'organization' );
		$rows   = array(
			array_merge(
				array( 'ID', 'Name', 'VAT number', 'Email', 'Phone', 'Website', 'Address', 'Postal code', 'City', 'Country', 'Owner', 'Contacts' ),
				array_map( static fn( $field ) => $field->label, $fields ),
				array( 'Created at', 'Updated at' )
			),
		);

		$query         = clone $query;
		$query->limit  = 100;
		$query->cursor = null;
		do {
			$page = $this->organizations->find( $actor, $query );
			foreach ( $page->items as $organization ) {
				$rows[] = array_merge(
					array(
						$organization->uuid,
						$organization->name,
						$organization->vat_number,
						$organization->email,
						$organization->phone,
						$organization->website,
						$organization->address_line,
						$organization->postal_code,
						$organization->city,
						$organization->country,
						$owner_names[ $organization->owner_user_id ?? 0 ] ?? '',
						(string) $organization->contacts_count,
					),
					array_map( static fn( $field ) => implode( ', ', (array) ( $organization->fields[ $field->field_key ] ?? '' ) ), $fields ),
					array( self::iso( $organization->created_at ), self::iso( $organization->updated_at ) )
				);
			}
			$query->cursor = $page->next_cursor;
		} while ( null !== $query->cursor );

		$count = count( $rows ) - 1;
		$this->events->dispatch( 'organizations_exported', array( $count, $actor ) );
		return array(
			'csv'   => Csv::write( $rows, ';' === $delimiter ? ';' : ',' ),
			'count' => $count,
		);
	}

	/**
	 * UTC database time to ISO 8601.
	 *
	 * @param string|null $time Y-m-d H:i:s.
	 */
	private static function iso( ?string $time ): string {
		return null === $time || '' === $time ? '' : str_replace( ' ', 'T', $time ) . 'Z';
	}
}

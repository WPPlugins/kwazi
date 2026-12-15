<?php
/**
 * Everything that can happen to an organization, and its links with people.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Organization;

use Kwazi\Domain\Activity\Activity;
use Kwazi\Domain\Activity\ActivityLog;
use Kwazi\Domain\Contact\Contact;
use Kwazi\Domain\Contact\ContactService;
use Kwazi\Domain\Field\FieldService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\NotFoundException;
use Kwazi\Domain\Shared\Page;
use Kwazi\Domain\Shared\Patch;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\Transactions;
use Kwazi\Domain\Shared\Uuid;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Organization use cases. Organizations are visible to everyone with kwazi_view_contacts;
 * the people linked to them still follow contact visibility.
 */
final class OrganizationService {

	private const WRITABLE = array( 'name', 'vat_number', 'email', 'phone', 'website', 'address_line', 'postal_code', 'city', 'country', 'owner_user_id' );

	/**
	 * Wires the service.
	 *
	 * @param OrganizationRepository $organizations Storage.
	 * @param ContactService         $contacts      Contacts, for visibility of linked people.
	 * @param FieldService           $fields        Custom fields.
	 * @param ActivityLog            $activities    Timeline.
	 * @param Permissions            $permissions   Permission checks.
	 * @param Events                 $events        Event bus.
	 * @param Transactions           $transactions  Writes that belong together.
	 */
	public function __construct(
		private readonly OrganizationRepository $organizations,
		private readonly ContactService $contacts,
		private readonly FieldService $fields,
		private readonly ActivityLog $activities,
		private readonly Permissions $permissions,
		private readonly Events $events,
		private readonly Transactions $transactions
	) {
	}

	/**
	 * Creates an organization; the actor becomes the owner unless another owner is given.
	 *
	 * @param Actor                $actor Actor; needs kwazi_edit_contacts.
	 * @param array<string, mixed> $data  Writable properties plus fields (key => value).
	 *
	 * @throws ForbiddenException  Missing capability.
	 * @throws ValidationException Invalid input or no name.
	 */
	public function create( Actor $actor, array $data ): Organization {
		$this->require( $actor, Capability::EDIT_CONTACTS );
		[ $values, $custom ] = $this->validate( $data );
		$values             += array( 'owner_user_id' => $actor->user_id );
		$this->check_owner( $actor, null, $values['owner_user_id'] );

		$organization = new Organization();
		Patch::write( $organization, Patch::changes( $organization, $values, 'overwrite' ) );
		$this->assert_named( $organization );

		$organization->uuid       = Uuid::v7();
		$organization->created_at = gmdate( 'Y-m-d H:i:s' );
		$organization->updated_at = $organization->created_at;
		// The row and its custom fields: both or neither.
		$this->transactions->run(
			function () use ( $organization, $custom ): void {
				$this->organizations->insert( $organization );
				$this->fields->apply( 'organization', (int) $organization->id, $custom, 'overwrite' );
			}
		);

		$organization = $this->hydrate( array( $organization ) )[0];
		$this->activities->record( Activity::by( $actor, 'created', null, $organization->id ) );
		$this->events->dispatch( 'organization_created', array( $organization, $actor ) );
		return $organization;
	}

	/**
	 * Updates an organization. fill_empty (default) only fills empty values, overwrite replaces them.
	 *
	 * @param Actor                $actor Actor; needs kwazi_edit_contacts.
	 * @param string               $uuid  Organization id.
	 * @param array<string, mixed> $data  Same shape as create().
	 * @param string               $mode  fill_empty or overwrite.
	 *
	 * @throws ForbiddenException  Missing capability.
	 * @throws NotFoundException   Unknown or deleted organization.
	 * @throws ValidationException Invalid input.
	 */
	public function update( Actor $actor, string $uuid, array $data, string $mode = 'fill_empty' ): Organization {
		$this->require( $actor, Capability::EDIT_CONTACTS );
		Patch::assert_mode( $mode );
		$organization        = $this->existing( $uuid );
		[ $values, $custom ] = $this->validate( $data );

		$changes = Patch::changes( $organization, $values, $mode );
		if ( isset( $changes['owner_user_id'] ) ) {
			$this->check_owner( $actor, $organization->owner_user_id, $changes['owner_user_id'][1] );
		}
		// A new name is a change of contact.organization for its people (as linking is).
		$people = isset( $changes['name'] ) ? $this->people_before( (int) $organization->id ) : array();
		Patch::write( $organization, $changes );
		$this->assert_named( $organization );
		// Custom fields and the row: both or neither.
		$this->transactions->run(
			function () use ( $organization, $custom, $mode, &$changes ): void {
				$changes += $this->fields->apply( 'organization', (int) $organization->id, $custom, $mode );
				if ( array() !== $changes ) {
					$organization->updated_at = gmdate( 'Y-m-d H:i:s' );
					$this->organizations->update( $organization );
				}
			}
		);
		if ( array() === $changes ) {
			return $this->hydrate( array( $organization ) )[0];
		}
		$organization = $this->hydrate( array( $organization ) )[0];
		$this->activities->record( Activity::by( $actor, 'updated', null, $organization->id, array( 'changes' => $changes ) ) );
		$this->events->dispatch( 'organization_updated', array( $organization, $changes, $actor ) );
		$this->people_changed( $actor, $people );
		return $organization;
	}

	/**
	 * Staff give an organization to someone else only when it is theirs; managers always (as for contacts).
	 *
	 * @param Actor    $actor     Actor.
	 * @param int|null $current   Current owner, null for a new organization.
	 * @param int|null $new_owner New owner.
	 *
	 * @throws ForbiddenException Not allowed.
	 */
	private function check_owner( Actor $actor, ?int $current, ?int $new_owner ): void {
		if ( $new_owner !== $actor->user_id && ( null === $current || $current !== $actor->user_id ) && ! $this->permissions->can( $actor, Capability::MANAGE_CRM ) ) {
			ForbiddenException::raise( 'owner_user_id' );
		}
	}

	/**
	 * Moves an organization to the trash. Linked people stay; the links reappear on restore.
	 *
	 * @param Actor  $actor Actor; needs kwazi_delete_contacts.
	 * @param string $uuid  Organization id.
	 *
	 * @throws ForbiddenException Missing capability.
	 * @throws NotFoundException  Unknown or deleted organization.
	 */
	public function delete( Actor $actor, string $uuid ): void {
		$this->require( $actor, Capability::DELETE_CONTACTS );
		$organization             = $this->existing( $uuid );
		$people                   = $this->people_before( (int) $organization->id );
		$organization->deleted_at = gmdate( 'Y-m-d H:i:s' );
		$this->organizations->update( $organization );
		$this->activities->record( Activity::by( $actor, 'deleted', null, $organization->id ) );
		$this->events->dispatch( 'organization_deleted', array( $organization, $actor ) );
		$this->people_changed( $actor, $people );
	}

	/**
	 * Takes an organization out of the trash, with its links.
	 *
	 * @param Actor  $actor Actor; needs kwazi_delete_contacts.
	 * @param string $uuid  Organization id.
	 */
	public function restore( Actor $actor, string $uuid ): Organization {
		$this->require( $actor, Capability::DELETE_CONTACTS );
		$organization = $this->organizations->by_uuid( $uuid ) ?? NotFoundException::raise( 'organization' );
		if ( null !== $organization->deleted_at ) {
			$people                   = $this->people_before( (int) $organization->id );
			$organization->deleted_at = null;
			$this->organizations->update( $organization );
			$this->activities->record( Activity::by( $actor, 'restored', null, $organization->id ) );
			$this->events->dispatch( 'organization_restored', array( $organization, $actor ) );
			$this->people_changed( $actor, $people );
		}
		return $this->hydrate( array( $organization ) )[0];
	}

	/**
	 * Existing organizations that look like the one about to be created: same name without legal form,
	 * same VAT number or same email address. A warning only; creating stays possible.
	 *
	 * @param Actor  $actor      Actor; needs kwazi_view_contacts.
	 * @param string $name       Name as typed.
	 * @param string $vat_number VAT number as typed.
	 * @param string $email      Email address as typed.
	 * @return array<int, array{organization: Organization, reasons: string[]}>
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	public function find_duplicates( Actor $actor, string $name, string $vat_number, string $email ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		$key = '' === trim( $name ) ? '' : OrganizationName::key( $name );
		$vat = $this->clean_vat( $vat_number );
		try {
			$email = Input::email( $email );
		} catch ( \InvalidArgumentException $e ) {
			$email = '';
		}
		if ( '' === $key . $vat . $email ) {
			return array();
		}

		$out = array();
		foreach ( $this->organizations->similar( $key, $vat, $email ) as $organization ) {
			$out[] = array(
				'organization' => $organization,
				'reasons'      => $this->reasons( $organization, $key, $vat, $email ),
			);
		}
		return $out;
	}

	/**
	 * Pairs of organizations that may be the same, oldest first (max. 100), without the pairs
	 * someone marked as not a duplicate.
	 *
	 * @param Actor $actor Actor; needs kwazi_view_contacts.
	 * @return array<int, array{first: Organization, second: Organization, reasons: string[]}>
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	public function possible_duplicates( Actor $actor ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		$pairs         = $this->organizations->possible_pairs( 100 );
		$organizations = array();
		foreach ( $this->organizations->by_ids( array_merge( array(), ...$pairs ) ) as $organization ) {
			$organizations[ (int) $organization->id ] = $organization;
		}

		$out = array();
		foreach ( $pairs as [ $first, $second ] ) {
			$a     = $organizations[ $first ];
			$b     = $organizations[ $second ];
			$out[] = array(
				'first'   => $a,
				'second'  => $b,
				'reasons' => $this->reasons( $b, OrganizationName::key( $a->name ), $a->vat_number, $a->email ),
			);
		}
		return $out;
	}

	/**
	 * Marks two organizations as different, so they leave the list of possible duplicates.
	 *
	 * @param Actor  $actor      Actor; needs kwazi_edit_contacts.
	 * @param string $uuid       Organization id.
	 * @param string $other_uuid The other organization.
	 *
	 * @throws ForbiddenException  Missing capability.
	 * @throws NotFoundException   Unknown or deleted organization.
	 * @throws ValidationException Same organization twice.
	 */
	public function dismiss_duplicate( Actor $actor, string $uuid, string $other_uuid ): void {
		$this->require( $actor, Capability::EDIT_CONTACTS );
		if ( $uuid === $other_uuid ) {
			ValidationException::raise( array( 'other_id' => 'same_record' ) );
		}
		$this->organizations->dismiss_pair( (int) $this->existing( $uuid )->id, (int) $this->existing( $other_uuid )->id );
	}

	/**
	 * Merges another organization into this one. The kept organization wins: only its empty values are
	 * filled. People, timeline and submissions move along; values of the other that differ stay readable
	 * in the "merged" activity. The other organization is deleted for good.
	 *
	 * @param Actor  $actor      Actor; needs kwazi_edit_contacts and kwazi_delete_contacts.
	 * @param string $keep_uuid  Organization that stays.
	 * @param string $other_uuid Organization that disappears.
	 *
	 * @throws ForbiddenException  Missing capability.
	 * @throws NotFoundException   Unknown or deleted organization.
	 * @throws ValidationException Same organization twice.
	 */
	public function merge( Actor $actor, string $keep_uuid, string $other_uuid ): Organization {
		$this->require( $actor, Capability::EDIT_CONTACTS );
		$this->require( $actor, Capability::DELETE_CONTACTS );
		if ( $keep_uuid === $other_uuid ) {
			ValidationException::raise( array( 'other_id' => 'same_record' ) );
		}
		$keep  = $this->existing( $keep_uuid );
		$other = $this->existing( $other_uuid );

		$values = array();
		foreach ( self::WRITABLE as $name ) {
			$values[ $name ] = $other->$name;
		}
		$fields      = $this->fields->values_for( 'organization', array( (int) $keep->id, (int) $other->id ) );
		$differences = Patch::differences( $keep, $values, $fields[ (int) $keep->id ] ?? array(), $fields[ (int) $other->id ] ?? array() );
		Patch::write( $keep, Patch::changes( $keep, $values, 'fill_empty' ) );
		$keep->updated_at = gmdate( 'Y-m-d H:i:s' );
		$people           = $this->people_before( (int) $keep->id, (int) $other->id );
		$this->organizations->merge( $keep, (int) $other->id );

		$keep = $this->hydrate( array( $keep ) )[0];
		$this->activities->record(
			Activity::by(
				$actor,
				'merged',
				null,
				$keep->id,
				array(
					'other'       => $this->snapshot( $other ),
					'differences' => $differences,
				)
			)
		);
		$this->events->dispatch( 'organization_merged', array( $keep, $other->uuid, $actor ) );
		$this->people_changed( $actor, $people );
		return $keep;
	}

	/**
	 * The people of these organizations as they are now, before a delete, restore or merge.
	 *
	 * @param int ...$organization_ids Internal ids.
	 * @return Contact[]
	 */
	private function people_before( int ...$organization_ids ): array {
		$ids = array();
		foreach ( $organization_ids as $organization_id ) {
			$ids = array_merge( $ids, array_column( $this->organizations->people( $organization_id ), 'contact_id' ) );
		}
		return $this->contacts->before_organizations_change( array_values( array_unique( $ids ) ) );
	}

	/**
	 * Each person whose organization is now different is changed (polling, contact.updated).
	 *
	 * @param Actor     $actor  Who changed the organization.
	 * @param Contact[] $people The people as they were before.
	 */
	private function people_changed( Actor $actor, array $people ): void {
		// ponytail: one update and one event per person; batch it if organizations get thousands of people.
		foreach ( $people as $person ) {
			$this->contacts->organizations_changed( $actor, $person );
		}
	}

	/**
	 * One organization.
	 *
	 * @param Actor  $actor Actor; needs kwazi_view_contacts.
	 * @param string $uuid  Organization id.
	 *
	 * @throws ForbiddenException Missing capability.
	 * @throws NotFoundException  Unknown or deleted organization.
	 */
	public function get( Actor $actor, string $uuid ): Organization {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		return $this->hydrate( array( $this->existing( $uuid ) ) )[0];
	}

	/**
	 * One page of organizations, newest first.
	 *
	 * @param Actor             $actor Actor; needs kwazi_view_contacts.
	 * @param OrganizationQuery $query Filters.
	 * @return Page<Organization>
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	public function find( Actor $actor, OrganizationQuery $query ): Page {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		$query        = clone $query;
		$query->limit = max( 1, min( 100, $query->limit ) );
		$page         = $this->organizations->find( $query, $this->permissions->sees_all_contacts( $actor ) ? null : $actor->user_id );
		return new Page( $this->hydrate( $page->items ), $page->next_cursor, $page->total );
	}

	/**
	 * Timeline of an organization and the people at it the actor may see, newest first.
	 * Each entry about a person carries that person's id and name.
	 *
	 * @param Actor       $actor  Actor; needs kwazi_view_contacts.
	 * @param string      $uuid   Organization id.
	 * @param int         $limit  Entries per page (1-100).
	 * @param string|null $cursor Cursor from the previous page.
	 * @return Page<Activity>
	 */
	public function activities( Actor $actor, string $uuid, int $limit = 25, ?string $cursor = null ): Page {
		$people = array();
		foreach ( $this->people( $actor, $uuid ) as $link ) {
			$people[ (int) $link['contact']->id ] = array(
				'id'   => $link['contact']->uuid,
				'name' => $link['contact']->display_name(),
			);
		}
		$limit = max( 1, min( 100, $limit ) );
		$items = $this->activities->for_organization( (int) $this->existing( $uuid )->id, array_keys( $people ), $limit + 1, Page::after_id( $cursor ) );
		foreach ( $items as $activity ) {
			$activity->contact = null === $activity->contact_id ? null : ( $people[ $activity->contact_id ] ?? null );
		}

		$more  = count( $items ) > $limit;
		$items = array_slice( $items, 0, $limit );
		$last  = end( $items );
		return new Page( $items, $more && $last ? Page::cursor_for( (int) $last->id ) : null );
	}

	/**
	 * Links a contact to an organization, or changes the role of an existing link.
	 *
	 * @param Actor       $actor             Actor; needs kwazi_edit_contacts and must see the contact.
	 * @param string      $organization_uuid Organization id.
	 * @param string      $contact_uuid      Contact id.
	 * @param string|null $role              Role, e.g. "Owner".
	 * @param bool        $is_primary        Primary organization of the contact.
	 *
	 * @throws ForbiddenException  Missing capability.
	 * @throws NotFoundException   Unknown organization or contact.
	 * @throws ValidationException Role too long.
	 */
	public function link( Actor $actor, string $organization_uuid, string $contact_uuid, ?string $role = null, bool $is_primary = false ): void {
		$this->require( $actor, Capability::EDIT_CONTACTS );
		$organization = $this->existing( $organization_uuid );
		$contact      = $this->contacts->get( $actor, $contact_uuid );
		try {
			$role = null === $role ? null : Input::line( $role, 100 );
		} catch ( \InvalidArgumentException $e ) {
			ValidationException::raise( array( 'role' => $e->getMessage() ) );
		}

		$this->organizations->link( (int) $organization->id, (int) $contact->id, '' === $role ? null : $role, $is_primary );
		$this->activities->record(
			Activity::by(
				$actor,
				'linked',
				$contact->id,
				$organization->id,
				array(
					'organization' => $this->snapshot( $organization ),
					'role'         => $role,
				)
			)
		);
		$this->events->dispatch( 'contact_linked', array( $contact, $organization, $role, $actor ) );
		$this->contacts->organizations_changed( $actor, $contact );
	}

	/**
	 * Removes the link between a contact and an organization.
	 *
	 * @param Actor  $actor             Actor; needs kwazi_edit_contacts and must see the contact.
	 * @param string $organization_uuid Organization id.
	 * @param string $contact_uuid      Contact id.
	 *
	 * @throws ForbiddenException Missing capability.
	 * @throws NotFoundException  Unknown organization or contact.
	 */
	public function unlink( Actor $actor, string $organization_uuid, string $contact_uuid ): void {
		$this->require( $actor, Capability::EDIT_CONTACTS );
		$organization = $this->existing( $organization_uuid );
		$contact      = $this->contacts->get( $actor, $contact_uuid );

		$this->organizations->unlink( (int) $organization->id, (int) $contact->id );
		$this->activities->record( Activity::by( $actor, 'unlinked', $contact->id, $organization->id, array( 'organization' => $this->snapshot( $organization ) ) ) );
		$this->events->dispatch( 'contact_unlinked', array( $contact, $organization, $actor ) );
		$this->contacts->organizations_changed( $actor, $contact );
	}

	/**
	 * People of an organization that the actor may see.
	 *
	 * @param Actor  $actor Actor; needs kwazi_view_contacts.
	 * @param string $uuid  Organization id.
	 * @return array<int, array{contact: Contact, role: string|null, is_primary: bool}>
	 *
	 * @throws ForbiddenException Missing capability.
	 * @throws NotFoundException  Unknown or deleted organization.
	 */
	public function people( Actor $actor, string $uuid ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		$links    = $this->organizations->people( (int) $this->existing( $uuid )->id );
		$contacts = array();
		foreach ( $this->contacts->by_ids( $actor, array_column( $links, 'contact_id' ) ) as $contact ) {
			$contacts[ (int) $contact->id ] = $contact;
		}

		$out = array();
		foreach ( $links as $link ) {
			if ( isset( $contacts[ $link['contact_id'] ] ) ) {
				$out[] = array(
					'contact'    => $contacts[ $link['contact_id'] ],
					'role'       => $link['role'],
					'is_primary' => $link['is_primary'],
				);
			}
		}
		return $out;
	}

	/**
	 * Validates organization input with the same rules as create() and update(), without writing.
	 *
	 * @param array<string, mixed> $data Same shape as create().
	 *
	 * @throws ValidationException Invalid input.
	 */
	public function check( array $data ): void {
		$this->validate( $data );
	}

	/**
	 * A VAT number as stored: letters and digits only, upper case.
	 *
	 * @param string $vat_number VAT number as typed.
	 */
	public function clean_vat( string $vat_number ): string {
		try {
			return (string) $this->clean( 'vat_number', $vat_number );
		} catch ( \InvalidArgumentException $e ) {
			return '';
		}
	}

	/**
	 * Organizations a contact belongs to.
	 *
	 * @param Actor  $actor        Actor; needs kwazi_view_contacts and must see the contact.
	 * @param string $contact_uuid Contact id.
	 * @return array<int, array{organization: Organization, role: string|null, is_primary: bool}>
	 *
	 * @throws ForbiddenException Missing capability.
	 * @throws NotFoundException  Unknown or invisible contact.
	 */
	public function of_contact( Actor $actor, string $contact_uuid ): array {
		$links         = $this->organizations->of_contact( (int) $this->contacts->get( $actor, $contact_uuid )->id );
		$organizations = array();
		foreach ( $this->organizations->by_ids( array_column( $links, 'organization_id' ) ) as $organization ) {
			if ( null === $organization->deleted_at ) {
				$organizations[ (int) $organization->id ] = $organization;
			}
		}

		$out = array();
		foreach ( $links as $link ) {
			if ( isset( $organizations[ $link['organization_id'] ] ) ) {
				$out[] = array(
					'organization' => $organizations[ $link['organization_id'] ],
					'role'         => $link['role'],
					'is_primary'   => $link['is_primary'],
				);
			}
		}
		return $out;
	}

	/**
	 * Throws when the actor lacks a capability.
	 *
	 * @param Actor  $actor      Actor.
	 * @param string $capability Capability.
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	private function require( Actor $actor, string $capability ): void {
		if ( ! $this->permissions->can( $actor, $capability ) ) {
			ForbiddenException::raise( $capability );
		}
	}

	/**
	 * An organization that is not deleted.
	 *
	 * @param string $uuid Organization id.
	 *
	 * @throws NotFoundException Unknown or deleted.
	 */
	private function existing( string $uuid ): Organization {
		$organization = $this->organizations->by_uuid( $uuid );
		if ( null === $organization || null !== $organization->deleted_at ) {
			NotFoundException::raise( 'organization' );
		}
		return $organization;
	}

	/**
	 * An organization needs a name.
	 *
	 * @param Organization $organization Organization.
	 *
	 * @throws ValidationException Without a name.
	 */
	private function assert_named( Organization $organization ): void {
		if ( '' === $organization->name ) {
			ValidationException::raise( array( 'name' => 'required' ) );
		}
	}

	/**
	 * Splits and validates input.
	 *
	 * @param array<string, mixed> $data Raw input.
	 * @return array{0: array<string, mixed>, 1: array<string, array{0: \Kwazi\Domain\Field\Field, 1: string|null}>}
	 *
	 * @throws ValidationException On unknown properties or invalid values.
	 */
	private function validate( array $data ): array {
		$values = array();
		$errors = array();
		foreach ( $data as $name => $value ) {
			if ( 'fields' === $name ) {
				continue;
			}
			if ( ! in_array( $name, self::WRITABLE, true ) ) {
				$errors[ $name ] = 'unknown_field';
				continue;
			}
			try {
				$values[ $name ] = $this->clean( $name, $value );
			} catch ( \InvalidArgumentException $e ) {
				$errors[ $name ] = $e->getMessage();
			}
		}
		if ( isset( $values['owner_user_id'] ) && ! $this->permissions->is_staff( $values['owner_user_id'] ) ) {
			$errors['owner_user_id'] = 'invalid_owner';
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}

		$custom = array_key_exists( 'fields', $data ) ? $this->fields->validate( 'organization', $data['fields'] ) : array();
		return array( $values, $custom );
	}

	/**
	 * One property, normalised.
	 *
	 * @param string $name  Property.
	 * @param mixed  $value Raw value.
	 * @return mixed
	 *
	 * @throws \InvalidArgumentException With an error code.
	 */
	private function clean( string $name, mixed $value ): mixed {
		switch ( $name ) {
			case 'vat_number':
				$vat = strtoupper( (string) preg_replace( '/[^A-Za-z0-9]/', '', Input::line( $value, 30 ) ) );
				// Country code and 2 to 12 letters or digits, digits among them: the shape every EU number has (B70); no VIES check.
				if ( '' !== $vat && 1 !== preg_match( '/^[A-Z]{2}(?=[A-Z]*\d)[A-Z0-9]{2,12}$/', $vat ) ) {
					throw new \InvalidArgumentException( 'invalid_vat' );
				}
				return $vat;
			case 'email':
				return Input::email( $value );
			case 'phone':
				return Input::phone( $value );
			case 'website':
				return Input::url( $value );
			case 'country':
				$country = strtoupper( Input::line( $value, 2 ) );
				if ( '' !== $country && 1 !== preg_match( '/^[A-Z]{2}$/', $country ) ) {
					throw new \InvalidArgumentException( 'invalid_country' );
				}
				return $country;
			case 'owner_user_id':
				return Input::user_id( $value );
			case 'postal_code':
				return Input::line( $value, 20 );
			case 'city':
				return Input::line( $value, 100 );
			default:
				return Input::line( $value, 'name' === $name ? 190 : 255 );
		}//end switch
	}

	/**
	 * Why an organization looks like the given name key, VAT number and email address.
	 *
	 * @param Organization $organization Existing organization.
	 * @param string       $name_key     Name key ('' = no name).
	 * @param string       $vat_number   Cleaned VAT number.
	 * @param string       $email        Email address.
	 * @return string[] name, vat_number and/or email.
	 */
	private function reasons( Organization $organization, string $name_key, string $vat_number, string $email ): array {
		$reasons = array();
		if ( '' !== $name_key && OrganizationName::key( $organization->name ) === $name_key ) {
			$reasons[] = 'name';
		}
		if ( '' !== $vat_number && $organization->vat_number === $vat_number ) {
			$reasons[] = 'vat_number';
		}
		if ( '' !== $email && 0 === strcasecmp( $organization->email, $email ) ) {
			$reasons[] = 'email';
		}
		return $reasons;
	}

	/**
	 * Id and name at this moment, so the timeline still reads well after a rename or delete.
	 *
	 * @param Organization $organization Organization.
	 * @return array{id: string, name: string}
	 */
	private function snapshot( Organization $organization ): array {
		return array(
			'id'   => $organization->uuid,
			'name' => $organization->name,
		);
	}

	/**
	 * Adds custom field values in one query.
	 *
	 * @param Organization[] $organizations Organizations.
	 * @return Organization[]
	 */
	private function hydrate( array $organizations ): array {
		$values = $this->fields->values_for( 'organization', array_map( static fn( Organization $o ) => (int) $o->id, $organizations ) );
		foreach ( $organizations as $organization ) {
			$organization->fields = $values[ (int) $organization->id ] ?? array();
		}
		return $organizations;
	}
}

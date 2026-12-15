<?php
/**
 * Everything that can happen to a contact. Admin screens, REST and abilities all call this,
 * so permissions, visibility, validation and the timeline are enforced in one place.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Contact;

use Kwazi\Domain\Activity\Activity;
use Kwazi\Domain\Activity\ActivityLog;
use Kwazi\Domain\Field\FieldService;
use Kwazi\Domain\Marketing\MarketingRepository;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\ChangedException;
use Kwazi\Domain\Shared\DuplicateException;
use Kwazi\Domain\Shared\EmailHasher;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\InUseException;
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
 * Contact use cases.
 */
final class ContactService {

	/**
	 * Days a deleted contact stays in the trash (restorable) before it is removed for good.
	 */
	public const TRASH_KEEP_DAYS = 30;

	/**
	 * Properties a client may write. Everything else (id, uuid, timestamps, wp_user_id) is refused.
	 */
	private const WRITABLE = array( 'first_name', 'last_name', 'email', 'phone', 'status', 'source', 'owner_user_id' );

	/**
	 * Wires the service.
	 *
	 * @param ContactRepository   $contacts    Storage.
	 * @param FieldService        $fields      Custom fields.
	 * @param ActivityLog         $activities  Timeline.
	 * @param Permissions         $permissions Permission checks.
	 * @param Events              $events      Event bus.
	 * @param MarketingRepository $marketing   Blocklist: an unsubscribed address stays unsubscribed.
	 * @param EmailHasher         $hasher      Email hashes for the blocklist.
	 * @param Transactions        $transactions Writes that belong together.
	 */
	public function __construct(
		private readonly ContactRepository $contacts,
		private readonly FieldService $fields,
		private readonly ActivityLog $activities,
		private readonly Permissions $permissions,
		private readonly Events $events,
		private readonly MarketingRepository $marketing,
		private readonly EmailHasher $hasher,
		private readonly Transactions $transactions
	) {
	}

	/**
	 * Creates a contact. The actor becomes the owner unless another owner is given.
	 *
	 * @param Actor                $actor Actor; needs kwazi_edit_contacts.
	 * @param array<string, mixed> $data  Writable properties, plus tags (names), fields (key => value) and
	 *                                    attribution (first and/or last touch, see Touch::from_array()).
	 *
	 * @throws ForbiddenException  Missing capability, or assigning someone else without kwazi_manage_crm.
	 * @throws ValidationException Invalid input, or no name, email and phone.
	 * @throws DuplicateException  Email address already in use.
	 */
	public function create( Actor $actor, array $data ): Contact {
		$this->require( $actor, Capability::EDIT_CONTACTS );
		[ $values, $custom, $tags, $attribution ] = $this->validate( $data );

		$values += array( 'owner_user_id' => $actor->user_id );
		$this->check_owner( $actor, null, $values['owner_user_id'] );

		$contact = new Contact();
		Patch::write( $contact, Patch::changes( $contact, $values, 'overwrite' ) );
		$this->assert_identifiable( $contact );
		$this->assert_unique_email( $actor, $contact );
		$this->marketing_for_address( $contact );

		$contact->uuid       = Uuid::v7();
		$contact->created_at = gmdate( 'Y-m-d H:i:s' );
		$contact->updated_at = $contact->created_at;
		// The row, its tags and custom fields: all of them or none.
		$this->write(
			$actor,
			$contact,
			function () use ( $contact, $tags, $custom, $attribution ): void {
				$this->contacts->insert( $contact );
				if ( $tags ) {
					$this->contacts->set_tags( (int) $contact->id, $tags, true );
				}
				$this->fields->apply( 'contact', (int) $contact->id, $custom, 'overwrite' );
				$this->attribute( $contact, $attribution );
			}
		);

		$contact = $this->reload( $contact );
		$this->activities->record( Activity::by( $actor, 'created', $contact->id ) );
		$this->events->dispatch( 'contact_created', array( $contact, $actor ) );
		$this->tag_events( $contact, array(), $actor );
		return $contact;
	}

	/**
	 * Updates a contact. fill_empty (default) only fills empty values, overwrite replaces them.
	 * Tags are added in fill_empty mode and replaced in overwrite mode. Attribution follows its own
	 * rule in both modes: the first touch is only set when there is none, the last touch is replaced.
	 * A touch given as null is removed; the first touch only by kwazi_manage_crm (e.g. one a visitor
	 * made up), so a wrong first source can be cleared and the next real one fills it.
	 *
	 * @param Actor                $actor Actor; needs kwazi_edit_contacts.
	 * @param string               $uuid  Contact id.
	 * @param array<string, mixed> $data  Same shape as create().
	 * @param string               $mode  fill_empty or overwrite.
	 * @param string|null          $expected_updated_at updated_at (ISO 8601 UTC) the client loaded; null skips the check.
	 *
	 * @throws ForbiddenException  Missing capability or not allowed to change the owner.
	 * @throws NotFoundException   Unknown or invisible contact.
	 * @throws ValidationException Invalid input.
	 * @throws DuplicateException  New email address already in use.
	 * @throws ChangedException    Someone else saved the contact after $expected_updated_at; nothing is saved.
	 */
	public function update( Actor $actor, string $uuid, array $data, string $mode = 'fill_empty', ?string $expected_updated_at = null ): Contact {
		$this->require( $actor, Capability::EDIT_CONTACTS );
		Patch::assert_mode( $mode );
		$contact = $this->visible( $actor, $uuid );
		// Before anything is written: custom fields and tags are saved before the contact row.
		// ponytail: compared, not locked; a save in the same second as the check still wins. Lock the row if that ever matters.
		if ( null !== $expected_updated_at ) {
			$this->assert_unchanged( $contact, $expected_updated_at );
		}
		[ $values, $custom, $tags, $attribution ] = $this->validate( $data );
		if ( array_key_exists( 'first', $attribution ) && null === $attribution['first'] ) {
			$this->require( $actor, Capability::MANAGE_CRM );
		}

		$changes = Patch::changes( $contact, $values, $mode );
		if ( isset( $changes['owner_user_id'] ) ) {
			$this->check_owner( $actor, $contact, $changes['owner_user_id'][1] );
		}
		Patch::write( $contact, $changes );
		$this->assert_identifiable( $contact );
		if ( isset( $changes['email'] ) ) {
			$this->assert_unique_email( $actor, $contact );
			$before = $contact->marketing;
			$this->marketing_for_address( $contact );
			if ( $before !== $contact->marketing ) {
				$changes['marketing'] = array( $before, $contact->marketing );
			}
		}

		// Custom fields, tags and the row: all of them or none.
		$this->write(
			$actor,
			$contact,
			function () use ( $contact, $custom, $tags, $mode, $attribution, &$changes ): void {
				$changes += $this->fields->apply( 'contact', (int) $contact->id, $custom, $mode );
				$changes += $this->attribute( $contact, $attribution );
				if ( null !== $tags ) {
					$replace = 'overwrite' === $mode;
					$after   = $replace ? $tags : array_values( array_unique( array_merge( $contact->tags, $tags ) ) );
					if ( $this->tag_slugs( $after ) !== $this->tag_slugs( $contact->tags ) ) {
						$this->contacts->set_tags( (int) $contact->id, $tags, $replace );
						$changes['tags'] = array( $contact->tags, $after );
					}
				}
				if ( array() !== $changes ) {
					$contact->updated_at = gmdate( 'Y-m-d H:i:s' );
					$this->contacts->update( $contact );
				}
			}
		);
		if ( array() === $changes ) {
			return $this->hydrate( array( $contact ) )[0];
		}
		$contact = $this->reload( $contact );
		$this->activities->record( Activity::by( $actor, 'updated', $contact->id, null, array( 'changes' => $changes ) ) );
		$this->events->dispatch( 'contact_updated', array( $contact, $changes, $actor ) );
		if ( isset( $changes['tags'] ) ) {
			$this->tag_events( $contact, $changes['tags'][0], $actor );
		}
		// Taking over a colleague's contact (B75): the colleague hears about it.
		$previous = $changes['owner_user_id'][0] ?? null;
		if ( null !== $previous && null !== $actor->user_id && $changes['owner_user_id'][1] === $actor->user_id && $previous !== $actor->user_id ) {
			$this->events->dispatch( 'contact_claimed', array( $contact, (int) $previous, $actor ) );
		}
		return $contact;
	}

	/**
	 * The people of organizations about to change (a link, a delete, a restore or a merge), as they
	 * are now: hand each to organizations_changed() afterwards. Everyone counts, also people the actor
	 * cannot see: their record changes all the same.
	 *
	 * @param int[] $contact_ids Internal ids.
	 * @return Contact[]
	 */
	public function before_organizations_change( array $contact_ids ): array {
		return $this->hydrate( array_values( array_filter( $this->contacts->by_ids( $contact_ids ), static fn( Contact $contact ) => null === $contact->deleted_at ) ) );
	}

	/**
	 * An organization of the contact changed. Only when its `organization` (the primary or first one,
	 * with name and role) is now different is it a change of the contact, for polling (updated_since)
	 * and the contact.updated webhook; a second organization alone is not. The timeline already has
	 * its own line (linked, unlinked) or the organization's.
	 *
	 * @param Actor   $actor  Who changed it.
	 * @param Contact $before The contact as read before the change.
	 */
	public function organizations_changed( Actor $actor, Contact $before ): void {
		if ( $this->reload( $before )->organization === $before->organization ) {
			return;
		}
		$contact             = $this->contacts->by_uuid( $before->uuid ) ?? $before;
		$contact->updated_at = gmdate( 'Y-m-d H:i:s' );
		$this->contacts->update( $contact );
		$contact = $this->reload( $contact );
		$this->events->dispatch( 'contact_updated', array( $contact, array( 'organization' => array( $before->organization, $contact->organization ) ), $actor ) );
	}

	/**
	 * Refuses a save based on an older version of the contact.
	 *
	 * @param Contact $contact  Contact as stored.
	 * @param string  $expected updated_at the client loaded, ISO 8601 UTC.
	 *
	 * @throws ValidationException Not an ISO 8601 time.
	 * @throws ChangedException    The contact changed since.
	 */
	private function assert_unchanged( Contact $contact, string $expected ): void {
		// Any ISO 8601 form of the moment: fractions of a second dropped, an offset or Z, none = UTC.
		$time = false;
		if ( 1 === preg_match( '/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2}:\d{2})(?:\.\d+)?(Z|[+-]\d{2}:?\d{2})?$/', $expected, $m ) ) {
			$zone = isset( $m[3] ) && 'Z' !== $m[3] ? $m[3] : '+00:00';
			$time = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:sO', $m[1] . ' ' . $m[2] . $zone );
			$errs = \DateTimeImmutable::getLastErrors();
			if ( false !== $time && is_array( $errs ) && $errs['warning_count'] > 0 ) {
				$time = false;
			}
		}
		if ( false === $time ) {
			ValidationException::raise( array( 'expected_updated_at' => 'invalid_date' ) );
		}
		$time = $time->setTimezone( new \DateTimeZone( 'UTC' ) );
		if ( $time->format( 'Y-m-d H:i:s' ) !== (string) $contact->updated_at ) {
			ChangedException::since( str_replace( ' ', 'T', (string) $contact->updated_at ) . 'Z' );
		}
	}

	/**
	 * Moves a contact to the trash. It can be restored until it is purged.
	 *
	 * @param Actor  $actor Actor; needs kwazi_delete_contacts.
	 * @param string $uuid  Contact id.
	 *
	 * @throws ForbiddenException Missing capability.
	 * @throws NotFoundException  Unknown or invisible contact.
	 * @throws InUseException     Upcoming appointments (details: appointments, the number).
	 */
	public function delete( Actor $actor, string $uuid ): void {
		$this->require( $actor, Capability::DELETE_CONTACTS );
		$contact  = $this->visible( $actor, $uuid );
		$upcoming = $this->contacts->upcoming_appointments( (int) $contact->id, gmdate( 'Y-m-d H:i:s' ) );
		if ( $upcoming > 0 ) {
			// B60 (Boyd, 2026-10-29): the team cancels them first, so nothing disappears unnoticed and
			// the client gets no mails for an appointment of a contact that is gone.
			InUseException::raise( array( 'appointments' => $upcoming ) );
		}
		$contact->deleted_at = gmdate( 'Y-m-d H:i:s' );
		$this->contacts->update( $contact );
		$this->activities->record( Activity::by( $actor, 'deleted', $contact->id ) );
		$this->events->dispatch( 'contact_deleted', array( $contact, $actor ) );
	}

	/**
	 * Takes a contact out of the trash.
	 *
	 * @param Actor  $actor Actor; needs kwazi_delete_contacts.
	 * @param string $uuid  Contact id.
	 *
	 * @throws ForbiddenException Missing capability.
	 * @throws NotFoundException  Unknown, invisible or already purged contact.
	 */
	public function restore( Actor $actor, string $uuid ): Contact {
		$this->require( $actor, Capability::DELETE_CONTACTS );
		$contact = $this->visible( $actor, $uuid, true );
		if ( null !== $contact->deleted_at ) {
			$contact->deleted_at = null;
			$this->contacts->update( $contact );
			$this->activities->record( Activity::by( $actor, 'restored', $contact->id ) );
			$this->events->dispatch( 'contact_restored', array( $contact, $actor ) );
		}
		return $contact;
	}

	/**
	 * Merges another contact into this one. The kept contact wins: only its empty values are filled.
	 * Tags, organizations, timeline, consents, submissions and appointments move along; values of the
	 * other contact that differ stay readable in the "merged" activity. The other contact is deleted for good.
	 *
	 * @param Actor  $actor      Actor; needs kwazi_edit_contacts and kwazi_delete_contacts, and must see both.
	 * @param string $keep_uuid  Contact that stays.
	 * @param string $other_uuid Contact that disappears.
	 *
	 * @throws ForbiddenException  Missing capability.
	 * @throws NotFoundException   Unknown, deleted or invisible contact.
	 * @throws ValidationException Same contact twice.
	 */
	public function merge( Actor $actor, string $keep_uuid, string $other_uuid ): Contact {
		$this->require( $actor, Capability::EDIT_CONTACTS );
		$this->require( $actor, Capability::DELETE_CONTACTS );
		if ( $keep_uuid === $other_uuid ) {
			ValidationException::raise( array( 'other_id' => 'same_record' ) );
		}
		$keep  = $this->visible( $actor, $keep_uuid );
		$other = $this->visible( $actor, $other_uuid );

		$values = array();
		foreach ( array_merge( self::WRITABLE, array( 'wp_user_id' ) ) as $name ) {
			$values[ $name ] = $other->$name;
		}
		$fields      = $this->fields->values_for( 'contact', array( (int) $keep->id, (int) $other->id ) );
		$differences = Patch::differences( $keep, $values, $fields[ (int) $keep->id ] ?? array(), $fields[ (int) $other->id ] ?? array() );
		// The other contact is gone everywhere, its address too (Boyd, 2026-10-17): nothing links that
		// address to this contact, so whoever uses it later can't export or erase this one.
		unset( $differences['email'] );
		$takes_email = null === $keep->email && null !== $other->email;
		Patch::write( $keep, Patch::changes( $keep, $values, 'fill_empty' ) );
		$keep->updated_at = gmdate( 'Y-m-d H:i:s' );
		// Consent belongs to the address; unsubscribed always wins.
		$marketing = in_array( 'unsubscribed', array( $keep->marketing, $other->marketing ), true )
			? 'unsubscribed'
			: ( $takes_email ? $other->marketing : $keep->marketing );
		$changed   = $marketing !== $keep->marketing;
		if ( $changed ) {
			$keep->marketing            = $marketing;
			$keep->marketing_updated_at = $keep->updated_at;
		}
		$this->contacts->merge( $keep, (int) $other->id );
		if ( 'unsubscribed' === $marketing ) {
			// Open confirmation links (of either contact) would undo the objection.
			$this->marketing->cancel_requests( (int) $keep->id );
		}

		$keep = $this->reload( $keep );
		$this->activities->record(
			Activity::by(
				$actor,
				'merged',
				$keep->id,
				null,
				array(
					'other'       => array(
						'id'   => $other->uuid,
						// Never the address as a name (see above).
						'name' => trim( $other->first_name . ' ' . $other->last_name ),
					),
					'differences' => $differences,
				)
					// Only a keyed hash of the address that went (release review 2026-10-19): erasing this
					// contact can then still clear it on their own organizations, while nobody can look
					// the contact up by it.
					+ ( null !== $other->email && $other->email !== $keep->email ? array( 'former_email_hash' => $this->hasher->hash( (string) $other->email ) ) : array() )
			)
		);
		$this->events->dispatch( 'contact_merged', array( $keep, $other->uuid, $actor ) );
		// A mail tool following marketing.* stays in step (security pass 2026-10-16).
		if ( $changed && in_array( $marketing, array( 'subscribed', 'unsubscribed' ), true ) ) {
			$this->activities->record( Activity::by( $actor, 'marketing_' . $marketing, $keep->id ) );
			$this->events->dispatch( 'marketing_' . $marketing, array( $keep, $actor ) );
		}
		return $keep;
	}

	/**
	 * One contact.
	 *
	 * @param Actor  $actor Actor; needs kwazi_view_contacts.
	 * @param string $uuid  Contact id.
	 *
	 * @throws ForbiddenException Missing capability.
	 * @throws NotFoundException  Unknown, deleted or invisible contact.
	 */
	public function get( Actor $actor, string $uuid ): Contact {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		return $this->hydrate( array( $this->visible( $actor, $uuid ) ) )[0];
	}

	/**
	 * Visible contacts by internal id, skipping deleted ones. For lists that join contacts.
	 *
	 * @param Actor $actor Actor; needs kwazi_view_contacts.
	 * @param int[] $ids   Internal ids.
	 * @return Contact[]
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	public function by_ids( Actor $actor, array $ids ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		return $this->hydrate(
			array_values(
				array_filter(
					$this->contacts->by_ids( $ids ),
					fn( Contact $contact ) => null === $contact->deleted_at && $this->can_see( $actor, $contact )
				)
			)
		);
	}

	/**
	 * One page of contacts, newest first.
	 *
	 * @param Actor        $actor Actor; needs kwazi_view_contacts (and kwazi_delete_contacts for the trash).
	 * @param ContactQuery $query Filters.
	 * @return Page<Contact>
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	public function find( Actor $actor, ContactQuery $query ): Page {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		if ( $query->include_deleted ) {
			$this->require( $actor, Capability::DELETE_CONTACTS );
		}
		$query        = clone $query;
		$query->limit = max( 1, min( 100, $query->limit ) );
		$query->tag   = null === $query->tag ? null : Input::slug( $query->tag );

		$page = $this->contacts->find( $query, $this->permissions->sees_all_contacts( $actor ) ? null : $actor->user_id );
		return new Page( $this->hydrate( $page->items ), $page->next_cursor, $page->total );
	}

	/**
	 * The existing contact with the same email address (trash included): the only thing that makes two contacts the same.
	 * A contact the actor may not see is reported without any data.
	 *
	 * @param Actor       $actor Actor; needs kwazi_view_contacts.
	 * @param string|null $email Email address.
	 * @return array<int, array{id: string|null, visible: bool, match: string}>
	 *
	 * @throws ForbiddenException Missing capability.
	 */
	public function find_duplicates( Actor $actor, ?string $email ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		$email = mb_strtolower( trim( (string) $email ) );
		$found = '' === $email ? null : $this->contacts->by_email( $email );
		if ( null === $found ) {
			return array();
		}
		$visible = $this->can_see( $actor, $found );
		return array(
			array(
				'id'      => $visible ? $found->uuid : null,
				'visible' => $visible,
				'match'   => 'email',
			),
		);
	}

	/**
	 * Adds a plain-text note to the timeline. Stored as typed; escaped on output.
	 *
	 * @param Actor  $actor Actor; needs kwazi_edit_contacts.
	 * @param string $uuid  Contact id.
	 * @param string $body  Note text.
	 *
	 * @throws ForbiddenException  Missing capability.
	 * @throws NotFoundException   Unknown or invisible contact.
	 * @throws ValidationException Empty or too long.
	 */
	public function add_note( Actor $actor, string $uuid, string $body ): Activity {
		$this->require( $actor, Capability::EDIT_CONTACTS );
		$contact = $this->visible( $actor, $uuid );
		try {
			$body = Input::text( $body, 65535 );
		} catch ( \InvalidArgumentException $e ) {
			ValidationException::raise( array( 'body' => $e->getMessage() ) );
		}
		if ( '' === $body ) {
			ValidationException::raise( array( 'body' => 'required' ) );
		}

		$note = $this->activities->record( Activity::by( $actor, 'note', $contact->id, null, array(), $body ) );
		$this->events->dispatch( 'note_added', array( $note, $contact, $actor ) );
		return $note;
	}

	/**
	 * Timeline of a contact, newest first.
	 *
	 * @param Actor       $actor  Actor; needs kwazi_view_contacts and must see the contact.
	 * @param string      $uuid   Contact id.
	 * @param int         $limit  Entries per page (1-100).
	 * @param string|null $cursor Cursor from the previous page.
	 * @return Page<Activity>
	 */
	public function activities( Actor $actor, string $uuid, int $limit = 25, ?string $cursor = null ): Page {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		$contact = $this->visible( $actor, $uuid );
		$limit   = max( 1, min( 100, $limit ) );
		$items   = $this->activities->for_contact( (int) $contact->id, $limit + 1, Page::after_id( $cursor ) );

		$more  = count( $items ) > $limit;
		$items = array_slice( $items, 0, $limit );
		$last  = end( $items );
		// The cursor follows the page as read, also when appointments of colleagues are left out.
		return new Page( $this->own_appointments( $actor, $items ), $more && $last ? Page::cursor_for( (int) $last->id ) : null );
	}

	/**
	 * Without "see everything", appointment entries only where the actor is the staff member, as
	 * /appointments (B85, Boyd 2026-10-29). A page can then hold fewer entries than the limit.
	 *
	 * @param Actor      $actor Actor.
	 * @param Activity[] $items Entries.
	 * @return Activity[]
	 */
	private function own_appointments( Actor $actor, array $items ): array {
		if ( $this->permissions->sees_all_contacts( $actor ) ) {
			return $items;
		}
		return array_values( array_filter( $items, static fn( Activity $a ) => ! isset( $a->data['appointment'] ) || ( $a->data['staff'] ?? null ) === $actor->user_id ) );
	}

	/**
	 * The consents of a contact, oldest first, with the text as the person saw it. Form consents
	 * are not verified (a public form proves no identity); confirmed marketing consent is.
	 *
	 * @param Actor  $actor Actor; needs kwazi_view_contacts and must see the contact.
	 * @param string $uuid  Public id.
	 * @return array<int, array{purpose: string, granted: bool, verified: bool, text: string, created_at: string}>
	 */
	public function consents( Actor $actor, string $uuid ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		return $this->contacts->consents( (int) $this->visible( $actor, $uuid )->id );
	}

	/**
	 * The newest timeline entries about the contacts the actor may see, each with the id and name
	 * of its contact. Contacts in the trash are left out.
	 *
	 * @param Actor $actor Actor; needs kwazi_view_contacts.
	 * @param int   $limit Entries (1-50).
	 * @return Activity[]
	 */
	public function recent_activities( Actor $actor, int $limit = 10 ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		$items    = $this->own_appointments( $actor, $this->activities->recent( max( 1, min( 50, $limit ) ), $this->permissions->sees_all_contacts( $actor ) ? null : (int) $actor->user_id ) );
		$contacts = array();
		foreach ( $this->contacts->by_ids( array_values( array_unique( array_map( static fn( Activity $a ) => (int) $a->contact_id, $items ) ) ) ) as $contact ) {
			$contacts[ (int) $contact->id ] = array(
				'id'   => $contact->uuid,
				'name' => $contact->display_name(),
			);
		}
		foreach ( $items as $activity ) {
			$activity->contact = $contacts[ (int) $activity->contact_id ] ?? null;
		}
		return $items;
	}

	/**
	 * All tags, by slug: only those on contacts the actor may see, or on no contact yet, with how many
	 * of those contacts carry them.
	 *
	 * @param Actor $actor Actor; needs kwazi_view_contacts.
	 * @return array<int, array{name: string, slug: string, contacts: int}>
	 */
	public function tags( Actor $actor ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		return $this->contacts->tags( $this->permissions->sees_all_contacts( $actor ) ? null : $actor->user_id );
	}

	/**
	 * The sources contacts came from, for a filter: only of the contacts the actor may see.
	 *
	 * @param Actor $actor Actor; needs kwazi_view_contacts.
	 * @return string[]
	 */
	public function sources( Actor $actor ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		return $this->contacts->sources( $this->permissions->sees_all_contacts( $actor ) ? null : $actor->user_id );
	}

	/**
	 * New contacts per source since a moment (docs/specs/herkomst.md), of the contacts the actor sees.
	 *
	 * @param Actor  $actor Actor; needs kwazi_view_contacts.
	 * @param string $touch first or last.
	 * @param string $since UTC datetime.
	 * @return array<int, array{source: string, medium: string, count: int}> Source '' = unknown.
	 */
	public function source_counts( Actor $actor, string $touch, string $since ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		return $this->contacts->source_counts( 'last' === $touch ? 'last' : 'first', $since, $this->permissions->sees_all_contacts( $actor ) ? null : $actor->user_id );
	}

	/**
	 * Creates a tag, or returns the existing one with the same slug.
	 *
	 * @param Actor  $actor Actor; needs kwazi_edit_contacts.
	 * @param string $name  Tag name.
	 * @return array{0: array{name: string, slug: string}, 1: bool} The tag, and whether it is new.
	 */
	public function create_tag( Actor $actor, string $name ): array {
		$this->require( $actor, Capability::EDIT_CONTACTS );
		try {
			$name = Input::line( $name, 100 );
		} catch ( \InvalidArgumentException $e ) {
			ValidationException::raise( array( 'name' => $e->getMessage() ) );
		}
		$slug = Input::slug( $name );
		if ( '' === $slug ) {
			ValidationException::raise( array( 'name' => 'required' ) );
		}

		$existing = $this->contacts->tag( $slug );
		if ( null !== $existing ) {
			return array( $existing, false );
		}
		// Another request may have made it since the check: then it is not ours to announce.
		if ( ! $this->contacts->create_tag( $name, $slug ) ) {
			return array(
				$this->contacts->tag( $slug ) ?? array(
					'name' => $name,
					'slug' => $slug,
				),
				false,
			);
		}
		$tag = array(
			'name' => $name,
			'slug' => $slug,
		);
		$this->events->dispatch( 'tag_created', array( $tag, $actor ) );
		return array( $tag, true );
	}

	/**
	 * Renames a tag (B68). The slug follows the name; the contacts keep the tag.
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_crm (it changes contacts of everyone).
	 * @param string $slug  Current slug.
	 * @param string $name  New name.
	 * @return array{name: string, slug: string}
	 *
	 * @throws NotFoundException   Unknown tag.
	 * @throws DuplicateException  Another tag has that name.
	 * @throws ValidationException Empty or too long name.
	 */
	public function rename_tag( Actor $actor, string $slug, string $name ): array {
		$this->require( $actor, Capability::MANAGE_CRM );
		$before = $this->contacts->tag( $slug );
		if ( null === $before ) {
			NotFoundException::raise( 'tag' );
		}
		try {
			$name = Input::line( $name, 100 );
		} catch ( \InvalidArgumentException $e ) {
			ValidationException::raise( array( 'name' => $e->getMessage() ) );
		}
		$new_slug = Input::slug( $name );
		if ( '' === $new_slug ) {
			ValidationException::raise( array( 'name' => 'required' ) );
		}
		if ( ! $this->contacts->rename_tag( $slug, $name, $new_slug ) ) {
			DuplicateException::raise( null );
		}
		$tag = array(
			'name' => $name,
			'slug' => $new_slug,
		);
		$this->events->dispatch( 'tag_renamed', array( $tag, $before, $actor ) );
		return $tag;
	}

	/**
	 * Takes a tag off every contact and deletes it (B68).
	 *
	 * @param Actor  $actor Actor; needs kwazi_manage_crm.
	 * @param string $slug  Slug.
	 * @return int Contacts that had it.
	 *
	 * @throws NotFoundException Unknown tag.
	 */
	public function delete_tag( Actor $actor, string $slug ): int {
		$this->require( $actor, Capability::MANAGE_CRM );
		$tag = $this->contacts->tag( $slug );
		if ( null === $tag ) {
			NotFoundException::raise( 'tag' );
		}
		$count = $this->contacts->delete_tag( $slug );
		$this->events->dispatch( 'tag_deleted', array( $tag, $count, $actor ) );
		return $count;
	}

	/**
	 * Validates contact input with the same rules as create() and update(), without writing.
	 *
	 * @param array<string, mixed> $data Same shape as create().
	 *
	 * @throws ValidationException Invalid input.
	 */
	public function check( array $data ): void {
		$this->validate( $data );
	}

	/**
	 * Permanently removes contacts that were in the trash before a moment. Runs from cron.
	 *
	 * @param string $utc UTC datetime, Y-m-d H:i:s.
	 * @return int Number of contacts removed.
	 */
	public function purge_deleted_before( string $utc ): int {
		return $this->contacts->purge_deleted_before( $utc );
	}

	/**
	 * Whether the actor may see this contact: everything, or only what they own.
	 *
	 * @param Actor   $actor   Actor.
	 * @param Contact $contact Contact.
	 */
	public function can_see( Actor $actor, Contact $contact ): bool {
		return $this->permissions->sees_all_contacts( $actor )
			|| ( null !== $actor->user_id && $contact->owner_user_id === $actor->user_id );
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
	 * A contact the actor may see. Invisible looks exactly like unknown, so nothing leaks.
	 *
	 * @param Actor  $actor           Actor.
	 * @param string $uuid            Contact id.
	 * @param bool   $include_deleted Also return contacts in the trash.
	 *
	 * @throws NotFoundException Unknown, deleted or invisible.
	 */
	private function visible( Actor $actor, string $uuid, bool $include_deleted = false ): Contact {
		$contact = $this->contacts->by_uuid( $uuid );
		if ( null === $contact || ( null !== $contact->deleted_at && ! $include_deleted ) || ! $this->can_see( $actor, $contact ) ) {
			NotFoundException::raise( 'contact' );
		}
		return $contact;
	}

	/**
	 * Only kwazi_manage_crm, or the current owner, may give a contact to someone else.
	 *
	 * @param Actor        $actor     Actor.
	 * @param Contact|null $current   Contact before the change, null on create.
	 * @param int|null     $new_owner New owner.
	 *
	 * @throws ForbiddenException  Not allowed.
	 * @throws ValidationException New owner is not a Kwazi user.
	 */
	private function check_owner( Actor $actor, ?Contact $current, ?int $new_owner ): void {
		$allowed = $new_owner === $actor->user_id
			|| $this->permissions->can( $actor, Capability::MANAGE_CRM )
			|| ( null !== $current && null !== $actor->user_id && $current->owner_user_id === $actor->user_id );
		if ( ! $allowed ) {
			ForbiddenException::raise( 'owner_user_id' );
		}
		if ( null !== $new_owner && ! $this->permissions->is_staff( $new_owner ) ) {
			ValidationException::raise( array( 'owner_user_id' => 'invalid_owner' ) );
		}
	}

	/**
	 * A new or changed address starts without consent, unless it is on the blocklist:
	 * then it stays unsubscribed, also after deleting or erasing the earlier contact.
	 *
	 * @param Contact $contact Contact with its new email address.
	 */
	private function marketing_for_address( Contact $contact ): void {
		$blocked   = null !== $contact->email && null !== $this->marketing->blocked_since( $this->hasher->hash( $contact->email ) );
		$marketing = $blocked ? 'unsubscribed' : 'none';
		if ( $marketing !== $contact->marketing ) {
			$contact->marketing            = $marketing;
			$contact->marketing_updated_at = gmdate( 'Y-m-d H:i:s' );
		}
	}

	/**
	 * A contact needs a name, an email address or a phone number.
	 *
	 * @param Contact $contact Contact.
	 *
	 * @throws ValidationException When all are empty.
	 */
	private function assert_identifiable( Contact $contact ): void {
		if ( '' === $contact->first_name . $contact->last_name . $contact->phone && null === $contact->email ) {
			ValidationException::raise( array( 'first_name' => 'name_email_or_phone_required' ) );
		}
	}

	/**
	 * Runs the writes of a contact in one transaction. A parallel request (a double click) can save
	 * the same address after our check; the unique key then refuses the row, and the answer is the
	 * one the check would have given (DuplicateException), not a crash.
	 *
	 * @param Actor    $actor   Actor.
	 * @param Contact  $contact Contact being saved.
	 * @param callable $writes  The writes.
	 *
	 * @throws \RuntimeException Any other refused write, unchanged.
	 */
	private function write( Actor $actor, Contact $contact, callable $writes ): void {
		try {
			$this->transactions->run( $writes );
		} catch ( \RuntimeException $e ) {
			$this->assert_unique_email( $actor, $contact );
			throw $e;
		}
	}

	/**
	 * Same email address (trash included) means same contact.
	 *
	 * @param Actor   $actor   Actor.
	 * @param Contact $contact Contact with its new email address.
	 *
	 * @throws DuplicateException Address in use by another contact.
	 */
	private function assert_unique_email( Actor $actor, Contact $contact ): void {
		if ( null === $contact->email ) {
			return;
		}
		$existing = $this->contacts->by_email( $contact->email );
		if ( null !== $existing && $existing->id !== $contact->id ) {
			DuplicateException::raise( $this->can_see( $actor, $existing ) ? $existing->uuid : null );
		}
	}

	/**
	 * Splits and validates input.
	 *
	 * @param array<string, mixed> $data Raw input.
	 * @return array{0: array<string, mixed>, 1: array<string, array{0: \Kwazi\Domain\Field\Field, 1: string|null}>, 2: string[]|null, 3: array{first?: Touch|null, last?: Touch|null}}
	 *
	 * @throws ValidationException On unknown properties or invalid values.
	 */
	private function validate( array $data ): array {
		$values = array();
		$errors = array();
		foreach ( $data as $name => $value ) {
			if ( 'fields' === $name || 'tags' === $name || 'attribution' === $name ) {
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

		$tags = null;
		if ( array_key_exists( 'tags', $data ) ) {
			try {
				$tags = $this->clean_tags( $data['tags'] );
			} catch ( \InvalidArgumentException $e ) {
				$errors['tags'] = $e->getMessage();
			}
		}
		$attribution = array();
		if ( array_key_exists( 'attribution', $data ) ) {
			$raw = $data['attribution'];
			if ( ! is_array( $raw ) || array() !== array_diff( array_keys( $raw ), array( 'first', 'last' ) ) ) {
				$errors['attribution'] = 'invalid';
				$raw                   = array();
			}
			foreach ( $raw as $touch => $value ) {
				if ( null === $value ) {
					$attribution[ $touch ] = null;
					continue;
				}
				try {
					$attribution[ $touch ] = Touch::from_array( $value, time() );
				} catch ( \InvalidArgumentException $e ) {
					$errors[ 'attribution.' . $touch ] = $e->getMessage();
				}
			}
		}
		if ( $errors ) {
			ValidationException::raise( $errors );
		}

		$custom = array_key_exists( 'fields', $data ) ? $this->fields->validate( 'contact', $data['fields'] ) : array();
		return array( $values, $custom, $tags, $attribution );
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
			case 'email':
				$email = Input::email( $value );
				return '' === $email ? null : $email;
			case 'phone':
				return Input::phone( $value );
			case 'status':
				if ( ! in_array( $value, Contact::STATUSES, true ) ) {
					throw new \InvalidArgumentException( 'invalid_status' );
				}
				return $value;
			case 'owner_user_id':
				return Input::user_id( $value );
			case 'source':
				return Input::line( $value, 50 );
			default:
				return Input::line( $value, 100 );
		}
	}

	/**
	 * Tag names, unique by slug.
	 *
	 * @param mixed $tags Raw list.
	 * @return string[]
	 *
	 * @throws \InvalidArgumentException With an error code.
	 */
	private function clean_tags( mixed $tags ): array {
		if ( ! is_array( $tags ) ) {
			throw new \InvalidArgumentException( 'invalid' );
		}
		$clean = array();
		foreach ( $tags as $tag ) {
			$name = Input::line( $tag, 100 );
			$slug = Input::slug( $name );
			if ( '' !== $slug ) {
				$clean[ $slug ] = $name;
			}
		}
		return array_values( $clean );
	}

	/**
	 * Fires contact_tagged and contact_untagged with exactly the tags that came or went, so a webhook can
	 * follow one tag (Boyd, 2026-10-29). Names as the tags are called, in slug order.
	 *
	 * @param Contact  $contact Contact as stored now, with its tags.
	 * @param string[] $before  Its tag names before.
	 * @param Actor    $actor   Who changed them.
	 */
	private function tag_events( Contact $contact, array $before, Actor $actor ): void {
		$only = static function ( array $names, array $not ): array {
			$slugs = array_map( static fn( string $name ) => Input::slug( $name ), $not );
			$out   = array();
			foreach ( $names as $name ) {
				$slug = Input::slug( $name );
				if ( ! in_array( $slug, $slugs, true ) ) {
					$out[ $slug ] = $name;
				}
			}
			ksort( $out );
			return array_values( $out );
		};
		$added   = $only( $contact->tags, $before );
		$removed = $only( $before, $contact->tags );
		if ( array() !== $added ) {
			$this->events->dispatch( 'contact_tagged', array( $contact, $added, $actor ) );
		}
		if ( array() !== $removed ) {
			$this->events->dispatch( 'contact_untagged', array( $contact, $removed, $actor ) );
		}
	}

	/**
	 * Sorted slugs, to compare tag lists.
	 *
	 * @param string[] $names Tag names.
	 * @return string[]
	 */
	private function tag_slugs( array $names ): array {
		$slugs = array_unique( array_map( static fn( string $name ) => Input::slug( $name ), $names ) );
		sort( $slugs );
		return $slugs;
	}

	/**
	 * Saves the touches of a validated attribution: the first only when the contact has none (it is
	 * never overwritten), the last when it differs; null removes a touch (rights checked by update()).
	 * Called inside the write transaction.
	 *
	 * @param Contact                                      $contact     Contact as stored, with its attribution.
	 * @param array{first?: Touch|null, last?: Touch|null} $attribution Validated touches.
	 * @return array<string, array{0: mixed, 1: mixed}> The change, for the timeline and the event; empty when nothing changed.
	 */
	private function attribute( Contact $contact, array $attribution ): array {
		$before = array_map( static fn( ?Touch $touch ) => $touch?->to_array(), $contact->attribution );
		$after  = $before;
		foreach ( array( 'first', 'last' ) as $touch ) {
			if ( array_key_exists( $touch, $attribution ) && null === $attribution[ $touch ] && null !== $before[ $touch ] ) {
				$this->contacts->clear_attribution( (int) $contact->id, $touch );
				$after[ $touch ] = null;
			}
		}
		if ( isset( $attribution['first'] ) && null === $before['first'] ) {
			$this->contacts->set_attribution( (int) $contact->id, 'first', $attribution['first'] );
			$after['first'] = $attribution['first']->to_array();
		}
		if ( isset( $attribution['last'] ) && $attribution['last']->to_array() !== $before['last'] ) {
			$this->contacts->set_attribution( (int) $contact->id, 'last', $attribution['last'] );
			$after['last'] = $attribution['last']->to_array();
		}
		return $after === $before ? array() : array( 'attribution' => array( $before, $after ) );
	}

	/**
	 * Fresh copy from storage, with fields.
	 *
	 * @param Contact $contact Contact.
	 */
	private function reload( Contact $contact ): Contact {
		return $this->hydrate( array( $this->contacts->by_uuid( $contact->uuid ) ?? $contact ) )[0];
	}

	/**
	 * Adds custom field values in one query.
	 *
	 * @param Contact[] $contacts Contacts.
	 * @return Contact[]
	 */
	private function hydrate( array $contacts ): array {
		$values = $this->fields->values_for( 'contact', array_map( static fn( Contact $c ) => (int) $c->id, $contacts ) );
		foreach ( $contacts as $contact ) {
			$contact->fields = $values[ (int) $contact->id ] ?? array();
		}
		return $contacts;
	}
}

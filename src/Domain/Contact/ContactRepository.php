<?php
/**
 * Port: contact storage.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Contact;

use Kwazi\Domain\Shared\Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores contacts and their tags. Reads include soft-deleted contacts unless stated otherwise.
 */
interface ContactRepository {

	/**
	 * Inserts and sets the id.
	 *
	 * @param Contact $contact New contact.
	 */
	public function insert( Contact $contact ): Contact;

	/**
	 * Saves the columns (not tags or fields).
	 *
	 * @param Contact $contact Existing contact.
	 */
	public function update( Contact $contact ): void;

	/**
	 * By public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function by_uuid( string $uuid ): ?Contact;

	/**
	 * By normalised email address.
	 *
	 * @param string $email Lowercased email.
	 */
	public function by_email( string $email ): ?Contact;


	/**
	 * Saves the kept contact, moves tags, organization links, timeline, consents, submissions,
	 * appointments and empty field values of the other to it and deletes the other, all or nothing.
	 *
	 * @param Contact $kept     Kept contact, with its merged values.
	 * @param int     $other_id Internal id of the contact that disappears.
	 */
	public function merge( Contact $kept, int $other_id ): void;

	/**
	 * By internal ids.
	 *
	 * @param int[] $ids Internal ids.
	 * @return Contact[]
	 */
	public function by_ids( array $ids ): array;

	/**
	 * One page, newest first, with the total number of matches. Contacts come with
	 * their primary organization and last activity.
	 *
	 * @param ContactQuery $query      Filters.
	 * @param int|null     $only_owner Restrict to this owner (visibility "own").
	 * @return Page<Contact>
	 */
	public function find( ContactQuery $query, ?int $only_owner ): Page;

	/**
	 * Adds tags (created when new), or replaces all tags.
	 *
	 * @param int      $contact_id Internal id.
	 * @param string[] $names      Tag names.
	 * @param bool     $replace    Remove tags that are not in the list.
	 */
	public function set_tags( int $contact_id, array $names, bool $replace ): void;

	/**
	 * All tags, by slug, with how many contacts carry them (with an owner: only tags on their contacts
	 * or on no contact at all, and only their contacts counted).
	 *
	 * @param int|null $only_owner Restrict to this owner.
	 * @return array<int, array{name: string, slug: string, contacts: int}>
	 */
	public function tags( ?int $only_owner = null ): array;

	/**
	 * The sources contacts came from, alphabetically (only of one owner's contacts if given).
	 *
	 * @param int|null $only_owner Restrict to this owner.
	 * @return string[]
	 */
	public function sources( ?int $only_owner ): array;

	/**
	 * One tag.
	 *
	 * @param string $slug Slug.
	 * @return array{name: string, slug: string}|null
	 */
	public function tag( string $slug ): ?array;

	/**
	 * Creates a tag (no-op when the slug exists).
	 *
	 * @param string $name Name.
	 * @param string $slug Slug.
	 * @return bool Whether this call created it.
	 */
	public function create_tag( string $name, string $slug ): bool;

	/**
	 * Gives a tag a new name and slug; its links to contacts stay.
	 *
	 * @param string $slug     Current slug.
	 * @param string $name     New name.
	 * @param string $new_slug New slug.
	 * @return bool False when another tag has the new slug.
	 */
	public function rename_tag( string $slug, string $name, string $new_slug ): bool;

	/**
	 * Removes a tag from every contact and deletes it.
	 *
	 * @param string $slug Slug.
	 * @return int Contacts that had it.
	 */
	public function delete_tag( string $slug ): int;

	/**
	 * Permanently removes contacts soft-deleted before a moment, with everything linked to them.
	 *
	 * @param string $utc UTC datetime.
	 * @return int Number of contacts removed.
	 */
	public function purge_deleted_before( string $utc ): int;

	/**
	 * Consent records of a contact, oldest first. verified = the person proved they own the address
	 * (e.g. double opt-in); consents from a public form are not verified.
	 *
	 * @param int $contact_id Internal id.
	 * @return array<int, array{purpose: string, granted: bool, verified: bool, text: string, created_at: string}>
	 */
	public function consents( int $contact_id ): array;

	/**
	 * Permanently removes one contact with everything linked to it.
	 *
	 * @param int $contact_id Internal id.
	 */
	public function erase( int $contact_id ): void;

	/**
	 * Saves the first or last touch of a contact (replaces the one there was).
	 *
	 * @param int    $contact_id Internal id.
	 * @param string $touch      first or last.
	 * @param Touch  $value      Touch.
	 */
	public function set_attribution( int $contact_id, string $touch, Touch $value ): void;

	/**
	 * Removes the first or last touch of a contact.
	 *
	 * @param int    $contact_id Internal id.
	 * @param string $touch      first or last.
	 */
	public function clear_attribution( int $contact_id, string $touch ): void;

	/**
	 * New contacts per source and medium since a moment, most first (only of one owner's contacts if given).
	 * Contacts without that touch count as source ''.
	 *
	 * @param string   $touch      first or last.
	 * @param string   $since      UTC datetime; contacts created since.
	 * @param int|null $only_owner Restrict to this owner.
	 * @return array<int, array{source: string, medium: string, count: int}>
	 */
	public function source_counts( string $touch, string $since, ?int $only_owner ): array;

	/**
	 * Appointments of a contact that are still coming (pending or confirmed, not over).
	 *
	 * @param int    $contact_id Internal id.
	 * @param string $now        UTC datetime.
	 */
	public function upcoming_appointments( int $contact_id, string $now ): int;
}

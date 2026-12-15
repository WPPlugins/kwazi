<?php
/**
 * Port: organization storage and the links between organizations and contacts.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Organization;

use Kwazi\Domain\Shared\Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores organizations. Reads include soft-deleted organizations unless stated otherwise.
 */
interface OrganizationRepository {

	/**
	 * Inserts and sets the id.
	 *
	 * @param Organization $organization New organization.
	 */
	public function insert( Organization $organization ): Organization;

	/**
	 * Saves the columns.
	 *
	 * @param Organization $organization Existing organization.
	 */
	public function update( Organization $organization ): void;

	/**
	 * By public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function by_uuid( string $uuid ): ?Organization;

	/**
	 * By internal ids.
	 *
	 * @param int[] $ids Internal ids.
	 * @return Organization[]
	 */
	public function by_ids( array $ids ): array;

	/**
	 * One page of organizations that are not deleted, newest first, with a total,
	 * the number of linked people and the last organization-level activity.
	 *
	 * @param OrganizationQuery $query       Filters.
	 * @param int|null          $count_owner Only count people owned by this user (visibility "own").
	 * @return Page<Organization>
	 */
	public function find( OrganizationQuery $query, ?int $count_owner ): Page;

	/**
	 * Links a contact, or updates the link. A contact has at most one primary organization.
	 *
	 * @param int         $organization_id Internal id.
	 * @param int         $contact_id      Internal id.
	 * @param string|null $role            Role, e.g. "Owner".
	 * @param bool        $is_primary      Primary organization of the contact.
	 */
	public function link( int $organization_id, int $contact_id, ?string $role, bool $is_primary ): void;

	/**
	 * Removes a link.
	 *
	 * @param int $organization_id Internal id.
	 * @param int $contact_id      Internal id.
	 */
	public function unlink( int $organization_id, int $contact_id ): void;

	/**
	 * Links of an organization.
	 *
	 * @param int $organization_id Internal id.
	 * @return array<int, array{contact_id: int, role: string|null, is_primary: bool}>
	 */
	public function people( int $organization_id ): array;

	/**
	 * Links of a contact.
	 *
	 * @param int $contact_id Internal id.
	 * @return array<int, array{organization_id: int, role: string|null, is_primary: bool}>
	 */
	public function of_contact( int $contact_id ): array;

	/**
	 * The oldest organization with this VAT number, not deleted.
	 *
	 * @param string $vat_number Cleaned VAT number.
	 */
	public function by_vat( string $vat_number ): ?Organization;

	/**
	 * Clears email and phone of these organizations where they hold this email address (made from a
	 * person's own details, e.g. a sole trader's form), for an erasure.
	 *
	 * @param string $email Email address, lower case.
	 * @param int[]  $ids   Organizations linked to the erased person.
	 * @return int Organizations changed.
	 */
	public function forget_email( string $email, array $ids ): int;

	/**
	 * The oldest organization with the same name key (OrganizationName::key), not deleted.
	 *
	 * @param string $name Name.
	 */
	public function by_name( string $name ): ?Organization;

	/**
	 * Organizations that are not deleted with this name key, VAT number or email address, oldest first.
	 * Empty values never match.
	 *
	 * @param string $name_key   Name key.
	 * @param string $vat_number Cleaned VAT number.
	 * @param string $email      Email address.
	 * @return Organization[]
	 */
	public function similar( string $name_key, string $vat_number, string $email ): array;

	/**
	 * Pairs that share a name key, VAT number or email address and were not marked as different.
	 *
	 * @param int $limit Maximum number of pairs.
	 * @return array<int, array{0: int, 1: int}> Internal ids, lowest first.
	 */
	public function possible_pairs( int $limit ): array;

	/**
	 * Remembers that two organizations are not the same.
	 *
	 * @param int $first_id  Internal id.
	 * @param int $second_id Internal id.
	 */
	public function dismiss_pair( int $first_id, int $second_id ): void;

	/**
	 * Saves the kept organization, moves people, timeline, submissions and empty field values
	 * of the other to it and deletes the other, all or nothing.
	 *
	 * @param Organization $kept     Kept organization, with its merged values.
	 * @param int          $other_id Internal id of the organization that disappears.
	 */
	public function merge( Organization $kept, int $other_id ): void;
}

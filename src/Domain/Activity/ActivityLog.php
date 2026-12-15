<?php
/**
 * Port: the timeline store.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Activity;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records and reads timeline entries.
 */
interface ActivityLog {

	/**
	 * Stores an entry and sets its id.
	 *
	 * @param Activity $activity Entry.
	 */
	public function record( Activity $activity ): Activity;

	/**
	 * Entries of a contact, newest first.
	 *
	 * @param int      $contact_id Internal contact id.
	 * @param int      $limit      Maximum number of entries.
	 * @param int|null $before_id  Only entries older than this id (pagination).
	 * @return Activity[]
	 */
	public function for_contact( int $contact_id, int $limit, ?int $before_id = null ): array;

	/**
	 * Entries of an organization and of the given people, newest first. Entries about anyone
	 * else are left out, and so are entries of these people about another organization.
	 *
	 * @param int      $organization_id Internal organization id.
	 * @param int[]    $contact_ids     Internal ids of the people to include.
	 * @param int      $limit           Maximum number of entries.
	 * @param int|null $before_id       Only entries older than this id.
	 * @return Activity[]
	 */
	public function for_organization( int $organization_id, array $contact_ids, int $limit, ?int $before_id = null ): array;

	/**
	 * The newest entries about contacts that are not in the trash, across all contacts or only
	 * those of one owner.
	 *
	 * @param int      $limit         Maximum number of entries.
	 * @param int|null $owner_user_id Only contacts of this owner, or null for all.
	 * @return Activity[]
	 */
	public function recent( int $limit, ?int $owner_user_id ): array;
}

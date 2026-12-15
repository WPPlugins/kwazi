<?php
/**
 * The timeline in the Kwazi activities table.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Activity\Activity;
use Kwazi\Domain\Activity\ActivityLog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables; there is no WordPress API or object cache for them.
// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN() lists: placeholders and arguments are built together (covered by integration tests).

/**
 * WordPress implementation of the ActivityLog port.
 */
final class WpActivityLog implements ActivityLog {

	/**
	 * Stores an entry and sets its id.
	 *
	 * @param Activity $activity Entry.
	 *
	 * @throws \RuntimeException When the database refuses the row.
	 */
	public function record( Activity $activity ): Activity {
		global $wpdb;
		$row = array(
			'contact_id'      => $activity->contact_id,
			'organization_id' => $activity->organization_id,
			'type'            => $activity->type,
			'subject'         => $activity->subject,
			'body'            => $activity->body,
			'data'            => array() === $activity->data ? null : wp_json_encode( $activity->data ),
			'user_id'         => $activity->user_id,
			'channel'         => $activity->channel,
			'actor_label'     => $activity->actor_label,
			'created_at'      => $activity->created_at,
		);
		if ( false === $wpdb->insert( $wpdb->prefix . 'kwazi_activities', $row ) ) {
			throw new \RuntimeException( 'Could not save the activity.' );
		}
		$activity->id = (int) $wpdb->insert_id;
		return $activity;
	}

	/**
	 * Entries of a contact, newest first.
	 *
	 * @param int      $contact_id Internal contact id.
	 * @param int      $limit      Maximum number of entries.
	 * @param int|null $before_id  Only entries older than this id.
	 * @return Activity[]
	 */
	public function for_contact( int $contact_id, int $limit, ?int $before_id = null ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE contact_id = %d AND id < %d ORDER BY id DESC LIMIT %d',
				$wpdb->prefix . 'kwazi_activities',
				$contact_id,
				$before_id ?? PHP_INT_MAX,
				$limit
			),
			ARRAY_A
		);
		return array_map( array( $this, 'hydrate' ), $rows );
	}

	/**
	 * Entries of an organization and of the given people, newest first.
	 *
	 * @param int      $organization_id Internal organization id.
	 * @param int[]    $contact_ids     Internal ids of the people to include.
	 * @param int      $limit           Maximum number of entries.
	 * @param int|null $before_id       Only entries older than this id.
	 * @return Activity[]
	 */
	public function for_organization( int $organization_id, array $contact_ids, int $limit, ?int $before_id = null ): array {
		global $wpdb;
		$ids = array_map( 'intval', $contact_ids );
		// The organization's own events, plus what its people did that is not about another organization.
		$people = array() === $ids ? '' : ' OR (contact_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') AND (organization_id IS NULL OR organization_id = %d))';
		$args   = array() === $ids ? array() : array_merge( $ids, array( $organization_id ) );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $people is a fixed fragment with placeholders.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE ((organization_id = %d AND contact_id IS NULL){$people}) AND id < %d ORDER BY id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
				$wpdb->prefix . 'kwazi_activities',
				$organization_id,
				...array_merge( $args, array( $before_id ?? PHP_INT_MAX, $limit ) )
			),
			ARRAY_A
		);
		return array_map( array( $this, 'hydrate' ), $rows );
	}

	/**
	 * The newest entries about contacts that are not in the trash.
	 *
	 * @param int      $limit         Maximum number of entries.
	 * @param int|null $owner_user_id Only contacts of this owner, or null for all.
	 * @return Activity[]
	 */
	public function recent( int $limit, ?int $owner_user_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT a.* FROM %i a JOIN %i c ON c.id = a.contact_id WHERE c.deleted_at IS NULL AND ( %d = 0 OR c.owner_user_id = %d ) ORDER BY a.id DESC LIMIT %d',
				$wpdb->prefix . 'kwazi_activities',
				$wpdb->prefix . 'kwazi_contacts',
				null === $owner_user_id ? 0 : 1,
				(int) $owner_user_id,
				$limit
			),
			ARRAY_A
		);
		return array_map( array( $this, 'hydrate' ), $rows );
	}

	/**
	 * Row to activity.
	 *
	 * @param array<string, mixed> $row Database row.
	 */
	private function hydrate( array $row ): Activity {
		$activity                  = new Activity();
		$activity->id              = (int) $row['id'];
		$activity->contact_id      = null === $row['contact_id'] ? null : (int) $row['contact_id'];
		$activity->organization_id = null === $row['organization_id'] ? null : (int) $row['organization_id'];
		$activity->type            = $row['type'];
		$activity->subject         = $row['subject'];
		$activity->body            = (string) $row['body'];
		$activity->data            = null === $row['data'] ? array() : (array) json_decode( $row['data'], true );
		$activity->user_id         = null === $row['user_id'] ? null : (int) $row['user_id'];
		$activity->channel         = $row['channel'];
		$activity->actor_label     = $row['actor_label'];
		$activity->created_at      = $row['created_at'];
		return $activity;
	}
}

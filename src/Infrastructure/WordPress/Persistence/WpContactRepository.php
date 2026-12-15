<?php
/**
 * Contacts and tags in the Kwazi tables.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Contact\Contact;
use Kwazi\Domain\Contact\ContactQuery;
use Kwazi\Domain\Contact\ContactRepository;
use Kwazi\Domain\Contact\Touch;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables; there is no WordPress API or object cache for them.
// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN() lists and WHERE clauses: placeholders and arguments are built together (covered by integration tests).

/**
 * WordPress implementation of the ContactRepository port.
 */
final class WpContactRepository implements ContactRepository {

	private const COLUMNS = array( 'uuid', 'first_name', 'last_name', 'email', 'phone', 'status', 'source', 'owner_user_id', 'wp_user_id', 'marketing', 'marketing_updated_at', 'created_at', 'updated_at', 'deleted_at' );

	/**
	 * Inserts and sets the id.
	 *
	 * @param Contact $contact New contact.
	 *
	 * @throws \RuntimeException When the database refuses the row.
	 */
	public function insert( Contact $contact ): Contact {
		global $wpdb;
		if ( false === $wpdb->insert( $wpdb->prefix . 'kwazi_contacts', $this->row( $contact ) ) ) {
			throw new \RuntimeException( 'Could not save the contact.' );
		}
		$contact->id = (int) $wpdb->insert_id;
		return $contact;
	}

	/**
	 * Saves the columns.
	 *
	 * @param Contact $contact Existing contact.
	 *
	 * @throws \RuntimeException When the database refuses the row.
	 */
	public function update( Contact $contact ): void {
		global $wpdb;
		if ( false === $wpdb->update( $wpdb->prefix . 'kwazi_contacts', $this->row( $contact ), array( 'id' => $contact->id ) ) ) {
			throw new \RuntimeException( 'Could not save the contact.' );
		}
	}

	/**
	 * By public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function by_uuid( string $uuid ): ?Contact {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE uuid = %s', $wpdb->prefix . 'kwazi_contacts', $uuid ), ARRAY_A );
		return $row ? $this->hydrate( array( $row ) )[0] : null;
	}

	/**
	 * By normalised email address.
	 *
	 * @param string $email Lowercased email.
	 */
	public function by_email( string $email ): ?Contact {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', $wpdb->prefix . 'kwazi_contacts', $email ), ARRAY_A );
		return $row ? $this->hydrate( array( $row ) )[0] : null;
	}

	/**
	 * Saves the kept contact, moves tags, organization links, timeline, consents, submissions,
	 * appointments and empty field values of the other to it and deletes the other, all or nothing.
	 * Links the kept contact already has stay as they are; it keeps its primary organization.
	 *
	 * @param Contact $kept     Kept contact, with its merged values.
	 * @param int     $other_id Internal id of the contact that disappears.
	 */
	public function merge( Contact $kept, int $other_id ): void {
		Transaction::run(
			function () use ( $kept, $other_id ) {
				global $wpdb;
				$p    = $wpdb->prefix . 'kwazi_';
				$keep = (int) $kept->id;
				// The email address is unique: free it before the kept contact takes it over.
				Transaction::check( $wpdb->query( $wpdb->prepare( 'UPDATE %i SET email = NULL WHERE id = %d', $p . 'contacts', $other_id ) ) );
				Transaction::check( $wpdb->update( $p . 'contacts', $this->row( $kept ), array( 'id' => $keep ) ) );

				Transaction::check( $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (contact_id, tag_id) SELECT %d, tag_id FROM %i WHERE contact_id = %d', $p . 'contact_tags', $keep, $p . 'contact_tags', $other_id ) ) );
				$primary = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE contact_id = %d AND is_primary = 1', $p . 'contact_organizations', $keep ) ) > 0;
				Transaction::check( $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (contact_id, organization_id, role, is_primary) SELECT %d, organization_id, role, IF(%d, 0, is_primary) FROM %i WHERE contact_id = %d', $p . 'contact_organizations', $keep, (int) $primary, $p . 'contact_organizations', $other_id ) ) );
				WpFieldRepository::merge_values( 'contact', $keep, $other_id );
				// Origin: the earliest first touch and the latest last touch of both.
				$attribution = $p . 'contact_attribution';
				Transaction::check( $wpdb->query( $wpdb->prepare( 'REPLACE INTO %i (contact_id, touch, source, medium, campaign, content, term, click, landing_path, referrer_domain, touched_at, updated_at) SELECT %d, touch, source, medium, campaign, content, term, click, landing_path, referrer_domain, touched_at, updated_at FROM %i o WHERE o.contact_id = %d AND o.touch = %s AND NOT EXISTS (SELECT 1 FROM %i k WHERE k.contact_id = %d AND k.touch = %s AND k.touched_at <= o.touched_at)', $attribution, $keep, $attribution, $other_id, 'first', $attribution, $keep, 'first' ) ) );
				Transaction::check( $wpdb->query( $wpdb->prepare( 'REPLACE INTO %i (contact_id, touch, source, medium, campaign, content, term, click, landing_path, referrer_domain, touched_at, updated_at) SELECT %d, touch, source, medium, campaign, content, term, click, landing_path, referrer_domain, touched_at, updated_at FROM %i o WHERE o.contact_id = %d AND o.touch = %s AND NOT EXISTS (SELECT 1 FROM %i k WHERE k.contact_id = %d AND k.touch = %s AND k.touched_at >= o.touched_at)', $attribution, $keep, $attribution, $other_id, 'last', $attribution, $keep, 'last' ) ) );
				foreach ( array( 'activities', 'consents', 'submissions', 'appointments' ) as $table ) {
					Transaction::check( $wpdb->update( $p . $table, array( 'contact_id' => $keep ), array( 'contact_id' => $other_id ) ) );
				}
				$this->remove( array( $other_id ) );
			}
		);
	}

	/**
	 * By internal ids.
	 *
	 * @param int[] $ids Internal ids.
	 * @return Contact[]
	 */
	public function by_ids( array $ids ): array {
		global $wpdb;
		if ( array() === $ids ) {
			return array();
		}
		$ids  = array_map( 'intval', $ids );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders only.
				$wpdb->prefix . 'kwazi_contacts',
				...$ids
			),
			ARRAY_A
		);
		return $this->hydrate( $rows );
	}

	/**
	 * One page, newest first. Keyset pagination on the internal id.
	 *
	 * @param ContactQuery $query      Filters.
	 * @param int|null     $only_owner Restrict to this owner.
	 * @return Page<Contact>
	 */
	public function find( ContactQuery $query, ?int $only_owner ): Page {
		global $wpdb;
		$p     = $wpdb->prefix . 'kwazi_';
		$where = array( '1=1' );
		$args  = array( $p . 'contacts' );

		if ( ! $query->include_deleted ) {
			$where[] = 'c.deleted_at IS NULL';
		}
		if ( null !== $only_owner ) {
			$where[] = 'c.owner_user_id = %d';
			$args[]  = $only_owner;
		}
		if ( null !== $query->search && '' !== trim( $query->search ) ) {
			$like    = '%' . $wpdb->esc_like( trim( $query->search ) ) . '%';
			$where[] = "(c.first_name LIKE %s OR c.last_name LIKE %s OR CONCAT(c.first_name, ' ', c.last_name) LIKE %s OR c.email LIKE %s OR c.phone LIKE %s)";
			array_push( $args, $like, $like, $like, $like, $like );
		}
		if ( null !== $query->marketing ) {
			$where[] = 'c.marketing = %s';
			$args[]  = $query->marketing;
		}
		if ( null !== $query->status ) {
			$where[] = 'c.status = %s';
			$args[]  = $query->status;
		}
		if ( null !== $query->owner_user_id ) {
			$where[] = 'c.owner_user_id = %d';
			$args[]  = $query->owner_user_id;
		}
		if ( null !== $query->tag ) {
			$where[] = 'EXISTS (SELECT 1 FROM %i ct JOIN %i t ON t.id = ct.tag_id WHERE ct.contact_id = c.id AND t.slug = %s)';
			array_push( $args, $p . 'contact_tags', $p . 'tags', $query->tag );
		}
		if ( null !== $query->organization ) {
			$where[] = 'EXISTS (SELECT 1 FROM %i co JOIN %i o ON o.id = co.organization_id WHERE co.contact_id = c.id AND o.uuid = %s AND o.deleted_at IS NULL)';
			array_push( $args, $p . 'contact_organizations', $p . 'organizations', $query->organization );
		}
		if ( null !== $query->updated_since ) {
			$where[] = 'c.updated_at >= %s';
			$args[]  = $query->updated_since;
		}
		if ( null !== $query->created_since ) {
			$where[] = 'c.created_at >= %s';
			$args[]  = $query->created_since;
		}
		if ( null !== $query->source ) {
			$where[] = 'c.source = %s';
			$args[]  = $query->source;
		}
		if ( null !== $query->origin_source ) {
			$where[] = 'EXISTS (SELECT 1 FROM %i ca WHERE ca.contact_id = c.id AND ca.touch = %s AND ca.source = %s AND ( %d = 0 OR ca.medium = %s ))';
			array_push( $args, $p . 'contact_attribution', 'last' === $query->origin_touch ? 'last' : 'first', $query->origin_source, null === $query->origin_medium ? 0 : 1, (string) $query->origin_medium );
		}
		if ( null !== $query->appointment_from || null !== $query->appointment_to ) {
			$where[] = "EXISTS (SELECT 1 FROM %i a WHERE a.contact_id = c.id AND a.status NOT IN ('cancelled', 'declined') AND a.starts_at >= %s AND a.starts_at < %s)";
			array_push( $args, $p . 'appointments', $query->appointment_from ?? '1970-01-01 00:00:00', $query->appointment_to ?? '9999-12-31 23:59:59' );
		}
		if ( null !== $query->no_appointment_since ) {
			$where[] = "NOT EXISTS (SELECT 1 FROM %i a WHERE a.contact_id = c.id AND a.status NOT IN ('cancelled', 'declined') AND a.starts_at >= %s)";
			array_push( $args, $p . 'appointments', $query->no_appointment_since );
		}
		if ( null !== $query->ids ) {
			$ids     = array() === $query->ids ? array( '' ) : array_values( array_map( 'strval', $query->ids ) );
			$where[] = 'c.uuid IN (' . implode( ',', array_fill( 0, count( $ids ), '%s' ) ) . ')';
			array_push( $args, ...$ids );
		}
		// Counted on the first page only: a count is a scan of its own, not needed for every page.
		$total = empty( $query->cursor ) ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i c WHERE ' . implode( ' AND ', $where ), ...$args ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- WHERE clauses are fixed strings with placeholders.

		$after = Page::after_id( $query->cursor );
		if ( null !== $after ) {
			$where[] = 'c.id < %d';
			$args[]  = $after;
		}
		$args[] = $query->limit + 1;

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where only holds fixed SQL fragments with placeholders; every value goes through prepare().
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT c.* FROM %i c WHERE ' . implode( ' AND ', $where ) . ' ORDER BY c.id DESC LIMIT %d', ...$args ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- WHERE clauses are fixed strings with placeholders.
			ARRAY_A
		);

		$more = count( $rows ) > $query->limit;
		$rows = array_slice( $rows, 0, $query->limit );
		$last = end( $rows );
		return new Page( $this->hydrate( $rows ), $more && $last ? Page::cursor_for( (int) $last['id'] ) : null, $total );
	}

	/**
	 * Adds tags (created when new), or replaces all tags.
	 *
	 * @param int      $contact_id Internal id.
	 * @param string[] $names      Tag names.
	 * @param bool     $replace    Remove tags that are not in the list.
	 */
	public function set_tags( int $contact_id, array $names, bool $replace ): void {
		global $wpdb;
		$p = $wpdb->prefix . 'kwazi_';
		if ( $replace ) {
			$wpdb->delete( $p . 'contact_tags', array( 'contact_id' => $contact_id ) );
		}
		foreach ( $names as $name ) {
			$slug = Input::slug( $name );
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (name, slug) VALUES (%s, %s)', $p . 'tags', $name, $slug ) );
			$tag_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE slug = %s', $p . 'tags', $slug ) );
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (contact_id, tag_id) VALUES (%d, %d)', $p . 'contact_tags', $contact_id, $tag_id ) );
		}
	}

	/**
	 * All tags, by slug, with how many contacts carry them (with an owner: only tags on their
	 * contacts or on no contact at all, and only their contacts counted).
	 *
	 * @param int|null $only_owner Restrict to this owner.
	 * @return array<int, array{name: string, slug: string, contacts: int}>
	 */
	public function tags( ?int $only_owner = null ): array {
		global $wpdb;
		$tags     = $wpdb->prefix . 'kwazi_tags';
		$links    = $wpdb->prefix . 'kwazi_contact_tags';
		$contacts = $wpdb->prefix . 'kwazi_contacts';
		if ( null === $only_owner ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT t.name, t.slug, ( SELECT COUNT(*) FROM %i l JOIN %i c ON c.id = l.contact_id WHERE l.tag_id = t.id AND c.deleted_at IS NULL ) AS contacts FROM %i t ORDER BY t.slug',
					$links,
					$contacts,
					$tags
				),
				ARRAY_A
			);
		} else {
			// Only what this owner may see: the tag, and how many of their own contacts carry it.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT t.name, t.slug, ( SELECT COUNT(*) FROM %i l JOIN %i c ON c.id = l.contact_id WHERE l.tag_id = t.id AND c.deleted_at IS NULL AND c.owner_user_id = %d ) AS contacts FROM %i t
					WHERE NOT EXISTS ( SELECT 1 FROM %i l WHERE l.tag_id = t.id )
					OR EXISTS ( SELECT 1 FROM %i l JOIN %i c ON c.id = l.contact_id WHERE l.tag_id = t.id AND c.deleted_at IS NULL AND c.owner_user_id = %d )
					ORDER BY t.slug',
					$links,
					$contacts,
					$only_owner,
					$tags,
					$links,
					$links,
					$contacts,
					$only_owner
				),
				ARRAY_A
			);
		}//end if
		return array_map(
			static fn( array $row ): array => array(
				'name'     => (string) $row['name'],
				'slug'     => (string) $row['slug'],
				'contacts' => (int) $row['contacts'],
			),
			$rows
		);
	}

	/**
	 * The sources contacts came from.
	 *
	 * @param int|null $only_owner Restrict to this owner.
	 * @return string[]
	 */
	public function sources( ?int $only_owner ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'kwazi_contacts';
		return array_map(
			'strval',
			null === $only_owner
				? $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT source FROM %i WHERE deleted_at IS NULL AND source <> '' ORDER BY source", $table ) )
				: $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT source FROM %i WHERE deleted_at IS NULL AND source <> '' AND owner_user_id = %d ORDER BY source", $table, $only_owner ) )
		);
	}

	/**
	 * Saves the first or last touch of a contact (replaces the one there was).
	 *
	 * @param int    $contact_id Internal id.
	 * @param string $touch      first or last.
	 * @param Touch  $value      Touch.
	 */
	public function set_attribution( int $contact_id, string $touch, Touch $value ): void {
		global $wpdb;
		$row = $value->to_array();
		unset( $row['at'] );
		Transaction::check(
			$wpdb->replace(
				$wpdb->prefix . 'kwazi_contact_attribution',
				array(
					'contact_id' => $contact_id,
					'touch'      => $touch,
					'touched_at' => $value->at,
					'updated_at' => gmdate( 'Y-m-d H:i:s' ),
				) + $row
			)
		);
	}

	/**
	 * Appointments of a contact that are still coming.
	 *
	 * @param int    $contact_id Internal id.
	 * @param string $now        UTC datetime.
	 */
	public function upcoming_appointments( int $contact_id, string $now ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE contact_id = %d AND ends_at > %s AND status IN ('pending', 'confirmed', 'pending_payment')", $wpdb->prefix . 'kwazi_appointments', $contact_id, $now ) );
	}

	/**
	 * Removes the first or last touch of a contact.
	 *
	 * @param int    $contact_id Internal id.
	 * @param string $touch      first or last.
	 */
	public function clear_attribution( int $contact_id, string $touch ): void {
		global $wpdb;
		Transaction::check(
			$wpdb->delete(
				$wpdb->prefix . 'kwazi_contact_attribution',
				array(
					'contact_id' => $contact_id,
					'touch'      => $touch,
				)
			)
		);
	}

	/**
	 * New contacts per source and medium since a moment, most first (only of one owner's contacts if given).
	 *
	 * @param string   $touch      first or last.
	 * @param string   $since      UTC datetime; contacts created since.
	 * @param int|null $only_owner Restrict to this owner.
	 * @return array<int, array{source: string, medium: string, count: int}>
	 */
	public function source_counts( string $touch, string $since, ?int $only_owner ): array {
		global $wpdb;
		$p     = $wpdb->prefix . 'kwazi_';
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(a.source, '') AS src, COALESCE(a.medium, '') AS med, COUNT(*) AS n FROM %i c LEFT JOIN %i a ON a.contact_id = c.id AND a.touch = %s WHERE c.deleted_at IS NULL AND c.created_at >= %s AND ( %d = 0 OR c.owner_user_id = %d ) GROUP BY src, med ORDER BY n DESC, src = '', src LIMIT 50",
				$p . 'contacts',
				$p . 'contact_attribution',
				$touch,
				$since,
				null === $only_owner ? 0 : 1,
				(int) $only_owner
			),
			ARRAY_A
		);
		return array_map(
			static fn( array $row ) => array(
				'source' => (string) $row['src'],
				'medium' => (string) $row['med'],
				'count'  => (int) $row['n'],
			),
			$rows
		);
	}

	/**
	 * One tag.
	 *
	 * @param string $slug Slug.
	 * @return array{name: string, slug: string}|null
	 */
	public function tag( string $slug ): ?array {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT name, slug FROM %i WHERE slug = %s', $wpdb->prefix . 'kwazi_tags', $slug ), ARRAY_A );
	}

	/**
	 * Creates a tag (no-op when the slug exists).
	 *
	 * @param string $name Name.
	 * @param string $slug Slug.
	 * @return bool Whether this call created it.
	 */
	public function create_tag( string $name, string $slug ): bool {
		global $wpdb;
		return 1 === $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (name, slug) VALUES (%s, %s)', $wpdb->prefix . 'kwazi_tags', $name, $slug ) );
	}

	/**
	 * Gives a tag a new name and slug; its links to contacts stay.
	 *
	 * @param string $slug     Current slug.
	 * @param string $name     New name.
	 * @param string $new_slug New slug.
	 * @return bool False when another tag has the new slug.
	 */
	public function rename_tag( string $slug, string $name, string $new_slug ): bool {
		global $wpdb;
		// The unique slug key refuses a taken slug, also one taken at this very moment.
		$wpdb->suppress_errors( true );
		$done = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET name = %s, slug = %s WHERE slug = %s', $wpdb->prefix . 'kwazi_tags', $name, $new_slug, $slug ) );
		$wpdb->suppress_errors( false );
		return false !== $done;
	}

	/**
	 * Removes a tag from every contact and deletes it.
	 *
	 * @param string $slug Slug.
	 * @return int Contacts that had it.
	 */
	public function delete_tag( string $slug ): int {
		global $wpdb;
		$tag_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE slug = %s', $wpdb->prefix . 'kwazi_tags', $slug ) );
		$count  = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE tag_id = %d', $wpdb->prefix . 'kwazi_contact_tags', $tag_id ) );
		$wpdb->delete( $wpdb->prefix . 'kwazi_tags', array( 'id' => $tag_id ) );
		return $count;
	}

	/**
	 * Permanently removes contacts soft-deleted before a moment, with everything linked to them.
	 *
	 * @param string $utc UTC datetime.
	 * @return int Number of contacts removed.
	 */
	public function purge_deleted_before( string $utc ): int {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, uuid FROM %i WHERE deleted_at IS NOT NULL AND deleted_at < %s', $wpdb->prefix . 'kwazi_contacts', $utc ), ARRAY_A );
		foreach ( array_chunk( $rows, 500 ) as $chunk ) {
			$this->remove( array_map( 'intval', array_column( $chunk, 'id' ) ) );
			// The audit trail keeps the public id, not the name (as an erase does; security pass 2026-10-16).
			$uuids = array_column( $chunk, 'uuid' );
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET object_label = '' WHERE object_type = 'contact' AND object_id IN (" . implode( ',', array_fill( 0, count( $uuids ), '%s' ) ) . ')', $wpdb->prefix . 'kwazi_audit_log', ...$uuids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Only %s placeholders, one per id.
		}
		return count( $rows );
	}

	/**
	 * Consent records of a contact, oldest first.
	 *
	 * @param int $contact_id Internal id.
	 * @return array<int, array{purpose: string, granted: bool, verified: bool, text: string, created_at: string}>
	 */
	public function consents( int $contact_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT purpose, granted, verified, text_snapshot, created_at FROM %i WHERE contact_id = %d ORDER BY id', $wpdb->prefix . 'kwazi_consents', $contact_id ), ARRAY_A );
		return array_map(
			static fn( array $row ) => array(
				'purpose'    => (string) $row['purpose'],
				'granted'    => (bool) $row['granted'],
				'verified'   => (bool) $row['verified'],
				'text'       => (string) $row['text_snapshot'],
				'created_at' => (string) $row['created_at'],
			),
			$rows
		);
	}

	/**
	 * Permanently removes one contact with everything linked to it.
	 *
	 * @param int $contact_id Internal id.
	 */
	public function erase( int $contact_id ): void {
		$this->remove( array( $contact_id ) );
	}

	/**
	 * Deletes contacts and every row that belongs to them.
	 *
	 * @param int[] $ids Internal ids (max. 500).
	 *
	 * @throws \RuntimeException When a delete fails.
	 */
	private function remove( array $ids ): void {
		global $wpdb;
		$p  = $wpdb->prefix . 'kwazi_';
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		foreach ( array( 'contact_tags', 'contact_attribution', 'contact_organizations', 'activities', 'consents', 'submissions', 'appointments' ) as $table ) {
			Transaction::check( $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE contact_id IN ($in)", $p . $table, ...$ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
		}
		Transaction::check( $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE entity = 'contact' AND entity_id IN ($in)", $p . 'field_values', ...$ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
		Transaction::check( $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ($in)", $p . 'contacts', ...$ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
	}

	/**
	 * Column values of a contact.
	 *
	 * @param Contact $contact Contact.
	 * @return array<string, mixed>
	 */
	private function row( Contact $contact ): array {
		$row = array();
		foreach ( self::COLUMNS as $column ) {
			$row[ $column ] = $contact->$column;
		}
		return $row;
	}

	/**
	 * Rows to contacts, with their tags in one query.
	 *
	 * @param array<int, array<string, mixed>> $rows Database rows.
	 * @return Contact[]
	 */
	private function hydrate( array $rows ): array {
		global $wpdb;
		if ( array() === $rows ) {
			return array();
		}
		$ids  = array_map( static fn( $row ) => (int) $row['id'], $rows );
		$tags = array();
		$p    = $wpdb->prefix . 'kwazi_';
		$in   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT ct.contact_id, t.name FROM %i ct JOIN %i t ON t.id = ct.tag_id WHERE ct.contact_id IN ($in) ORDER BY t.name", $p . 'contact_tags', $p . 'tags', ...$ids ) ) as $tag ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
			$tags[ (int) $tag->contact_id ][] = $tag->name;
		}

		// Primary organization first, deleted organizations never.
		$organizations = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT co.contact_id, co.role, o.uuid, o.name FROM %i co JOIN %i o ON o.id = co.organization_id AND o.deleted_at IS NULL WHERE co.contact_id IN ($in) ORDER BY co.is_primary DESC, co.organization_id", $p . 'contact_organizations', $p . 'organizations', ...$ids ) ) as $link ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
			$organizations[ (int) $link->contact_id ] ??= array(
				'id'   => $link->uuid,
				'name' => $link->name,
				'role' => $link->role,
			);
		}

		$last = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT a.contact_id, a.type, a.created_at FROM %i a JOIN (SELECT MAX(id) AS id FROM %i WHERE contact_id IN ($in) GROUP BY contact_id) m ON m.id = a.id", $p . 'activities', $p . 'activities', ...$ids ) ) as $activity ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
			$last[ (int) $activity->contact_id ] = array(
				'type'       => $activity->type,
				'created_at' => $activity->created_at,
			);
		}

		$attribution = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT contact_id, touch, source, medium, campaign, content, term, click, landing_path, referrer_domain, touched_at AS at FROM %i WHERE contact_id IN ($in)", $p . 'contact_attribution', ...$ids ), ARRAY_A ) as $touch ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
			$attribution[ (int) $touch['contact_id'] ][ $touch['touch'] ] = Touch::stored( $touch );
		}

		$contacts = array();
		foreach ( $rows as $row ) {
			$contact = new Contact();
			foreach ( self::COLUMNS as $column ) {
				$contact->$column = $row[ $column ];
			}
			$contact->id            = (int) $row['id'];
			$contact->owner_user_id = null === $row['owner_user_id'] ? null : (int) $row['owner_user_id'];
			$contact->wp_user_id    = null === $row['wp_user_id'] ? null : (int) $row['wp_user_id'];
			$contact->tags          = $tags[ $contact->id ] ?? array();
			$contact->organization  = $organizations[ $contact->id ] ?? null;
			$contact->last_activity = $last[ $contact->id ] ?? null;
			$contact->attribution   = array(
				'first' => $attribution[ $contact->id ]['first'] ?? null,
				'last'  => $attribution[ $contact->id ]['last'] ?? null,
			);
			$contacts[]             = $contact;
		}
		return $contacts;
	}
}

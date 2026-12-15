<?php
/**
 * Organizations and their links with contacts in the Kwazi tables.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Organization\Organization;
use Kwazi\Domain\Organization\OrganizationName;
use Kwazi\Domain\Organization\OrganizationQuery;
use Kwazi\Domain\Organization\OrganizationRepository;
use Kwazi\Domain\Shared\Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables; there is no WordPress API or object cache for them.
// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN() lists and WHERE clauses: placeholders and arguments are built together (covered by integration tests).

/**
 * WordPress implementation of the OrganizationRepository port.
 */
final class WpOrganizationRepository implements OrganizationRepository {

	private const COLUMNS = array( 'uuid', 'name', 'vat_number', 'email', 'phone', 'website', 'address_line', 'postal_code', 'city', 'country', 'owner_user_id', 'created_at', 'updated_at', 'deleted_at' );

	/**
	 * Inserts and sets the id.
	 *
	 * @param Organization $organization New organization.
	 *
	 * @throws \RuntimeException When the database refuses the row.
	 */
	public function insert( Organization $organization ): Organization {
		global $wpdb;
		if ( false === $wpdb->insert( $wpdb->prefix . 'kwazi_organizations', $this->row( $organization ) ) ) {
			throw new \RuntimeException( 'Could not save the organization.' );
		}
		$organization->id = (int) $wpdb->insert_id;
		return $organization;
	}

	/**
	 * Saves the columns.
	 *
	 * @param Organization $organization Existing organization.
	 *
	 * @throws \RuntimeException When the database refuses the row.
	 */
	public function update( Organization $organization ): void {
		global $wpdb;
		if ( false === $wpdb->update( $wpdb->prefix . 'kwazi_organizations', $this->row( $organization ), array( 'id' => $organization->id ) ) ) {
			throw new \RuntimeException( 'Could not save the organization.' );
		}
	}

	/**
	 * By public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function by_uuid( string $uuid ): ?Organization {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE uuid = %s', $wpdb->prefix . 'kwazi_organizations', $uuid ), ARRAY_A );
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Clears email and phone of organizations with this email address, for an erasure.
	 *
	 * @param string $email Email address, lower case.
	 * @param int[]  $ids   Organizations linked to the erased person.
	 */
	public function forget_email( string $email, array $ids ): int {
		global $wpdb;
		if ( array() === $ids ) {
			return 0;
		}
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET email = '', phone = '' WHERE email = %s AND email <> '' AND id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $wpdb->prefix . 'kwazi_organizations', $email, ...$ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Only %d placeholders, one per id.
	}

	/**
	 * The oldest organization with this VAT number, not deleted.
	 *
	 * @param string $vat_number Cleaned VAT number.
	 */
	public function by_vat( string $vat_number ): ?Organization {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE vat_number = %s AND vat_number <> '' AND deleted_at IS NULL ORDER BY id LIMIT 1", $wpdb->prefix . 'kwazi_organizations', $vat_number ), ARRAY_A );
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * The oldest organization with the same name key (no legal form, case or punctuation), not deleted.
	 *
	 * @param string $name Name.
	 */
	public function by_name( string $name ): ?Organization {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE name_key = %s AND deleted_at IS NULL ORDER BY id LIMIT 1', $wpdb->prefix . 'kwazi_organizations', OrganizationName::key( $name ) ), ARRAY_A );
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Organizations that are not deleted with this name key, VAT number or email address, oldest first.
	 * Empty values never match.
	 *
	 * @param string $name_key   Name key.
	 * @param string $vat_number Cleaned VAT number.
	 * @param string $email      Email address.
	 * @return Organization[]
	 */
	public function similar( string $name_key, string $vat_number, string $email ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE deleted_at IS NULL AND ((name_key = %s AND name_key <> '') OR (vat_number = %s AND vat_number <> '') OR (email = %s AND email <> '')) ORDER BY id LIMIT 20",
				$wpdb->prefix . 'kwazi_organizations',
				$name_key,
				$vat_number,
				$email
			),
			ARRAY_A
		);
		return array_map( array( $this, 'hydrate' ), $rows );
	}

	/**
	 * Pairs of organizations that are not deleted and share a name key, VAT number or email address,
	 * unless someone marked them as not a duplicate. Oldest pairs first.
	 *
	 * @param int $limit Maximum number of pairs.
	 * @return array<int, array{0: int, 1: int}> Internal ids, lowest first.
	 */
	public function possible_pairs( int $limit ): array {
		global $wpdb;
		$p = $wpdb->prefix . 'kwazi_';
		// Grouped in PHP after one scan: a self-join depends on index statistics, which are stale
		// right after a large import and then make MariaDB compare every row with every row.
		// ponytail: holds id + keys of every organization in memory; group in SQL beyond ~100k organizations.
		$groups = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, name_key, vat_number, email FROM %i WHERE deleted_at IS NULL ORDER BY id', $p . 'organizations' ) ) as $row ) {
			foreach ( array( 'name:' . $row->name_key, 'vat:' . $row->vat_number, 'email:' . strtolower( $row->email ) ) as $key ) {
				if ( ! str_ends_with( $key, ':' ) ) {
					$groups[ $key ][] = (int) $row->id;
				}
			}
		}
		$dismissed = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT first_id, second_id FROM %i', $p . 'organization_pairs' ) ) as $row ) {
			$dismissed[ $row->first_id . '-' . $row->second_id ] = true;
		}

		// The lowest $limit pairs overall are among the lowest $limit pairs of each group.
		$pairs = array();
		foreach ( $groups as $ids ) {
			$count = count( $ids );
			$found = 0;
			for ( $i = 0; $i < $count - 1 && $found < $limit; $i++ ) {
				for ( $j = $i + 1; $j < $count && $found < $limit; $j++ ) {
					$key = $ids[ $i ] . '-' . $ids[ $j ];
					if ( ! isset( $dismissed[ $key ] ) ) {
						$pairs[ $key ] = array( $ids[ $i ], $ids[ $j ] );
						++$found;
					}
				}
			}
		}
		usort( $pairs, static fn( array $a, array $b ) => $a <=> $b );
		return array_slice( $pairs, 0, $limit );
	}

	/**
	 * Remembers that two organizations are not the same.
	 *
	 * @param int $first_id  Internal id.
	 * @param int $second_id Internal id.
	 */
	public function dismiss_pair( int $first_id, int $second_id ): void {
		global $wpdb;
		$wpdb->replace(
			$wpdb->prefix . 'kwazi_organization_pairs',
			array(
				'first_id'   => min( $first_id, $second_id ),
				'second_id'  => max( $first_id, $second_id ),
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	/**
	 * Saves the kept organization and moves everything of the other one to it, then deletes the other.
	 * Links the kept organization already has stay as they are; empty custom field values are filled.
	 *
	 * @param Organization $kept     Kept organization, with its merged values.
	 * @param int          $other_id Internal id of the organization that disappears.
	 */
	public function merge( Organization $kept, int $other_id ): void {
		Transaction::run(
			function () use ( $kept, $other_id ) {
				global $wpdb;
				$p    = $wpdb->prefix . 'kwazi_';
				$keep = (int) $kept->id;
				Transaction::check( $wpdb->update( $p . 'organizations', $this->row( $kept ), array( 'id' => $keep ) ) );
				Transaction::check( $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (contact_id, organization_id, role, is_primary) SELECT contact_id, %d, role, is_primary FROM %i WHERE organization_id = %d', $p . 'contact_organizations', $keep, $p . 'contact_organizations', $other_id ) ) );
				Transaction::check( $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE organization_id = %d', $p . 'contact_organizations', $other_id ) ) );
				WpFieldRepository::merge_values( 'organization', $keep, $other_id );
				foreach ( array( 'activities', 'submissions' ) as $table ) {
					Transaction::check( $wpdb->update( $p . $table, array( 'organization_id' => $keep ), array( 'organization_id' => $other_id ) ) );
				}
				foreach ( array( 'first_id', 'second_id' ) as $column ) {
					Transaction::check( $wpdb->delete( $p . 'organization_pairs', array( $column => $other_id ) ) );
				}
				Transaction::check( $wpdb->delete( $p . 'organizations', array( 'id' => $other_id ) ) );
			}
		);
	}

	/**
	 * By internal ids.
	 *
	 * @param int[] $ids Internal ids.
	 * @return Organization[]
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
				$wpdb->prefix . 'kwazi_organizations',
				...$ids
			),
			ARRAY_A
		);
		return array_map( array( $this, 'hydrate' ), $rows );
	}

	/**
	 * One page of organizations that are not deleted, newest first.
	 *
	 * @param OrganizationQuery $query       Filters.
	 * @param int|null          $count_owner Only count people owned by this user.
	 * @return Page<Organization>
	 */
	public function find( OrganizationQuery $query, ?int $count_owner ): Page {
		global $wpdb;
		$where = array( 'deleted_at IS NULL' );
		$args  = array( $wpdb->prefix . 'kwazi_organizations' );

		if ( null !== $query->search && '' !== trim( $query->search ) ) {
			$like = '%' . $wpdb->esc_like( trim( $query->search ) ) . '%';
			// VAT numbers are stored without spaces and dots (as the duplicate check compares them).
			$vat     = strtoupper( (string) preg_replace( '/[^A-Za-z0-9]/', '', $query->search ) );
			$where[] = '(name LIKE %s OR vat_number LIKE %s OR email LIKE %s OR city LIKE %s)';
			array_push( $args, $like, '' === $vat ? $like : '%' . $vat . '%', $like, $like );
		}
		if ( null !== $query->updated_since ) {
			$where[] = 'updated_at >= %s';
			$args[]  = $query->updated_since;
		}
		if ( null !== $query->owner_user_id ) {
			$where[] = 'owner_user_id = %d';
			$args[]  = $query->owner_user_id;
		}
		// Counted on the first page only: a count is a scan of its own, not needed for every page.
		$total = empty( $query->cursor ) ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ' . implode( ' AND ', $where ), ...$args ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- WHERE clauses are fixed strings with placeholders.

		$after = Page::after_id( $query->cursor );
		if ( null !== $after ) {
			$where[] = 'id < %d';
			$args[]  = $after;
		}
		$args[] = $query->limit + 1;

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where only holds fixed SQL fragments with placeholders; every value goes through prepare().
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE ' . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d', ...$args ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- WHERE clauses are fixed strings with placeholders.
			ARRAY_A
		);

		$more          = count( $rows ) > $query->limit;
		$rows          = array_slice( $rows, 0, $query->limit );
		$last          = end( $rows );
		$organizations = array_map( array( $this, 'hydrate' ), $rows );
		$this->add_list_columns( $organizations, $count_owner );
		return new Page( $organizations, $more && $last ? Page::cursor_for( (int) $last['id'] ) : null, $total );
	}

	/**
	 * Adds the number of linked people and the last organization-level activity, in two queries.
	 *
	 * @param Organization[] $organizations Organizations.
	 * @param int|null       $count_owner   Only count people owned by this user.
	 */
	private function add_list_columns( array $organizations, ?int $count_owner ): void {
		global $wpdb;
		if ( array() === $organizations ) {
			return;
		}
		$p   = $wpdb->prefix . 'kwazi_';
		$ids = array_map( static fn( Organization $o ) => (int) $o->id, $organizations );
		$in  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		$owner  = null === $count_owner ? '' : ' AND c.owner_user_id = %d';
		$args   = array_merge( array( $p . 'contact_organizations', $p . 'contacts' ), null === $count_owner ? array() : array( $count_owner ), $ids );
		$counts = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT co.organization_id, COUNT(*) AS n FROM %i co JOIN %i c ON c.id = co.contact_id AND c.deleted_at IS NULL{$owner} WHERE co.organization_id IN ($in) GROUP BY co.organization_id", ...$args ) ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Placeholders only; $owner is a fixed fragment.
			$counts[ (int) $row->organization_id ] = (int) $row->n;
		}

		// Organization-level entries only, so nothing reveals people the reader may not see.
		$last = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT a.organization_id, a.type, a.created_at FROM %i a JOIN (SELECT MAX(id) AS id FROM %i WHERE contact_id IS NULL AND organization_id IN ($in) GROUP BY organization_id) m ON m.id = a.id", $p . 'activities', $p . 'activities', ...$ids ) ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
			$last[ (int) $row->organization_id ] = array(
				'type'       => $row->type,
				'created_at' => $row->created_at,
			);
		}

		foreach ( $organizations as $organization ) {
			$organization->contacts_count = $counts[ (int) $organization->id ] ?? 0;
			$organization->last_activity  = $last[ (int) $organization->id ] ?? null;
		}
	}

	/**
	 * Links a contact, or updates the link. A contact has at most one primary organization.
	 *
	 * @param int         $organization_id Internal id.
	 * @param int         $contact_id      Internal id.
	 * @param string|null $role            Role.
	 * @param bool        $is_primary      Primary organization of the contact.
	 */
	public function link( int $organization_id, int $contact_id, ?string $role, bool $is_primary ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'kwazi_contact_organizations';
		if ( $is_primary ) {
			$wpdb->update( $table, array( 'is_primary' => 0 ), array( 'contact_id' => $contact_id ) );
		}
		$wpdb->replace(
			$table,
			array(
				'contact_id'      => $contact_id,
				'organization_id' => $organization_id,
				'role'            => $role,
				'is_primary'      => $is_primary ? 1 : 0,
			)
		);
	}

	/**
	 * Removes a link.
	 *
	 * @param int $organization_id Internal id.
	 * @param int $contact_id      Internal id.
	 */
	public function unlink( int $organization_id, int $contact_id ): void {
		global $wpdb;
		$wpdb->delete(
			$wpdb->prefix . 'kwazi_contact_organizations',
			array(
				'contact_id'      => $contact_id,
				'organization_id' => $organization_id,
			)
		);
	}

	/**
	 * Links of an organization, primary contacts first.
	 *
	 * @param int $organization_id Internal id.
	 * @return array<int, array{contact_id: int, role: string|null, is_primary: bool}>
	 */
	public function people( int $organization_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT contact_id, role, is_primary FROM %i WHERE organization_id = %d ORDER BY is_primary DESC, contact_id', $wpdb->prefix . 'kwazi_contact_organizations', $organization_id ), ARRAY_A );
		return array_map(
			static fn( $row ) => array(
				'contact_id' => (int) $row['contact_id'],
				'role'       => $row['role'],
				'is_primary' => (bool) $row['is_primary'],
			),
			$rows
		);
	}

	/**
	 * Links of a contact, primary organization first.
	 *
	 * @param int $contact_id Internal id.
	 * @return array<int, array{organization_id: int, role: string|null, is_primary: bool}>
	 */
	public function of_contact( int $contact_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT organization_id, role, is_primary FROM %i WHERE contact_id = %d ORDER BY is_primary DESC, organization_id', $wpdb->prefix . 'kwazi_contact_organizations', $contact_id ), ARRAY_A );
		return array_map(
			static fn( $row ) => array(
				'organization_id' => (int) $row['organization_id'],
				'role'            => $row['role'],
				'is_primary'      => (bool) $row['is_primary'],
			),
			$rows
		);
	}

	/**
	 * Column values of an organization.
	 *
	 * @param Organization $organization Organization.
	 * @return array<string, mixed>
	 */
	private function row( Organization $organization ): array {
		$row = array();
		foreach ( self::COLUMNS as $column ) {
			$row[ $column ] = $organization->$column;
		}
		$row['name_key'] = OrganizationName::key( $organization->name );
		return $row;
	}

	/**
	 * Row to organization.
	 *
	 * @param array<string, mixed> $row Database row.
	 */
	private function hydrate( array $row ): Organization {
		$organization = new Organization();
		foreach ( self::COLUMNS as $column ) {
			$organization->$column = $row[ $column ];
		}
		$organization->id            = (int) $row['id'];
		$organization->owner_user_id = null === $row['owner_user_id'] ? null : (int) $row['owner_user_id'];
		return $organization;
	}
}

<?php
/**
 * The audit log in kwazi_audit_log.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Audit\AuditEntry;
use Kwazi\Domain\Audit\AuditStore;
use Kwazi\Domain\Shared\Page;
use Kwazi\Infrastructure\WordPress\Install\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom table, always through $wpdb->prepare().

/**
 * WordPress implementation of the audit store.
 */
final class WpAuditStore implements AuditStore {

	/**
	 * Adds an entry.
	 *
	 * @param AuditEntry $entry Entry.
	 */
	public function insert( AuditEntry $entry ): void {
		global $wpdb;
		// No Kwazi tables on this site (the temporary site of Plugin Check adds its own user): skip.
		if ( ! get_option( Schema::VERSION_OPTION ) ) {
			return;
		}
		$wpdb->insert(
			$this->table(),
			array(
				'uuid'         => $entry->uuid,
				'created_at'   => $entry->created_at,
				'user_id'      => $entry->user_id,
				'user_name'    => mb_substr( $entry->user_name, 0, 190 ),
				'channel'      => $entry->channel,
				'credential'   => mb_substr( $entry->credential, 0, 100 ),
				'action'       => $entry->action,
				'object_type'  => $entry->object_type,
				'object_id'    => $entry->object_id,
				'object_label' => mb_substr( $entry->object_label, 0, 190 ),
				'details'      => array() === $entry->details ? '' : (string) wp_json_encode( $entry->details ),
			),
			// Explicit formats: WordPress types object_id as a number by default (term relationships).
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		$entry->id = (int) $wpdb->insert_id;
	}

	/**
	 * Entries, newest first.
	 *
	 * @param array<string, mixed> $filters channel, action, cursor, limit.
	 * @phpstan-return Page<AuditEntry>
	 */
	public function find( array $filters ): Page {
		global $wpdb;
		$sql  = 'FROM %i WHERE 1=1';
		$args = array( $this->table() );
		foreach ( array( 'channel', 'action' ) as $column ) {
			if ( isset( $filters[ $column ] ) ) {
				$sql   .= " AND $column = %s";
				$args[] = (string) $filters[ $column ];
			}
		}
		// Counted on the first page only: a count is a scan of its own, not needed for every page.
		$total = empty( $filters['cursor'] ) ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) ' . $sql, ...$args ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed fragments with placeholders.

		$limit = max( 1, min( 1000, (int) ( $filters['limit'] ?? 25 ) ) );
		$after = Page::after_id( isset( $filters['cursor'] ) ? (string) $filters['cursor'] : null );
		if ( null !== $after ) {
			$sql   .= ' AND id < %d';
			$args[] = $after;
		}
		$args[] = $limit + 1;
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT * ' . $sql . ' ORDER BY id DESC LIMIT %d', ...$args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed fragments with placeholders.

		$more = count( $rows ) > $limit;
		$rows = array_slice( $rows, 0, $limit );
		$last = end( $rows );
		return new Page( array_map( array( $this, 'entry' ), $rows ), $more && $last ? Page::cursor_for( (int) $last['id'] ) : null, $total );
	}

	/**
	 * Whether an entry with this action and object exists since a moment.
	 *
	 * @param string $action    Action.
	 * @param string $object_id Object id.
	 * @param string $since     UTC datetime.
	 */
	public function exists_since( string $action, string $object_id, string $since ): bool {
		global $wpdb;
		return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE action = %s AND object_id = %s AND created_at >= %s LIMIT 1', $this->table(), $action, $object_id, $since ) );
	}

	/**
	 * Empties the label of every entry about an object.
	 *
	 * @param string $object_id Public id.
	 */
	public function forget( string $object_id ): int {
		global $wpdb;
		if ( '' === $object_id ) {
			return 0;
		}
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET object_label = '' WHERE object_id = %s", $this->table(), $object_id ) );
	}

	/**
	 * Removes entries created before a moment.
	 *
	 * @param string $before UTC datetime.
	 */
	public function purge( string $before ): int {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $this->table(), $before ) );
	}

	/**
	 * The table.
	 */
	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'kwazi_audit_log';
	}

	/**
	 * An entry from its row.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	private function entry( array $row ): AuditEntry {
		$entry               = new AuditEntry();
		$entry->id           = (int) $row['id'];
		$entry->uuid         = (string) $row['uuid'];
		$entry->created_at   = (string) $row['created_at'];
		$entry->user_id      = null === $row['user_id'] ? null : (int) $row['user_id'];
		$entry->user_name    = (string) $row['user_name'];
		$entry->channel      = (string) $row['channel'];
		$entry->credential   = (string) $row['credential'];
		$entry->action       = (string) $row['action'];
		$entry->object_type  = (string) $row['object_type'];
		$entry->object_id    = (string) $row['object_id'];
		$entry->object_label = (string) $row['object_label'];
		$details             = json_decode( (string) $row['details'], true );
		$entry->details      = is_array( $details ) ? $details : array();
		return $entry;
	}
}

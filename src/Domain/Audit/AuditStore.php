<?php
/**
 * Storage of the audit log. There is no update: entries are only added, emptied of a person's name
 * on erasure, and removed after the retention period.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Audit;

use Kwazi\Domain\Shared\Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Audit storage port.
 */
interface AuditStore {

	/**
	 * Adds an entry and sets its id.
	 *
	 * @param AuditEntry $entry Entry.
	 */
	public function insert( AuditEntry $entry ): void;

	/**
	 * Entries, newest first.
	 *
	 * @param array<string, mixed> $filters channel, action, cursor, limit (max. 1000).
	 * @phpstan-return Page<AuditEntry>
	 */
	public function find( array $filters ): Page;

	/**
	 * Whether an entry with this action and object exists since a moment.
	 *
	 * @param string $action    Action.
	 * @param string $object_id Object id.
	 * @param string $since     UTC datetime.
	 */
	public function exists_since( string $action, string $object_id, string $since ): bool;

	/**
	 * Empties the object label of every entry about an object (erasure).
	 *
	 * @param string $object_id Public id.
	 * @return int Entries changed.
	 */
	public function forget( string $object_id ): int;

	/**
	 * Removes entries created before a moment.
	 *
	 * @param string $before UTC datetime.
	 * @return int Removed.
	 */
	public function purge( string $before ): int;
}

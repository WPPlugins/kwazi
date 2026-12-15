<?php
/**
 * Port: import jobs.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores imports.
 */
interface ImportRepository {

	/**
	 * Inserts and sets the id.
	 *
	 * @param Import $import New import.
	 */
	public function insert( Import $import ): Import;

	/**
	 * Saves an import.
	 *
	 * @param Import $import Existing import.
	 */
	public function update( Import $import ): void;

	/**
	 * By public id. The file (up to 5 MB) only when asked: only the batches need it.
	 *
	 * @param string $uuid      Public id.
	 * @param bool   $with_file Load the file into $csv; otherwise $csv is null.
	 */
	public function by_uuid( string $uuid, bool $with_file = false ): ?Import;

	/**
	 * Deletes imports uploaded before a moment, and unfinished ones uploaded before an earlier cut-off.
	 *
	 * @param string $before            UTC datetime: every import older than this goes.
	 * @param string $unfinished_before UTC datetime: unfinished imports older than this go too.
	 * @return int Number of imports removed.
	 */
	public function purge( string $before, string $unfinished_before ): int;

	/**
	 * Deletes imports whose file, preview or error report contains a text, e.g. an erased email address.
	 *
	 * @param string $text Text to look for.
	 * @return int Number of imports removed.
	 */
	public function delete_mentioning( string $text ): int;
}

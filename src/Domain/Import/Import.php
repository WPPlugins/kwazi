<?php
/**
 * One CSV import job.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Import. The CSV text lives here until the import is done, then it is wiped.
 */
final class Import {

	public const STATUSES = array( 'uploaded', 'running', 'done' );

	public ?int $id          = null;
	public string $uuid      = '';
	public int $user_id      = 0;
	public string $status    = 'uploaded';
	public string $file_name = '';
	public ?string $csv      = null;
	/**
	 * Column headers of the file.
	 *
	 * @var string[]
	 */
	public array $headers = array();
	/**
	 * Target per column: a contact property, "tags", "fields.<key>" or "" (skip).
	 *
	 * @var string[]
	 */
	public array $mapping = array();
	/**
	 * Options: duplicates (fill_empty, skip, overwrite), tag, delimiter.
	 *
	 * @var array<string, string>
	 */
	public array $options = array();
	/**
	 * First rows, for the mapping screen. Wiped with the file.
	 *
	 * @var array<int, string[]>
	 */
	public array $preview = array();
	/**
	 * Counters: rows, processed, created, updated, skipped, failed.
	 *
	 * @var array<string, int>
	 */
	public array $totals = array();
	/**
	 * Failed rows: row (line number in the file), error, values.
	 *
	 * @var array<int, array{row: int, error: string, values: string[]}>
	 */
	public array $errors        = array();
	public string $created_at   = '';
	public ?string $finished_at = null;
}

<?php
/**
 * CSV in and out: delimiter and encoding detection, quoted line breaks, formula-safe cells.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CSV helpers.
 */
final class Csv {

	public const BOM = "\xEF\xBB\xBF";

	/**
	 * Limits for a file to import: every row is padded to the header, so a wide header or very many
	 * rows would fill the memory long before 5 MB.
	 */
	public const MAX_COLUMNS = 100;
	public const MAX_ROWS    = 50000;

	/**
	 * First characters that make a spreadsheet app run a cell as a formula.
	 */
	private const FORMULA = "=+-@\t\r";

	/**
	 * Reads a CSV text: first non-empty row is the header, empty rows are skipped,
	 * short rows are padded so every row has one value per header.
	 *
	 * @param string $text Raw file contents (UTF-8 or Windows-1252, any line ending).
	 * @return array{headers: string[], rows: array<int, string[]>, lines: int[], delimiter: string} lines: the line in the file where each row starts.
	 *
	 * @throws \InvalidArgumentException Code too_many_columns or too_many_rows.
	 */
	public static function parse( string $text ): array {
		$text      = self::utf8( $text );
		$first     = strtok( $text, "\n" );
		$delimiter = self::delimiter( false === $first ? '' : $first );
		$handle    = fopen( 'php://memory', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream (php://memory); the domain layer is WordPress-free (B13).
		fwrite( $handle, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- In-memory stream (php://memory); the domain layer is WordPress-free (B13).
		rewind( $handle );

		$headers = null;
		$rows    = array();
		$lines   = array();
		$line    = 1;
		$at      = 0;
		while ( false !== ( $row = fgetcsv( $handle, 0, $delimiter, '"', '' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- The usual fgetcsv() loop.
			$start = $line;
			$next  = (int) ftell( $handle );
			$line += substr_count( $text, "\n", $at, $next - $at );
			$at    = $next;
			$row   = array_map( static fn( $cell ) => self::plain_cell( trim( (string) $cell ) ), $row );
			if ( '' === implode( '', $row ) ) {
				continue;
			}
			if ( null === $headers ) {
				if ( count( $row ) > self::MAX_COLUMNS ) {
					fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream (php://memory); the domain layer is WordPress-free (B13).
					throw new \InvalidArgumentException( 'too_many_columns' );
				}
				$headers = $row;
				continue;
			}
			if ( count( $rows ) >= self::MAX_ROWS ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream (php://memory); the domain layer is WordPress-free (B13).
				throw new \InvalidArgumentException( 'too_many_rows' );
			}
			$rows[]  = array_slice( array_pad( $row, count( $headers ), '' ), 0, count( $headers ) );
			$lines[] = $start;
		}//end while
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream (php://memory); the domain layer is WordPress-free (B13).

		return array(
			'headers'   => $headers ?? array(),
			'rows'      => $rows,
			'lines'     => $lines,
			'delimiter' => $delimiter,
		);
	}

	/**
	 * Writes rows as UTF-8 CSV with a BOM (so spreadsheet apps read accents correctly).
	 * Every cell is made formula-safe and quoted: a spreadsheet opened with another separator
	 * would otherwise split a cell such as x;=cmd into a formula.
	 *
	 * @param array<int, array<int, mixed>> $rows      Rows, header first.
	 * @param string                        $delimiter , or ;.
	 */
	public static function write( array $rows, string $delimiter = ',' ): string {
		$csv = self::BOM;
		foreach ( $rows as $row ) {
			$csv .= implode( $delimiter, array_map( static fn( $cell ) => '"' . str_replace( '"', '""', self::safe_cell( $cell ) ) . '"', $row ) ) . "\n";
		}
		return $csv;
	}

	/**
	 * Stops spreadsheet apps from running a cell as a formula (CSV injection).
	 *
	 * @param mixed $value Cell value.
	 */
	public static function safe_cell( mixed $value ): string {
		$value = (string) $value;
		// Also a value that already starts with ' before a formula character gets one more, so
		// plain_cell() can always take exactly one off: export then import gives back '=x as '=x.
		return self::guarded( $value ) ? "'" . $value : $value;
	}

	/**
	 * Whether a value, after any apostrophes it starts with, begins with a formula character.
	 *
	 * @param string $value Cell value.
	 */
	private static function guarded( string $value ): bool {
		$rest = ltrim( $value, "'" );
		return '' !== $rest && false !== strpos( self::FORMULA, $rest[0] );
	}

	/**
	 * Undoes safe_cell(), so an export imports again as it was (+32 470…, -5).
	 *
	 * @param string $value Cell value.
	 */
	private static function plain_cell( string $value ): string {
		return str_starts_with( $value, "'" ) && self::guarded( $value ) ? substr( $value, 1 ) : $value;
	}

	/**
	 * UTF-8 without BOM; anything that is not valid UTF-8 is read as Windows-1252 (Excel on Windows).
	 *
	 * @param string $text Raw text.
	 */
	private static function utf8( string $text ): string {
		if ( str_starts_with( $text, self::BOM ) ) {
			$text = substr( $text, 3 );
		}
		return mb_check_encoding( $text, 'UTF-8' ) ? $text : (string) mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' );
	}

	/**
	 * The most frequent of ; , and tab in the header line.
	 *
	 * @param string $line First line.
	 */
	private static function delimiter( string $line ): string {
		$counts = array(
			','  => substr_count( $line, ',' ),
			';'  => substr_count( $line, ';' ),
			"\t" => substr_count( $line, "\t" ),
		);
		arsort( $counts );
		return 0 === reset( $counts ) ? ',' : (string) key( $counts );
	}
}

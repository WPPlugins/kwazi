<?php
/**
 * One page of results with an opaque cursor for the next page.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keyset-paginated result.
 *
 * @template T
 */
final class Page {

	/**
	 * Creates a page.
	 *
	 * @param array<int, T> $items       Items on this page.
	 * @param string|null   $next_cursor Cursor for the next page, null on the last page.
	 * @param int|null      $total       Matches across all pages, when known.
	 */
	public function __construct(
		public readonly array $items,
		public readonly ?string $next_cursor,
		public readonly ?int $total = null
	) {
	}

	/**
	 * Encodes the last internal id of a page as an opaque cursor.
	 *
	 * @param int $last_id Internal id of the last item.
	 */
	public static function cursor_for( int $last_id ): string {
		return rtrim( strtr( base64_encode( 'k:' . $last_id ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Opaque cursor, not obfuscation.
	}

	/**
	 * Decodes a cursor; none means "start from the beginning".
	 *
	 * @param string|null $cursor Cursor from a previous page.
	 *
	 * @throws ValidationException A cursor that is not one of ours (a client would otherwise loop over page 1).
	 */
	public static function after_id( ?string $cursor ): ?int {
		if ( null === $cursor || '' === $cursor ) {
			return null;
		}
		$decoded = base64_decode( strtr( $cursor, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Opaque cursor, not obfuscation.
		if ( false === $decoded || 1 !== preg_match( '/^k:(\d+)$/', $decoded, $match ) ) {
			ValidationException::raise( array( 'cursor' => 'invalid' ) );
		}
		return (int) $match[1];
	}
}

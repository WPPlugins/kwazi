<?php
/**
 * Port: the people who can be staff (WordPress users with access to Kwazi).
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Staff names.
 */
interface StaffDirectory {

	/**
	 * Display names by user id, by name; never a login name (visitors see these).
	 *
	 * @param int[] $ids Only these users (cheaper on sites with many users); all staff when empty.
	 * @return array<int, string>
	 */
	public function names( array $ids = array() ): array;
}

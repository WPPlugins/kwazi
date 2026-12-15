<?php
/**
 * What a service needs from a free start time.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Duration, buffers, grid, notice and horizon, at a given moment.
 */
final class SlotRules {

	/**
	 * Rules for one search.
	 *
	 * @param int $duration_min     Length of the appointment.
	 * @param int $buffer_before    Minutes kept free before it (only against other appointments).
	 * @param int $buffer_after     Minutes kept free after it (only against other appointments).
	 * @param int $step_min         Grid of start times.
	 * @param int $min_notice_min   Earliest start: now plus this.
	 * @param int $max_advance_days Latest start: now plus this.
	 * @param int $now              Unix time.
	 */
	public function __construct(
		public readonly int $duration_min,
		public readonly int $buffer_before,
		public readonly int $buffer_after,
		public readonly int $step_min,
		public readonly int $min_notice_min,
		public readonly int $max_advance_days,
		public readonly int $now
	) {
	}
}

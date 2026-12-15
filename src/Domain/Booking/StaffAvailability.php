<?php
/**
 * Everything the SlotEngine needs about one staff member.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Weekly hours, exceptions (their own and the business's) and busy intervals.
 */
final class StaffAvailability {

	/**
	 * Availability of one person.
	 *
	 * @param array<int, array<int, array{0: string, 1: string}>> $weekly     Blocks per ISO weekday (1 = Monday), H:i local time.
	 * @param ScheduleException[]                                 $exceptions Their exceptions and the business's.
	 * @param array<int, array{0: int, 1: int}>                   $busy       Unix intervals already taken, with the buffers of what takes them.
	 */
	public function __construct(
		public readonly array $weekly,
		public readonly array $exceptions = array(),
		public readonly array $busy = array()
	) {
	}
}

<?php
/**
 * A change to the weekly hours: closed (time off, a holiday, a closure of the business) or extra hours.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exception for one day or a period, all day or between two times (local time of the business).
 * Without a user it is a closure of the whole business.
 */
final class ScheduleException {

	public const TYPES = array( 'closed', 'extra' );

	/**
	 * Active appointments (pending or confirmed) that fall in this time off or closure, as the
	 * reader may see them; filled in by ScheduleService. Always 0 for extra hours.
	 *
	 * @var int|null
	 */
	public ?int $appointments = null;

	/**
	 * An exception.
	 *
	 * @param string      $date_from First day, Y-m-d.
	 * @param string      $date_to   Last day, Y-m-d (the same for one day).
	 * @param string|null $start     H:i, or null for the whole day.
	 * @param string|null $end       H:i, or null for the whole day.
	 * @param string      $type      closed or extra.
	 * @param int|null    $user_id   Staff member, or null for the business.
	 * @param string      $label     What it is, e.g. "Holiday".
	 * @param string      $uuid      Public id once stored.
	 */
	public function __construct(
		public readonly string $date_from,
		public readonly string $date_to,
		public readonly ?string $start,
		public readonly ?string $end,
		public readonly string $type,
		public readonly ?int $user_id = null,
		public readonly string $label = '',
		public readonly string $uuid = ''
	) {
	}

	/**
	 * Whether it applies to a day.
	 *
	 * @param string $date Y-m-d.
	 */
	public function covers( string $date ): bool {
		return $this->date_from <= $date && $date <= $this->date_to;
	}
}

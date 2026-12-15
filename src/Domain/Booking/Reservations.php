<?php
/**
 * What booking by the team and by visitors share: the rules for a service, free times, and taking a
 * time under a lock per staff member with a check inside the lock, so two requests never get the
 * same time. Visitors get the notice and horizon of the service; the team books from now on.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

use Kwazi\Domain\Shared\ConflictException;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Free times and reservations.
 */
final class Reservations {

	/**
	 * Wires the helper.
	 *
	 * @param AppointmentRepository $appointments Storage.
	 * @param ScheduleService       $schedules    Hours and exceptions.
	 * @param BookingLock           $lock         Lock per staff member.
	 * @param BookingSettings       $settings     Grid and defaults.
	 * @param \DateTimeZone         $timezone     Time zone of the business.
	 */
	public function __construct(
		private readonly AppointmentRepository $appointments,
		private readonly ScheduleService $schedules,
		private readonly BookingLock $lock,
		private readonly BookingSettings $settings,
		private readonly \DateTimeZone $timezone
	) {
	}

	/**
	 * Free start times with the staff members who are free then.
	 *
	 * @param Service  $service Service.
	 * @param int[]    $staff   Staff members to look at.
	 * @param string   $from    First day, Y-m-d (local).
	 * @param string   $to      Last day, Y-m-d (local).
	 * @param bool     $for_visitor  For a visitor (notice and horizon apply).
	 * @param int      $max     Longest period in days.
	 * @param int|null $except Appointment being moved: its own time counts as free.
	 * @return array<int, array{start: int, staff: int[]}>
	 *
	 * @throws ValidationException Invalid or too long period (see period()).
	 */
	public function slots( Service $service, array $staff, string $from, string $to, bool $for_visitor, int $max = 62, ?int $except = null ): array {
		[ $start, $end ] = $this->period( $from, $to, $max );
		$out             = array();
		foreach ( $this->engine()->slots( $this->rules( $service, $for_visitor ), $this->availability( $staff, $start, $end, $except ), $start, $end ) as $time => $ids ) {
			$out[] = array(
				'start' => $time,
				'staff' => $ids,
			);
		}
		return $out;
	}

	/**
	 * Takes a time: the least busy staff member of that day first (lowest id on a tie), each under
	 * their own lock, checking inside the lock that the time is still free. $write stores or moves
	 * the appointment and only runs when the time is free.
	 *
	 * @param Service  $service       Service.
	 * @param int[]    $staff         Staff members who may get it.
	 * @param int      $start         Unix time.
	 * @param bool     $for_visitor        For a visitor (notice and horizon apply).
	 * @param bool     $outside_hours Booked outside working hours on purpose (team only).
	 * @param int|null $except        Appointment being moved (its own time does not count).
	 * @param callable $write         fn( int $user_id, int $start, int $end ): Appointment.
	 *
	 * @throws ConflictException The time is not free for anyone (with the nearest free times).
	 */
	public function reserve( Service $service, array $staff, int $start, bool $for_visitor, bool $outside_hours, ?int $except, callable $write ): Appointment {
		$end                     = $start + $service->duration_min * 60;
		$day                     = $this->local( $start )->format( 'Y-m-d' );
		[ $day_start, $day_end ] = $this->period( $day, $day );
		// The least busy staff member that day first; counted once each, not in every comparison.
		$busy = array();
		foreach ( $staff as $user_id ) {
			$busy[ $user_id ] = $this->appointments->count_between( $user_id, $day_start, $day_end );
		}
		usort( $staff, static fn( int $a, int $b ) => array( $busy[ $a ], $a ) <=> array( $busy[ $b ], $b ) );

		foreach ( $staff as $user_id ) {
			try {
				return $this->lock->run(
					'kwazi_book_' . $user_id,
					function () use ( $user_id, $service, $start, $end, $for_visitor, $outside_hours, $except, $write ) {
						if ( ! $this->is_free( $user_id, $service, $start, $end, $for_visitor, $outside_hours, $except ) ) {
							ConflictException::slot_taken();
						}
						return $write( $user_id, $start, $end );
					}
				);
			} catch ( ConflictException $e ) {
				continue;
			}
		}
		ConflictException::slot_taken( $this->alternatives( $service, $staff, $start, $for_visitor ) );
	}

	/**
	 * Working hours per staff member and day, after time off, closures and extra hours.
	 *
	 * @param int[]  $staff Staff members.
	 * @param string $from  First day, Y-m-d (local).
	 * @param string $to    Last day, Y-m-d (local).
	 * @return array<int, array<string, array<int, array{0: string, 1: string}>>> By user id, then day.
	 */
	public function working_hours( array $staff, string $from, string $to ): array {
		$this->period( $from, $to );
		$out = array();
		foreach ( $staff as $user_id ) {
			$availability = $this->schedules->availability( $user_id, $from, $to, array() );
			for ( $day = $from; $day <= $to; $day = ( new \DateTimeImmutable( $day ) )->modify( '+1 day' )->format( 'Y-m-d' ) ) {
				$out[ $user_id ][ $day ] = $this->engine()->working_hours( $availability, $day );
			}
		}
		return $out;
	}

	/**
	 * Unix bounds of a period of local days.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @param int    $max  Longest period in days.
	 * @return array{0: int, 1: int}
	 *
	 * @throws ValidationException The field that is wrong: from or to invalid_date (to also before from), to too_long.
	 */
	public function period( string $from, string $to, int $max = 62 ): array {
		$first = \DateTimeImmutable::createFromFormat( '!Y-m-d', $from, $this->timezone );
		$last  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $to, $this->timezone );
		if ( false === $first || $first->format( 'Y-m-d' ) !== $from ) {
			ValidationException::raise( array( 'from' => 'invalid_date' ) );
		}
		if ( false === $last || $last->format( 'Y-m-d' ) !== $to || $last < $first ) {
			ValidationException::raise( array( 'to' => 'invalid_date' ) );
		}
		if ( $first->diff( $last )->days > $max ) {
			ValidationException::raise( array( 'to' => 'too_long' ) );
		}
		return array( $first->getTimestamp(), $last->modify( '+1 day' )->getTimestamp() - 1 );
	}

	/**
	 * A Unix time in local time.
	 *
	 * @param int $time Unix time.
	 */
	public function local( int $time ): \DateTimeImmutable {
		return ( new \DateTimeImmutable( '@' . $time ) )->setTimezone( $this->timezone );
	}

	/**
	 * Whether the time is free for this staff member: a start on the grid in their hours (or anywhere
	 * when booked outside hours on purpose), with no other appointment within the buffers.
	 *
	 * @param int      $user_id       Staff member.
	 * @param Service  $service       Service.
	 * @param int      $start         Unix time.
	 * @param int      $end           Unix time.
	 * @param bool     $for_visitor        For a visitor.
	 * @param bool     $outside_hours Booked outside working hours on purpose.
	 * @param int|null $except        Appointment being moved.
	 */
	private function is_free( int $user_id, Service $service, int $start, int $end, bool $for_visitor, bool $outside_hours, ?int $except ): bool {
		$busy = $this->appointments->busy( $user_id, $start - 86400, $end + 86400, $except );
		if ( $outside_hours ) {
			foreach ( $busy as [ $from, $to ] ) {
				if ( $start - $service->buffer_before * 60 < $to && $from < $end + $service->buffer_after * 60 ) {
					return false;
				}
			}
			return true;
		}
		$day          = $this->local( $start )->format( 'Y-m-d' );
		$availability = $this->schedules->availability( $user_id, $day, $day, $busy );
		return array( $start ) === $this->engine()->free_starts( $this->rules( $service, $for_visitor ), $availability, $start, $start );
	}

	/**
	 * Availability of several staff members in a period.
	 *
	 * @param int[]    $staff Staff members.
	 * @param int      $from  Unix time.
	 * @param int      $to    Unix time.
	 * @param int|null $except Appointment that does not count as busy (being moved).
	 * @return array<int, StaffAvailability>
	 */
	private function availability( array $staff, int $from, int $to, ?int $except = null ): array {
		$out = array();
		foreach ( $staff as $user_id ) {
			$out[ $user_id ] = $this->schedules->availability(
				$user_id,
				$this->local( $from )->format( 'Y-m-d' ),
				$this->local( $to )->format( 'Y-m-d' ),
				$this->appointments->busy( $user_id, $from - 86400, $to + 86400, $except )
			);
		}
		return $out;
	}

	/**
	 * The free starts nearest to the one asked for, in the next week.
	 *
	 * @param Service $service Service.
	 * @param int[]   $staff   Staff members tried.
	 * @param int     $start   Unix time asked for.
	 * @param bool    $for_visitor  For a visitor.
	 * @return string[] ISO 8601 UTC.
	 */
	private function alternatives( Service $service, array $staff, int $start, bool $for_visitor ): array {
		$day           = $this->local( $start )->format( 'Y-m-d' );
		[ $from, $to ] = $this->period( $day, $this->local( $start + 6 * 86400 )->format( 'Y-m-d' ) );
		$starts        = array_keys( $this->engine()->slots( $this->rules( $service, $for_visitor ), $this->availability( $staff, $from, $to ), max( $from, time() ), $to ) );
		usort( $starts, static fn( int $a, int $b ) => abs( $a - $start ) <=> abs( $b - $start ) );
		$nearest = array_slice( $starts, 0, 3 );
		sort( $nearest );
		return array_map( array( AppointmentService::class, 'iso' ), $nearest );
	}

	/**
	 * Rules of a service: for visitors with its notice and horizon (or the defaults of the site),
	 * for the team from now on without a horizon.
	 *
	 * @param Service $service Service.
	 * @param bool    $for_visitor  For a visitor.
	 */
	private function rules( Service $service, bool $for_visitor ): SlotRules {
		return new SlotRules(
			$service->duration_min,
			$service->buffer_before,
			$service->buffer_after,
			$this->settings->slot_step > 0 ? $this->settings->slot_step : $service->duration_min,
			$for_visitor ? ( $service->min_notice_min ?? $this->settings->min_notice_min ) : 0,
			$for_visitor ? ( $service->max_advance_days ?? $this->settings->max_advance_days ) : 3650,
			time()
		);
	}

	/**
	 * Engine in the time zone of the business.
	 */
	private function engine(): SlotEngine {
		return new SlotEngine( $this->timezone );
	}
}

<?php
/**
 * Free start times. The weekly hours and exceptions are in the local time of the business, so
 * "Monday 9–12" stays 9–12 across daylight saving time; every start is returned as a Unix time.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Computes start times; pure, no storage and no WordPress (B13).
 */
final class SlotEngine {

	/**
	 * Engine for one time zone.
	 *
	 * @param \DateTimeZone $timezone Time zone of the business.
	 */
	public function __construct( private readonly \DateTimeZone $timezone ) {
	}

	/**
	 * Free starts per Unix time, with the staff members free then (for "no preference").
	 *
	 * @param SlotRules                     $rules Rules of the service.
	 * @param array<int, StaffAvailability> $staff By user id.
	 * @param int                           $from  Unix time.
	 * @param int                           $to    Unix time.
	 * @return array<int, int[]> Start => user ids, by start.
	 */
	public function slots( SlotRules $rules, array $staff, int $from, int $to ): array {
		$out = array();
		foreach ( $staff as $user_id => $availability ) {
			foreach ( $this->free_starts( $rules, $availability, $from, $to ) as $start ) {
				$out[ $start ][] = $user_id;
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Free starts of one staff member between two moments, oldest first.
	 *
	 * The appointment itself must fit inside a working block; its buffers only have to stay clear of
	 * other appointments (a buffer after may run past closing time). A local time that does not exist
	 * (spring forward) is skipped; one that exists twice (fall back) is offered once.
	 *
	 * @param SlotRules         $rules        Rules of the service.
	 * @param StaffAvailability $availability Hours, exceptions, busy intervals.
	 * @param int               $from         Unix time.
	 * @param int               $to           Unix time.
	 * @return int[]
	 */
	public function free_starts( SlotRules $rules, StaffAvailability $availability, int $from, int $to ): array {
		$earliest = max( $from, $rules->now + $rules->min_notice_min * 60 );
		$latest   = min( $to, $rules->now + $rules->max_advance_days * 86400 );
		if ( $earliest > $latest || $rules->duration_min <= 0 || $rules->step_min <= 0 ) {
			return array();
		}

		$starts = array();
		$day    = $this->local( $earliest )->setTime( 0, 0 );
		$last   = $this->local( $latest )->format( 'Y-m-d' );
		for ( $date = $day->format( 'Y-m-d' ); $date <= $last; $date = $day->format( 'Y-m-d' ) ) {
			foreach ( $this->blocks( $availability, $date, (int) $day->format( 'N' ) ) as [ $open, $close, $grid ] ) {
				$block_end = $this->time( $date, $close );
				// The grid starts where the working block starts, also when a closure cut its beginning off.
				for ( $minute = $grid + (int) ceil( ( $open - $grid ) / $rules->step_min ) * $rules->step_min; $minute < $close; $minute += $rules->step_min ) {
					$wall  = sprintf( '%s %02d:%02d', $date, intdiv( $minute, 60 ), $minute % 60 );
					$start = new \DateTimeImmutable( $wall, $this->timezone );
					if ( $start->format( 'Y-m-d H:i' ) !== $wall ) {
						continue;
						// This local time does not exist.
					}
					$at  = $start->getTimestamp();
					$end = $at + $rules->duration_min * 60;
					if ( $end > $block_end || $at < $earliest || $at > $latest ) {
						continue;
					}
					if ( ! $this->overlaps( $availability->busy, $at - $rules->buffer_before * 60, $end + $rules->buffer_after * 60 ) ) {
						$starts[ $at ] = true;
					}
				}
			}
			$day = $day->modify( '+1 day' );
		}//end for
		ksort( $starts );
		return array_keys( $starts );
	}

	/**
	 * Working hours of a day as H:i pairs, after time off, closures and extra hours: what the
	 * calendar shows as open.
	 *
	 * @param StaffAvailability $availability Availability.
	 * @param string            $date         Y-m-d.
	 * @return array<int, array{0: string, 1: string}>
	 */
	public function working_hours( StaffAvailability $availability, string $date ): array {
		$weekday = (int) ( new \DateTimeImmutable( $date, $this->timezone ) )->format( 'N' );
		return array_map(
			static fn( array $block ) => array( sprintf( '%02d:%02d', intdiv( $block[0], 60 ), $block[0] % 60 ), sprintf( '%02d:%02d', intdiv( $block[1], 60 ), $block[1] % 60 ) ),
			$this->blocks( $availability, $date, $weekday )
		);
	}

	/**
	 * Working blocks of a day in minutes since midnight: the weekly hours plus extra hours, minus
	 * what is closed (a closure wins over extra hours), merged and sorted. The third value is where
	 * the block started before closures, the start of its grid.
	 *
	 * @param StaffAvailability $availability Availability.
	 * @param string            $date         Y-m-d.
	 * @param int               $weekday      ISO weekday.
	 * @return array<int, array{0: int, 1: int, 2: int}>
	 */
	private function blocks( StaffAvailability $availability, string $date, int $weekday ): array {
		$blocks = array();
		foreach ( $availability->weekly[ $weekday ] ?? array() as [ $open, $close ] ) {
			$blocks[] = array( self::minutes( $open ), self::minutes( $close ) );
		}
		$closed = array();
		foreach ( $availability->exceptions as $exception ) {
			if ( ! $exception->covers( $date ) ) {
				continue;
			}
			$range = null === $exception->start || null === $exception->end
				? array( 0, 24 * 60 )
				: array( self::minutes( $exception->start ), self::minutes( $exception->end ) );
			if ( 'extra' === $exception->type ) {
				$blocks[] = $range;
			} else {
				$closed[] = $range;
			}
		}

		$blocks = array_map( static fn( array $b ) => array( $b[0], $b[1], $b[0] ), self::merge( $blocks ) );
		foreach ( $closed as [ $from, $to ] ) {
			$left = array();
			foreach ( $blocks as [ $open, $close, $grid ] ) {
				if ( $open < $from ) {
					$left[] = array( $open, min( $close, $from ), $grid );
				}
				if ( $close > $to ) {
					$left[] = array( max( $open, $to ), $close, $grid );
				}
			}
			$blocks = $left;
		}
		return array_values( array_filter( $blocks, static fn( array $b ) => $b[0] < $b[1] ) );
	}

	/**
	 * Sorted blocks with overlapping and touching ones joined.
	 *
	 * @param array<int, array{0: int, 1: int}> $blocks Blocks.
	 * @return array<int, array{0: int, 1: int}>
	 */
	private static function merge( array $blocks ): array {
		usort( $blocks, static fn( array $a, array $b ) => $a[0] <=> $b[0] );
		$out = array();
		foreach ( $blocks as $block ) {
			$last = count( $out ) - 1;
			if ( $last >= 0 && $block[0] <= $out[ $last ][1] ) {
				$out[ $last ][1] = max( $out[ $last ][1], $block[1] );
			} else {
				$out[] = $block;
			}
		}
		return $out;
	}

	/**
	 * Whether [from, to) overlaps a busy interval.
	 *
	 * @param array<int, array{0: int, 1: int}> $busy Busy intervals.
	 * @param int                               $from Unix time.
	 * @param int                               $to   Unix time.
	 */
	private function overlaps( array $busy, int $from, int $to ): bool {
		foreach ( $busy as [ $start, $end ] ) {
			if ( $from < $end && $start < $to ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Unix time of a local date and minute of the day, resolved like the starts (a repeated hour is
	 * winter time), so a block ending in the repeated hour keeps its last start.
	 *
	 * @param string $date   Y-m-d.
	 * @param int    $minute Minutes since midnight (1440 = the next midnight).
	 */
	private function time( string $date, int $minute ): int {
		return ( new \DateTimeImmutable( sprintf( '%s %02d:%02d', $date, intdiv( $minute, 60 ), $minute % 60 ), $this->timezone ) )->getTimestamp();
	}

	/**
	 * A Unix time in local time.
	 *
	 * @param int $time Unix time.
	 */
	private function local( int $time ): \DateTimeImmutable {
		return ( new \DateTimeImmutable( '@' . $time ) )->setTimezone( $this->timezone );
	}

	/**
	 * Minutes since midnight of H:i.
	 *
	 * @param string $time H:i.
	 */
	private static function minutes( string $time ): int {
		[ $hours, $minutes ] = array_map( 'intval', explode( ':', $time ) + array( 1 => '0' ) );
		return $hours * 60 + $minutes;
	}
}

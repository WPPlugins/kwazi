<?php
/**
 * Port: weekly hours, exceptions and meeting links of staff members.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schedule persistence.
 */
interface ScheduleRepository {

	/**
	 * Weekly hours: blocks per ISO weekday, H:i, sorted.
	 *
	 * @param int $user_id Staff member.
	 * @return array<int, array<int, array{0: string, 1: string}>>
	 */
	public function hours( int $user_id ): array;

	/**
	 * Replaces the weekly hours.
	 *
	 * @param int                                                 $user_id Staff member.
	 * @param array<int, array<int, array{0: string, 1: string}>> $hours   Blocks per ISO weekday.
	 */
	public function set_hours( int $user_id, array $hours ): void;

	/**
	 * Exceptions of one staff member, or of the business when null, newest first.
	 *
	 * @param int|null $user_id Staff member or null.
	 * @return ScheduleException[]
	 */
	public function exceptions_of( ?int $user_id ): array;

	/**
	 * Exceptions of a staff member and of the business that touch a period.
	 *
	 * @param int    $user_id Staff member.
	 * @param string $from    Y-m-d.
	 * @param string $to      Y-m-d.
	 * @return ScheduleException[]
	 */
	public function exceptions_between( int $user_id, string $from, string $to ): array;

	/**
	 * Stores an exception (with its public id).
	 *
	 * @param ScheduleException $exception New exception.
	 */
	public function add_exception( ScheduleException $exception ): void;

	/**
	 * By public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function exception( string $uuid ): ?ScheduleException;

	/**
	 * Deletes an exception.
	 *
	 * @param string $uuid Public id.
	 */
	public function delete_exception( string $uuid ): void;

	/**
	 * Fixed meeting link of a staff member, or ''.
	 *
	 * @param int $user_id Staff member.
	 */
	public function meeting_url( int $user_id ): string;

	/**
	 * Sets or clears the meeting link.
	 *
	 * @param int    $user_id Staff member.
	 * @param string $url     Link or ''.
	 */
	public function set_meeting_url( int $user_id, string $url ): void;

	/**
	 * The own address of a staff member who lets clients reply to them (B62), or ''.
	 *
	 * @param int $user_id Staff member.
	 */
	public function reply_address( int $user_id ): string;

	/**
	 * Whether clients reply to the staff member instead of the business.
	 *
	 * @param int  $user_id Staff member.
	 * @param bool $on      On or off.
	 */
	public function set_client_replies( int $user_id, bool $on ): void;
}

<?php
/**
 * Port: appointments.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Appointment persistence.
 */
interface AppointmentRepository {

	/**
	 * Inserts and sets the id.
	 *
	 * @param Appointment $appointment New appointment.
	 */
	public function insert( Appointment $appointment ): Appointment;

	/**
	 * Saves an appointment.
	 *
	 * @param Appointment $appointment Existing appointment.
	 */
	public function update( Appointment $appointment ): void;

	/**
	 * Saves an appointment only if it is still as it was read: same status, start and staff member.
	 * So a change made by another request in the meantime (a cancellation, a move) is never overwritten.
	 *
	 * @param Appointment                                                  $appointment Changed appointment.
	 * @param array{status: string, starts_at: string, staff_user_id: int} $was         Values as read.
	 * @return bool Whether it was saved.
	 */
	public function update_if( Appointment $appointment, array $was ): bool;

	/**
	 * By public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function by_uuid( string $uuid ): ?Appointment;

	/**
	 * Times a staff member is busy in a period: appointments that hold their time, widened by their
	 * own buffers, plus whatever the busy-intervals extension point adds (calendar sync).
	 *
	 * @param int      $user_id Staff member.
	 * @param int      $from    Unix time.
	 * @param int      $to      Unix time.
	 * @param int|null $except  Appointment that does not count (the one being moved).
	 * @return array<int, array{0: int, 1: int}>
	 */
	public function busy( int $user_id, int $from, int $to, ?int $except = null ): array;

	/**
	 * By the hash of its manage token.
	 *
	 * @param string $hash SHA-256 of the token.
	 */
	public function by_token_hash( string $hash ): ?Appointment;

	/**
	 * Number of appointments that hold time for a staff member in a period.
	 *
	 * @param int $user_id Staff member.
	 * @param int $from    Unix time.
	 * @param int $to      Unix time.
	 */
	public function count_between( int $user_id, int $from, int $to ): int;

	/**
	 * Appointments of a contact, oldest first.
	 *
	 * @param int $contact_id Internal contact id.
	 * @return Appointment[]
	 */
	public function for_contact( int $contact_id ): array;

	/**
	 * Appointments by start time (then id).
	 *
	 * @param array{from?: int, to?: int, staff?: int|null, status?: string[], contact_id?: int} $filters From/to (Unix, starts within), one staff member, statuses, contact.
	 * @return Appointment[]
	 */
	public function find( array $filters ): array;

	/**
	 * Appointments changed at or after a moment, newest id first, by keyset (polling).
	 *
	 * @param string               $since   UTC datetime.
	 * @param array<string, mixed> $filters staff (int|null), contact_id (int), status (string[]), after_id (int|null), limit (int).
	 * @return array{0: Appointment[], 1: int|null} The page and the total of matches (first page only).
	 */
	public function changed( string $since, array $filters ): array;

	/**
	 * Confirmed appointments without a reminder that start in a period.
	 *
	 * @param int $from Unix time.
	 * @param int $to   Unix time.
	 * @return Appointment[]
	 */
	public function due_reminders( int $from, int $to ): array;

	/**
	 * Whether a confirmed appointment after a moment still waits for its reminder.
	 *
	 * @param int $from Unix time.
	 */
	public function reminder_waits( int $from ): bool;

	/**
	 * Marks the reminder as sent, only if it was not yet: a second run that loses gets false.
	 *
	 * @param int    $id Appointment id.
	 * @param string $at UTC time.
	 */
	public function mark_reminded( int $id, string $at ): bool;

	/**
	 * Puts the manage token hash back, only while it is still the given one (nothing else changes).
	 *
	 * @param int    $id   Appointment id.
	 * @param string $from Hash it must still have.
	 * @param string $to   Hash to put back.
	 */
	public function swap_token_hash( int $id, string $from, string $to ): bool;
}

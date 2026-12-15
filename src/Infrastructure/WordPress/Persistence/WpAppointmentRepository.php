<?php
/**
 * Appointments in the Kwazi tables.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Booking\Appointment;
use Kwazi\Domain\Booking\AppointmentRepository;
use Kwazi\Infrastructure\WordPress\Maintenance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables; there is no WordPress API or object cache for them.

/**
 * WordPress implementation of the AppointmentRepository port.
 */
final class WpAppointmentRepository implements AppointmentRepository {

	/**
	 * Inserts and sets the id.
	 *
	 * @param Appointment $appointment New appointment.
	 */
	public function insert( Appointment $appointment ): Appointment {
		global $wpdb;
		Transaction::check( $wpdb->insert( $wpdb->prefix . 'kwazi_appointments', $this->row( $appointment ) ) );
		$appointment->id = (int) $wpdb->insert_id;
		self::wake( $appointment );
		return $appointment;
	}

	/**
	 * A confirmed appointment may need a reminder: make sure the reminder run exists (it stops
	 * itself when nothing waits).
	 *
	 * @param Appointment $appointment Saved appointment.
	 */
	private static function wake( Appointment $appointment ): void {
		if ( 'confirmed' === $appointment->status ) {
			Maintenance::ensure( Maintenance::REMINDERS );
		}
	}

	/**
	 * Saves an appointment.
	 *
	 * @param Appointment $appointment Existing appointment.
	 */
	public function update( Appointment $appointment ): void {
		global $wpdb;
		++$appointment->ics_sequence;
		Transaction::check( $wpdb->update( $wpdb->prefix . 'kwazi_appointments', $this->row( $appointment ), array( 'id' => $appointment->id ) ) );
		self::wake( $appointment );
	}

	/**
	 * Saves only if status, start and staff member are still as read. Every caller changes at least
	 * one stored value (the status, the time, the staff member or the manage token), so one affected
	 * row means saved and none means someone else changed it first.
	 *
	 * @param Appointment                                                  $appointment Changed appointment.
	 * @param array{status: string, starts_at: string, staff_user_id: int} $was         Values as read.
	 */
	public function update_if( Appointment $appointment, array $was ): bool {
		global $wpdb;
		// Every saved change is a new version for calendars, also two in the same second (B14).
		++$appointment->ics_sequence;
		$result = $wpdb->update( $wpdb->prefix . 'kwazi_appointments', $this->row( $appointment ), array( 'id' => $appointment->id ) + $was );
		Transaction::check( $result );
		if ( 1 === $result ) {
			self::wake( $appointment );
		} else {
			--$appointment->ics_sequence;
		}
		return 1 === $result;
	}

	/**
	 * By public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function by_uuid( string $uuid ): ?Appointment {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT a.*, s.uuid AS service_uuid, sub.uuid AS submission_uuid FROM %i a LEFT JOIN %i s ON s.id = a.service_id LEFT JOIN %i sub ON sub.id = a.submission_id WHERE a.uuid = %s', $wpdb->prefix . 'kwazi_appointments', $wpdb->prefix . 'kwazi_services', $wpdb->prefix . 'kwazi_submissions', $uuid ), ARRAY_A );
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * By the hash of its manage token.
	 *
	 * @param string $hash SHA-256 of the token.
	 */
	public function by_token_hash( string $hash ): ?Appointment {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT a.*, s.uuid AS service_uuid FROM %i a LEFT JOIN %i s ON s.id = a.service_id WHERE a.manage_token_hash = %s', $wpdb->prefix . 'kwazi_appointments', $wpdb->prefix . 'kwazi_services', $hash ), ARRAY_A );
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Appointments of a contact, oldest first.
	 *
	 * @param int $contact_id Internal contact id.
	 * @return Appointment[]
	 */
	public function for_contact( int $contact_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT a.*, s.uuid AS service_uuid, sub.uuid AS submission_uuid FROM %i a LEFT JOIN %i s ON s.id = a.service_id LEFT JOIN %i sub ON sub.id = a.submission_id WHERE a.contact_id = %d ORDER BY a.starts_at, a.id', $wpdb->prefix . 'kwazi_appointments', $wpdb->prefix . 'kwazi_services', $wpdb->prefix . 'kwazi_submissions', $contact_id ), ARRAY_A );
		return array_map( array( $this, 'hydrate' ), $rows );
	}

	/**
	 * Appointments by start time (then id). One fixed query: a filter that is not given is switched
	 * off by its flag, the statuses (from a fixed list) go in as one comma-separated value. INSTR and
	 * CONCAT instead of FIND_IN_SET, which SQLite (WordPress Playground) lacks.
	 *
	 * @param array{from?: int, to?: int, staff?: int|null, status?: string[], contact_id?: int} $filters Filters.
	 * @return Appointment[]
	 */
	public function find( array $filters ): array {
		global $wpdb;
		if ( isset( $filters['status'] ) && array() === $filters['status'] ) {
			return array();
		}
		$has  = static fn( string $key ) => isset( $filters[ $key ] ) ? 1 : 0;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.*, s.uuid AS service_uuid, sub.uuid AS submission_uuid FROM %i a LEFT JOIN %i s ON s.id = a.service_id LEFT JOIN %i sub ON sub.id = a.submission_id
				WHERE ( %d = 0 OR a.starts_at >= %s ) AND ( %d = 0 OR a.starts_at <= %s )
				AND ( %d = 0 OR a.staff_user_id = %d ) AND ( %d = 0 OR a.contact_id = %d )
				AND ( %d = 0 OR INSTR( CONCAT( ',', %s, ',' ), CONCAT( ',', a.status, ',' ) ) > 0 )
				ORDER BY a.starts_at, a.id LIMIT 2000",
				$wpdb->prefix . 'kwazi_appointments',
				$wpdb->prefix . 'kwazi_services',
				$wpdb->prefix . 'kwazi_submissions',
				$has( 'from' ),
				gmdate( 'Y-m-d H:i:s', (int) ( $filters['from'] ?? 0 ) ),
				$has( 'to' ),
				gmdate( 'Y-m-d H:i:s', (int) ( $filters['to'] ?? 0 ) ),
				$has( 'staff' ),
				(int) ( $filters['staff'] ?? 0 ),
				$has( 'contact_id' ),
				(int) ( $filters['contact_id'] ?? 0 ),
				$has( 'status' ),
				implode( ',', $filters['status'] ?? array() )
			),
			ARRAY_A
		);
		return array_map( array( $this, 'hydrate' ), (array) $rows );
	}

	/**
	 * Appointments changed at or after a moment, newest id first (polling).
	 *
	 * @param string               $since   UTC datetime.
	 * @param array<string, mixed> $filters staff, contact_id, status, after_id, limit.
	 * @return array{0: Appointment[], 1: int|null}
	 */
	public function changed( string $since, array $filters ): array {
		global $wpdb;
		if ( isset( $filters['status'] ) && array() === $filters['status'] ) {
			return array( array(), 0 );
		}
		$has    = static fn( string $key ) => isset( $filters[ $key ] ) ? 1 : 0;
		$staff  = (int) ( $filters['staff'] ?? 0 );
		$person = (int) ( $filters['contact_id'] ?? 0 );
		$status = implode( ',', (array) ( $filters['status'] ?? array() ) );
		$table  = $wpdb->prefix . 'kwazi_appointments';
		// Counted on the first page only: a count is a scan of its own, not needed for every page.
		$total = empty( $filters['after_id'] ) ? (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i a WHERE ( a.updated_at >= %s ) AND ( %d = 0 OR a.staff_user_id = %d ) AND ( %d = 0 OR a.contact_id = %d ) AND ( %d = 0 OR INSTR( CONCAT( ',', %s, ',' ), CONCAT( ',', a.status, ',' ) ) > 0 )",
				$table,
				$since,
				$has( 'staff' ),
				$staff,
				$has( 'contact_id' ),
				$person,
				$has( 'status' ),
				$status
			)
		) : null;
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.*, s.uuid AS service_uuid, sub.uuid AS submission_uuid FROM %i a LEFT JOIN %i s ON s.id = a.service_id LEFT JOIN %i sub ON sub.id = a.submission_id
				WHERE ( a.updated_at >= %s ) AND ( %d = 0 OR a.staff_user_id = %d ) AND ( %d = 0 OR a.contact_id = %d ) AND ( %d = 0 OR INSTR( CONCAT( ',', %s, ',' ), CONCAT( ',', a.status, ',' ) ) > 0 ) AND ( %d = 0 OR a.id < %d ) ORDER BY a.id DESC LIMIT %d",
				$table,
				$wpdb->prefix . 'kwazi_services',
				$wpdb->prefix . 'kwazi_submissions',
				$since,
				$has( 'staff' ),
				$staff,
				$has( 'contact_id' ),
				$person,
				$has( 'status' ),
				$status,
				$has( 'after_id' ),
				(int) ( $filters['after_id'] ?? 0 ),
				(int) ( $filters['limit'] ?? 25 )
			),
			ARRAY_A
		);
		return array( array_map( array( $this, 'hydrate' ), (array) $rows ), $total );
	}

	/**
	 * Confirmed appointments without a reminder that start in a period.
	 *
	 * @param int $from Unix time.
	 * @param int $to   Unix time.
	 * @return Appointment[]
	 */
	public function due_reminders( int $from, int $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.*, s.uuid AS service_uuid FROM %i a LEFT JOIN %i s ON s.id = a.service_id
				WHERE a.status = 'confirmed' AND a.reminder_sent_at IS NULL AND a.starts_at > %s AND a.starts_at <= %s ORDER BY a.starts_at",
				$wpdb->prefix . 'kwazi_appointments',
				$wpdb->prefix . 'kwazi_services',
				gmdate( 'Y-m-d H:i:s', $from ),
				gmdate( 'Y-m-d H:i:s', $to )
			),
			ARRAY_A
		);
		return array_map( array( $this, 'hydrate' ), (array) $rows );
	}

	/**
	 * Whether a confirmed appointment after a moment still waits for its reminder.
	 *
	 * @param int $from Unix time.
	 */
	public function reminder_waits( int $from ): bool {
		global $wpdb;
		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'confirmed' AND reminder_sent_at IS NULL AND starts_at > %s LIMIT 1", $wpdb->prefix . 'kwazi_appointments', gmdate( 'Y-m-d H:i:s', $from ) ) );
	}

	/**
	 * Marks the reminder as sent, only if it was not yet (one row changed = this run sends it).
	 *
	 * @param int    $id Appointment id.
	 * @param string $at UTC time.
	 */
	public function mark_reminded( int $id, string $at ): bool {
		global $wpdb;
		$result = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET reminder_sent_at = %s WHERE id = %d AND reminder_sent_at IS NULL', $wpdb->prefix . 'kwazi_appointments', $at, $id ) );
		Transaction::check( $result );
		return 1 === $result;
	}

	/**
	 * Puts the manage token hash back, only while it is still the given one (nothing else changes).
	 *
	 * @param int    $id   Appointment id.
	 * @param string $from Hash it must still have.
	 * @param string $to   Hash to put back.
	 */
	public function swap_token_hash( int $id, string $from, string $to ): bool {
		global $wpdb;
		$result = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET manage_token_hash = %s WHERE id = %d AND manage_token_hash = %s', $wpdb->prefix . 'kwazi_appointments', $to, $id, $from ) );
		Transaction::check( $result );
		return 1 === $result;
	}

	/**
	 * Busy times of a staff member, widened by each appointment's own buffers. The filter
	 * kwazi_booking_busy_intervals lets an add-on add more (e.g. calendar sync); the lock stays in Kwazi.
	 *
	 * @param int      $user_id Staff member.
	 * @param int      $from    Unix time.
	 * @param int      $to      Unix time.
	 * @param int|null $except  Appointment that does not count (the one being moved).
	 * @return array<int, array{0: int, 1: int}>
	 */
	public function busy( int $user_id, int $from, int $to, ?int $except = null ): array {
		$busy = array();
		foreach ( $this->holding( $user_id, $from, $to, (int) $except ) as $row ) {
			$busy[] = array(
				(int) strtotime( $row->starts_at . ' UTC' ) - (int) $row->buffer_before * 60,
				(int) strtotime( $row->ends_at . ' UTC' ) + (int) $row->buffer_after * 60,
			);
		}
		$filtered = $this->filtered( $busy, $user_id, $from, $to );
		if ( ! is_array( $filtered ) ) {
			return $busy;
		}
		$out = array();
		foreach ( $filtered as $interval ) {
			if ( is_array( $interval ) && isset( $interval[0], $interval[1] ) && is_int( $interval[0] ) && is_int( $interval[1] ) ) {
				$out[] = array( $interval[0], $interval[1] );
			}
		}
		return $out;
	}

	/**
	 * The busy intervals after add-ons had their say; they can return anything, so it is checked.
	 *
	 * @param array<int, array{0: int, 1: int}> $busy    Kwazi's own appointments.
	 * @param int                               $user_id Staff member.
	 * @param int                               $from    Unix time.
	 * @param int                               $to      Unix time.
	 */
	private function filtered( array $busy, int $user_id, int $from, int $to ): mixed {
		/**
		 * Busy intervals of a staff member, as Unix [start, end] pairs (e.g. from a synced calendar).
		 *
		 * @param array<int, array{0: int, 1: int}> $busy    Kwazi's own appointments.
		 * @param int                               $user_id Staff member.
		 * @param int                               $from    Unix time.
		 * @param int                               $to      Unix time.
		 */
		return apply_filters( 'kwazi_booking_busy_intervals', $busy, $user_id, $from, $to );
	}

	/**
	 * Appointments that hold time in a period.
	 *
	 * @param int $user_id Staff member.
	 * @param int $from    Unix time.
	 * @param int $to      Unix time.
	 */
	public function count_between( int $user_id, int $from, int $to ): int {
		return count( $this->holding( $user_id, $from, $to ) );
	}

	/**
	 * Appointments that hold time (a payment hold only until it expires) and touch a period.
	 *
	 * @param int $user_id Staff member.
	 * @param int $from    Unix time.
	 * @param int $to      Unix time.
	 * @param int $except  Appointment id that does not count, or 0.
	 * @return array<int, object>
	 */
	private function holding( int $user_id, int $from, int $to, int $except = 0 ): array {
		global $wpdb;
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT starts_at, ends_at, buffer_before, buffer_after FROM %i WHERE staff_user_id = %d AND id <> %d AND starts_at < %s AND ends_at > %s
				AND ( status IN ('pending', 'confirmed') OR ( status = 'pending_payment' AND hold_expires_at > %s ) )",
				$wpdb->prefix . 'kwazi_appointments',
				$user_id,
				$except,
				gmdate( 'Y-m-d H:i:s', $to ),
				gmdate( 'Y-m-d H:i:s', $from ),
				gmdate( 'Y-m-d H:i:s' )
			)
		);
	}

	/**
	 * Column values.
	 *
	 * @param Appointment $appointment Appointment.
	 * @return array<string, mixed>
	 */
	private function row( Appointment $appointment ): array {
		return array(
			'uuid'              => $appointment->uuid,
			'contact_id'        => $appointment->contact_id,
			'service_id'        => $appointment->service_id,
			'service_name'      => $appointment->service_name,
			'staff_user_id'     => $appointment->staff_user_id,
			'starts_at'         => $appointment->starts_at,
			'ends_at'           => $appointment->ends_at,
			'buffer_before'     => $appointment->buffer_before,
			'buffer_after'      => $appointment->buffer_after,
			'status'            => $appointment->status,
			'hold_expires_at'   => $appointment->hold_expires_at,
			'notes'             => $appointment->notes,
			'location_type'     => $appointment->location_type,
			'location_snapshot' => $appointment->location_snapshot,
			'meeting_url'       => $appointment->meeting_url,
			'manage_token_hash' => $appointment->manage_token_hash,
			'source'            => $appointment->source,
			'submission_id'     => $appointment->submission_id,
			'cancel_reason'     => $appointment->cancel_reason,
			'cancelled_at'      => $appointment->cancelled_at,
			'reminder_sent_at'  => $appointment->reminder_sent_at,
			'ics_sequence'      => $appointment->ics_sequence,
			'created_at'        => $appointment->created_at,
			'updated_at'        => $appointment->updated_at,
		);
	}

	/**
	 * Row to appointment.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	private function hydrate( array $row ): Appointment {
		$appointment                    = new Appointment();
		$appointment->id                = (int) $row['id'];
		$appointment->uuid              = (string) $row['uuid'];
		$appointment->contact_id        = (int) $row['contact_id'];
		$appointment->service_id        = (int) $row['service_id'];
		$appointment->service_uuid      = (string) ( $row['service_uuid'] ?? '' );
		$appointment->submission_uuid   = isset( $row['submission_uuid'] ) ? (string) $row['submission_uuid'] : null;
		$appointment->service_name      = (string) $row['service_name'];
		$appointment->staff_user_id     = (int) $row['staff_user_id'];
		$appointment->starts_at         = (string) $row['starts_at'];
		$appointment->ends_at           = (string) $row['ends_at'];
		$appointment->buffer_before     = (int) $row['buffer_before'];
		$appointment->buffer_after      = (int) $row['buffer_after'];
		$appointment->status            = (string) $row['status'];
		$appointment->hold_expires_at   = $row['hold_expires_at'];
		$appointment->notes             = (string) $row['notes'];
		$appointment->location_type     = (string) $row['location_type'];
		$appointment->location_snapshot = (string) $row['location_snapshot'];
		$appointment->meeting_url       = (string) $row['meeting_url'];
		$appointment->manage_token_hash = $row['manage_token_hash'];
		$appointment->source            = (string) $row['source'];
		$appointment->submission_id     = null === $row['submission_id'] ? null : (int) $row['submission_id'];
		$appointment->cancel_reason     = $row['cancel_reason'];
		$appointment->cancelled_at      = $row['cancelled_at'];
		$appointment->reminder_sent_at  = $row['reminder_sent_at'];
		$appointment->ics_sequence      = (int) ( $row['ics_sequence'] ?? 0 );
		$appointment->created_at        = (string) $row['created_at'];
		$appointment->updated_at        = (string) $row['updated_at'];
		return $appointment;
	}
}

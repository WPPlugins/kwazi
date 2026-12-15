<?php
/**
 * Weekly hours and exceptions in the Kwazi tables; the meeting link in user meta.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Booking\ScheduleException;
use Kwazi\Domain\Booking\ScheduleRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables; there is no WordPress API or object cache for them.

/**
 * WordPress implementation of the ScheduleRepository port.
 */
final class WpScheduleRepository implements ScheduleRepository {

	public const MEETING_URL = 'kwazi_meeting_url';

	public const CLIENT_REPLIES = 'kwazi_client_replies';

	/**
	 * Weekly hours, every weekday present.
	 *
	 * @param int $user_id Staff member.
	 * @return array<int, array<int, array{0: string, 1: string}>>
	 */
	public function hours( int $user_id ): array {
		global $wpdb;
		$hours = array_fill_keys( range( 1, 7 ), array() );
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT weekday, start_time, end_time FROM %i WHERE user_id = %d ORDER BY weekday, start_time', $wpdb->prefix . 'kwazi_availability', $user_id ) ) as $row ) {
			$hours[ (int) $row->weekday ][] = array( substr( (string) $row->start_time, 0, 5 ), substr( (string) $row->end_time, 0, 5 ) );
		}
		return $hours;
	}

	/**
	 * Replaces the weekly hours, all or nothing.
	 *
	 * @param int                                                 $user_id Staff member.
	 * @param array<int, array<int, array{0: string, 1: string}>> $hours   Blocks per weekday.
	 */
	public function set_hours( int $user_id, array $hours ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'kwazi_availability';
		Transaction::run(
			static function () use ( $wpdb, $table, $user_id, $hours ) {
				Transaction::check( $wpdb->delete( $table, array( 'user_id' => $user_id ) ) );
				foreach ( $hours as $weekday => $blocks ) {
					foreach ( $blocks as [ $start, $end ] ) {
						Transaction::check(
							$wpdb->insert(
								$table,
								array(
									'user_id'    => $user_id,
									'weekday'    => $weekday,
									'start_time' => $start,
									'end_time'   => $end,
								)
							)
						);
					}
				}
			}
		);
	}

	/**
	 * Exceptions of a staff member or of the business, newest first.
	 *
	 * @param int|null $user_id Staff member or null.
	 * @return ScheduleException[]
	 */
	public function exceptions_of( ?int $user_id ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'kwazi_availability_exceptions';
		$rows  = null === $user_id
			? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id IS NULL ORDER BY date DESC, id DESC', $table ), ARRAY_A )
			: $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY date DESC, id DESC', $table, $user_id ), ARRAY_A );
		return array_map( array( $this, 'hydrate' ), $rows );
	}

	/**
	 * Exceptions of a staff member and of the business touching a period.
	 *
	 * @param int    $user_id Staff member.
	 * @param string $from    Y-m-d.
	 * @param string $to      Y-m-d.
	 * @return ScheduleException[]
	 */
	public function exceptions_between( int $user_id, string $from, string $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE ( user_id = %d OR user_id IS NULL ) AND date <= %s AND COALESCE( end_date, date ) >= %s',
				$wpdb->prefix . 'kwazi_availability_exceptions',
				$user_id,
				$to,
				$from
			),
			ARRAY_A
		);
		return array_map( array( $this, 'hydrate' ), $rows );
	}

	/**
	 * Stores an exception.
	 *
	 * @param ScheduleException $exception New exception.
	 *
	 * @throws \RuntimeException When the database refuses the row.
	 */
	public function add_exception( ScheduleException $exception ): void {
		global $wpdb;
		Transaction::check(
			$wpdb->insert(
				$wpdb->prefix . 'kwazi_availability_exceptions',
				array(
					'uuid'       => $exception->uuid,
					'user_id'    => $exception->user_id,
					'date'       => $exception->date_from,
					'end_date'   => $exception->date_to,
					'start_time' => $exception->start,
					'end_time'   => $exception->end,
					'type'       => $exception->type,
					'label'      => $exception->label,
					'created_at' => gmdate( 'Y-m-d H:i:s' ),
				)
			)
		);
	}

	/**
	 * By public id.
	 *
	 * @param string $uuid Public id.
	 */
	public function exception( string $uuid ): ?ScheduleException {
		global $wpdb;
		if ( '' === $uuid ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE uuid = %s', $wpdb->prefix . 'kwazi_availability_exceptions', $uuid ), ARRAY_A );
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Deletes an exception.
	 *
	 * @param string $uuid Public id.
	 */
	public function delete_exception( string $uuid ): void {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'kwazi_availability_exceptions', array( 'uuid' => $uuid ) );
	}

	/**
	 * Meeting link from user meta.
	 *
	 * @param int $user_id Staff member.
	 */
	public function meeting_url( int $user_id ): string {
		return (string) get_user_meta( $user_id, self::MEETING_URL, true );
	}

	/**
	 * Sets or clears the meeting link.
	 *
	 * @param int    $user_id Staff member.
	 * @param string $url     Link or ''.
	 */
	public function set_meeting_url( int $user_id, string $url ): void {
		if ( '' === $url ) {
			delete_user_meta( $user_id, self::MEETING_URL );
			return;
		}
		update_user_meta( $user_id, self::MEETING_URL, $url );
	}

	/**
	 * The own address of a staff member who lets clients reply to them (B62), or ''.
	 *
	 * @param int $user_id Staff member.
	 */
	public function reply_address( int $user_id ): string {
		$user = get_userdata( $user_id );
		return false !== $user && get_user_meta( $user_id, self::CLIENT_REPLIES, true ) ? (string) $user->user_email : '';
	}

	/**
	 * Whether clients reply to the staff member instead of the business.
	 *
	 * @param int  $user_id Staff member.
	 * @param bool $on      On or off.
	 */
	public function set_client_replies( int $user_id, bool $on ): void {
		if ( $on ) {
			update_user_meta( $user_id, self::CLIENT_REPLIES, 1 );
		} else {
			delete_user_meta( $user_id, self::CLIENT_REPLIES );
		}
	}

	/**
	 * Row to exception.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	private function hydrate( array $row ): ScheduleException {
		return new ScheduleException(
			(string) $row['date'],
			(string) ( $row['end_date'] ?? $row['date'] ),
			null === $row['start_time'] ? null : substr( (string) $row['start_time'], 0, 5 ),
			null === $row['end_time'] ? null : substr( (string) $row['end_time'], 0, 5 ),
			(string) $row['type'],
			null === $row['user_id'] ? null : (int) $row['user_id'],
			(string) $row['label'],
			(string) $row['uuid']
		);
	}
}
